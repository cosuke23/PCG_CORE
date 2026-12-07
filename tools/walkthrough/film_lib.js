// Shared recording helpers for the per-role films (film.js, film-checker.js): caption and
// outlines over the live page, each step held for its spoken Kokoro line, recorded pages,
// and the timeline + film.json that build_video.js turns into the MP4.
const fs = require('fs');
const path = require('path');
const { execSync } = require('child_process');

function createFilm({ OUT, PARTS, BASE }) {
  const VIDEO_DIR = path.join(OUT, 'video');
  const VOICE_DIR = path.join(VIDEO_DIR, 'voice');
  const NARRATION = fs.existsSync(path.join(VOICE_DIR, 'durations.json')) ? JSON.parse(fs.readFileSync(path.join(VOICE_DIR, 'durations.json'), 'utf8')) : {};
  const GAP = Number(process.env.WALKTHROUGH_GAP_MS || 700);
  const T0 = Date.now();
  const PAGES = [], MARKS = [], PAUSES = [], WARN = [];
  const DESK = { width: 1920, height: 1080 };
  const PDF = path.join(OUT, 'sample.pdf');
  fs.mkdirSync(path.join(VIDEO_DIR, 'raw'), { recursive: true });
  fs.writeFileSync(PDF, '%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n');
  const sleep = ms => new Promise(r => setTimeout(r, ms));

  async function settle(page, ms = 400) {
    await page.waitForLoadState('networkidle').catch(() => {});
    await page.waitForTimeout(ms);
  }

  // caption + outlines, held for the spoken line, then the mark for build_video.js
  async function step(page, part, id, title, action, targets = [], opts = {}) {
    await settle(page, opts.wait ?? 350);
    const boxes = [];
    let first = true;
    for (const t of targets) {
      const loc = t.loc || page.locator(t.sel + ' >> visible=true').first();
      try {
        if (first && !opts.noScroll) await loc.scrollIntoViewIfNeeded({ timeout: 2500 });
        first = false;
        const b = await loc.boundingBox({ timeout: 2500 });
        if (!b || b.width < 2) throw new Error('not visible');
        boxes.push({ x: b.x, y: b.y, w: b.width, h: b.height, kind: t.kind || 'click', label: t.label || '' });
      } catch (e) { WARN.push(`${id}: ${t.label || t.sel} not found`); }
    }
    const [workflow, role] = PARTS[part];
    await page.evaluate(({ boxes, c }) => {
      document.querySelectorAll('[data-wt]').forEach(e => e.remove());
      const colour = { click: '#fcd116', field: '#38bdf8', caution: '#fb923c', error: '#f87171', result: '#4ade80' };
      for (const b of boxes) {
        const r = document.createElement('div'); r.dataset.wt = '1';
        const col = colour[b.kind] || '#fcd116';
        r.style.cssText = `position:fixed;z-index:2147483646;pointer-events:none;left:${b.x - 6}px;top:${b.y - 6}px;width:${b.w + 12}px;height:${b.h + 12}px;` +
          `border:3px solid ${col};border-radius:10px;box-shadow:0 0 0 4px rgba(0,0,0,.35),0 0 24px ${col};`;
        if (b.label) {
          const l = document.createElement('span'); l.textContent = b.label;
          l.style.cssText = `position:absolute;left:-3px;top:-30px;padding:3px 9px;border-radius:999px;background:${col};color:#111;font:700 14px system-ui,sans-serif;white-space:nowrap;`;
          r.appendChild(l);
        }
        document.body.appendChild(r);
      }
      const cap = document.createElement('div'); cap.dataset.wt = '1';
      cap.style.cssText = 'position:fixed;z-index:2147483647;pointer-events:none;left:50%;bottom:28px;transform:translateX(-50%);width:min(70vw,1280px);padding:16px 24px;' +
        'border-radius:16px;background:rgba(7,11,24,.88);border:1px solid rgba(255,255,255,.18);box-shadow:0 18px 40px rgba(0,0,0,.5);color:#fff;font-family:system-ui,sans-serif;';
      const meta = document.createElement('div'); meta.textContent = c.meta;
      meta.style.cssText = 'font:600 13px ui-monospace,monospace;letter-spacing:.08em;text-transform:uppercase;color:#fcd116;';
      const title = document.createElement('div'); title.textContent = c.title;
      title.style.cssText = 'margin-top:4px;font:700 26px system-ui,sans-serif;letter-spacing:-.01em;';
      const act = document.createElement('div'); act.textContent = c.action;
      act.style.cssText = 'margin-top:6px;font:400 18px/1.45 system-ui,sans-serif;color:rgba(255,255,255,.86);';
      cap.append(meta, title, act); document.body.appendChild(cap);
    }, { boxes, c: { meta: `${workflow} · ${role}`, title, action } }).catch(() => {});
    const hold = Date.now() - T0;
    const spoken = NARRATION[id] ? NARRATION[id].seconds * 1000 + GAP : 0;
    await sleep(Math.max(spoken, Math.min(5500, 2000 + 30 * action.length)));
    await page.evaluate(() => document.querySelectorAll('[data-wt]').forEach(e => e.remove())).catch(() => {});
    MARKS.push({ page: page.wtIdx, hold, t: Date.now() - T0, id, section: String(part), workflow, role, title });
    console.log(`${id}  ${boxes.length}/${targets.length}  ${page.url().replace(BASE, '')}`);
  }

  async function newPage(browser, opts = {}) {
    const ctx = await browser.newContext({ viewport: DESK, recordVideo: { dir: path.join(VIDEO_DIR, 'raw'), size: DESK }, ...opts });
    await ctx.addInitScript(() => {
      const make = () => {
        if (document.getElementById('wt-cursor') || !document.body) return;
        const c = document.createElement('div'); c.id = 'wt-cursor';
        c.style.cssText = 'position:fixed;z-index:2147483647;pointer-events:none;width:22px;height:22px;margin:-11px 0 0 -11px;left:-40px;top:-40px;' +
          'border-radius:50%;border:2px solid #fff;background:rgba(252,209,22,.55);box-shadow:0 0 0 2px rgba(0,0,0,.45);transition:transform .12s ease;';
        document.body.appendChild(c);
        addEventListener('mousemove', e => { c.style.left = e.clientX + 'px'; c.style.top = e.clientY + 'px'; }, true);
        addEventListener('mousedown', () => { c.style.transform = 'scale(.6)'; }, true);
        addEventListener('mouseup', () => { c.style.transform = 'scale(1)'; }, true);
      };
      document.addEventListener('DOMContentLoaded', make);
    });
    const p = await ctx.newPage();
    p.jsErrors = [];
    p.on('pageerror', e => p.jsErrors.push(e.message.split('\n')[0]));
    p.wtIdx = PAGES.length;
    PAGES.push({ idx: p.wtIdx, start: Date.now() - T0, page: p });
    return p;
  }

  // visible typing for names; instant fill for dates and long values
  const typeIn = async (p, sel, text) => { const l = p.locator(sel).first(); await l.click(); await l.fill(''); await l.pressSequentially(text, { delay: 28 }); };
  const setVal = (p, sel, val) => p.evaluate(([s, v]) => {
    const el = document.querySelector(s); el.value = v;
    el.dispatchEvent(new Event('input', { bubbles: true })); el.dispatchEvent(new Event('change', { bubbles: true }));
  }, [sel, val]);
  const pick = (p, sel, wanted) => p.evaluate(([s, w]) => {
    const el = document.querySelector(s); const opts = [...el.options].filter(o => o.value);
    const opt = (w && opts.find(o => o.value.includes(w) || o.textContent.includes(w))) || opts[0];
    if (!opt) return null; el.value = opt.value;
    el.dispatchEvent(new Event('input', { bubbles: true })); el.dispatchEvent(new Event('change', { bubbles: true })); return opt.value;
  }, [sel, wanted]);
  const iso = d => d.toISOString().slice(0, 10);


  // close every recorded page, then write the timeline and the film's titles
  async function finish(meta) {
    for (const pg of PAGES) {
      await pg.page.context().close().catch(() => {});
      pg.path = await pg.page.video().path().catch(() => null);
      delete pg.page;
    }
    fs.writeFileSync(path.join(VIDEO_DIR, 'timeline.json'), JSON.stringify({ pages: PAGES, marks: MARKS, pauses: PAUSES }, null, 1));
    fs.writeFileSync(path.join(VIDEO_DIR, 'film.json'), JSON.stringify(meta, null, 1));
    console.log('marks', MARKS.length, 'warnings', WARN.length); WARN.forEach(w => console.log('WARN', w));
  }

  return { step, newPage, settle, typeIn, setVal, pick, iso, finish, sleep, WARN, PDF, DESK, VIDEO_DIR };
}

// narration lines (key -> text) to OUT/video/voice/lines.json, spoken the way people say them
function writeLines(OUT, N) {
  const { say } = require('./say');
  const dir = path.join(OUT, 'video', 'voice');
  fs.mkdirSync(dir, { recursive: true });
  const lines = Object.fromEntries(Object.entries(N).map(([k, v]) => [k, say(v)]));
  fs.writeFileSync(path.join(dir, 'lines.json'), JSON.stringify(lines, null, 1));
  console.log(`${Object.keys(lines).length} lines -> ${path.join(dir, 'lines.json')}`);
}

const sqlDev = q => execSync(`${process.env.PCG_E2E_DB_CLI || 'mariadb -uroot'} -N pcg_core_dev -e "${q.replace(/"/g, '\\"')}"`).toString().trim();

module.exports = { createFilm, writeLines, sqlDev };
