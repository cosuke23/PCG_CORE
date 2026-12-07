// Per-role walkthrough film: one member's journey from registration, performed live
// in the browser on the development database, about 6 minutes with Kokoro narration.
//
//   node tools/walkthrough/film.js ROLE OUT_DIR --lines   # narration lines -> OUT_DIR/video/voice/lines.json
//   KOKORO_DIR=<models> python3 tools/walkthrough/kokoro_say.py OUT_DIR/video/voice/lines.json
//   node tools/walkthrough/film.js ROLE OUT_DIR           # record (holds each step for its spoken line)
//   node tools/walkthrough/build_video.js OUT_DIR         # MP4 with the narration mixed in
//
// ROLE is non_officer or officer. Re-seed first (reseed.sh): the run registers a new member,
// approves it as the HR administrator, and has the M1 checker approve the documents off
// camera so the member receives the decision. Never point this at the real pcg_core.
const { chromium } = require('playwright');
const { execSync } = require('child_process');
const fs = require('fs');
const path = require('path');
const lib = require('../../tests/e2e/lib');
const { say } = require('./say');

const ROLE = process.argv[2];
if (!['non_officer', 'officer'].includes(ROLE)) { console.error('ROLE must be non_officer or officer'); process.exit(1); }
const OFFICER = ROLE === 'officer';
const OUT = path.resolve(process.argv[3] || `film-${ROLE}`);
const BASE = process.env.PCG_E2E_URL || 'http://127.0.0.1:8123';
const VIDEO_DIR = path.join(OUT, 'video');
const VOICE_DIR = path.join(VIDEO_DIR, 'voice');
const sql = q => execSync(`${process.env.PCG_E2E_DB_CLI || 'mariadb -uroot'} -N pcg_core_dev -e "${q.replace(/"/g, '\\"')}"`).toString().trim();

// the sample member of this film (dev data only)
const P = OFFICER
  ? { rank: 'LTJG', rankSaid: 'Lieutenant Junior Grade', serial: 'O-24117', first: 'Andrea', last: 'Villanueva', email: 'andrea.villanueva@demo.test', dob: '1996-08-21', appt: '2019-06-03', label: 'Commissioned officer', kind: 'officer' }
  : { rank: 'SN1', rankSaid: 'Seaman First Class', serial: 'NO-31852', first: 'Marco', last: 'Dela Cruz', email: 'marco.delacruz@demo.test', dob: '2000-02-14', appt: '2022-09-12', label: 'Non-officer', kind: 'non-officer' };
const PASSWORD = 'FilmMember2026';

// ---------------------------------------------------------------- narration
// One spoken line per step (key = step id), per part card (card:N), plus intro and outro.
// Captions show the shorter `action` text; the voice explains.
const PARTS = {
  1: ['Find the registration page', 'Visitor'],
  2: [OFFICER ? 'Register as a commissioned officer' : 'Register as a non-officer', 'Applicant'],
  3: ['HR approves the account', 'HR administrator'],
  4: ['First sign-in', P.label],
  5: ['Statement of Information (SOI)', P.label],
  6: ['Required documents and 201 files', P.label],
  7: ['The unit checker\'s decision', P.label],
  8: ['File a leave', P.label],
  9: ['Training, the Android app and sign-in security', P.label],
};
const N = {
  intro: OFFICER
    ? `Welcome. This walkthrough follows a commissioned officer through MEPCOM HRMIS, from registration to everyday use. Everything you see is done live, on the development copy, with sample data.`
    : `Welcome. This walkthrough follows a non-officer through MEPCOM HRMIS, from registration to everyday use. Everything you see is done live, on the development copy, with sample data.`,
  'card:1': 'First, finding the registration page.',
  'card:2': OFFICER ? 'Registering as a commissioned officer takes four short steps.' : 'Registering as a non-officer takes four short steps.',
  'card:3': 'Next, an HR administrator checks and approves the new account.',
  'card:4': 'With the account approved, the first sign-in.',
  'card:5': 'The Statement of Information, or SOI, comes first.',
  'card:6': 'Then the required documents and the 201 file.',
  'card:7': 'When the unit checker decides, the member is told right away.',
  'card:8': 'Filing a leave takes a minute.',
  'card:9': 'Finally: training, the Android app, and sign-in security.',
  F01: 'Open the portal address in your browser. P C G, H R M I S is the main landing page. Under Digital services, select Open M E P C O M, H R M I S.',
  F02: `This is M E P C O M, H R M I S. Open Services, and under New personnel registration, choose ${OFFICER ? 'Officer' : 'Non-officer'}.`,
  F03: `The ${OFFICER ? 'officer' : 'non-officer'} registration form has four steps: Basic, Service, Unit and Verify. The step list on top shows where you are.`,
  F04: `Step one is who you are. Choose your rank, here ${P.rankSaid}. Type your serial number exactly as in your records, your full name, and an email address you can open. Select Next.`,
  F05: OFFICER
    ? 'Step two is your service dates. Enter your date of birth and date of appointment. Your age and the E T E date are filled in for you. Select Next.'
    : 'Step two is your service dates. Enter your date of birth and date of appointment. E T E, your end of term of enlistment, is filled in for you: three years after your appointment. H R uses it for re-enlistment. Select Next.',
  F06: 'Step three is your unit. Choose the command, then the category, the unit and the sub-unit. Each list follows from the one before it. Select Next.',
  F07: 'Step four verifies that it is really you. Choose a password of at least eight characters and type it twice. Allow the camera, then select Capture selfie.',
  F08: 'Your photo appears. Capture again if it is not clear. Tick that you have read the privacy notice, then select Submit registration.',
  F09: 'The registration is received. The account now waits for an H R administrator; you cannot sign in until it is approved.',
  F10: 'If you try anyway, the sign-in page tells you the account is still waiting for approval.',
  F11: 'On the H R side, the administrator opens Self-registrations, reviews the pending list, and opens the new registration.',
  F12: 'The window shows the photo, serial number, rank, unit and email. The administrator compares them with the records, then selects Approve.',
  F13: 'The account is approved. From now on the member can sign in.',
  F14: 'Back on the sign-in page, type your email address and password, then select Sign in.',
  F15: 'Your dashboard opens. The banner says what to do first, and My records shows the status of your S O I, documents and two-oh-one file.',
  F16: 'Open the S O I profile. It has six steps, listed at the top. In step one, check your name and birth date, and correct anything wrong.',
  F17: 'Select Next step. Every step is saved before the next one opens, so nothing is lost if you stop halfway.',
  F18: 'Step three lists your dependents. Select Add, then type the name, the relationship and the birthday.',
  F19: 'Steps four and five cover education, training, appointments and duties. Add rows where they apply, then Next step.',
  F20: 'Step six is awards and career. When everything is complete, select Save and submit S O I.',
  F21: 'You are asked once more whether the data is correct. Select Yes, submit my S O I.',
  F22: 'A submitted S O I is read-only. If something must change later, your Adjutant or H R Unit Admin can reopen or correct it.',
  F23: 'Next, Required documents. Each box takes one P D F, and clearances like the N B I also need their valid-until date.',
  F24: 'Choose the files, set the valid-until date, then select Save and upload.',
  F25: 'The record now waits for the unit checker. While it waits, every box is locked, so the checker reviews exactly what you sent.',
  F26: 'The two-oh-one file works the same way. Choose a file for a section, here B, Appointment, and select Upload files.',
  F27: 'When the unit checker has decided, the bell at the top shows a new notification.',
  F28: 'The notification says what was decided. A returned item comes back with the checker\'s comment, and only that item opens for a new file.',
  F29: 'Open Leave. Your credits are on top. In the calendar, click the first day, then the last day of your leave.',
  F30: 'Choose the type of leave, here a Pass of up to three days, add a short reason, and select File leave.',
  F31: 'The request appears under My leave as pending. Your unit checker approves or declines it, and you are notified either way.',
  F32: `Training tracks list the courses for your rank and years in grade. Choose your time in grade, then open a course package to apply.`,
  F33: 'Once your S O I is submitted, the Android app can be downloaded here. It opens the same member portal on your phone.',
  F34: 'Under Sign-in and devices, turn on an emailed sign-in code, and see which devices have signed in to your account.',
  outro: OFFICER
    ? 'That is the officer journey in M E P C O M, H R M I S: register, get approved, submit your S O I and documents, and use the portal every day. Thank you for watching.'
    : 'That is the non-officer journey in M E P C O M, H R M I S: register, get approved, submit your S O I and documents, and use the portal every day. Thank you for watching.',
};

if (process.argv.includes('--lines')) {
  fs.mkdirSync(VOICE_DIR, { recursive: true });
  const lines = Object.fromEntries(Object.entries(N).map(([k, v]) => [k, say(v)]));
  fs.writeFileSync(path.join(VOICE_DIR, 'lines.json'), JSON.stringify(lines, null, 1));
  console.log(`${Object.keys(lines).length} lines -> ${path.join(VOICE_DIR, 'lines.json')}`);
  process.exit(0);
}

// ---------------------------------------------------------------- recording helpers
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

(async () => {
  const browser = await chromium.launch({ channel: 'chromium', slowMo: Number(process.env.WALKTHROUGH_SLOWMO || 55), args: ['--use-fake-ui-for-media-stream', '--use-fake-device-for-media-stream'] });
  let a, g, n;
  try {
    // dev copy without a published Android app: a placeholder file (git-ignored storage, dev only)
    // so the download card shows as members will see it once HR publishes the real APK
    const apk = path.join(__dirname, '../../storage/app/private/mobile/pcg-hrmis.apk');
    if (!fs.existsSync(apk)) { fs.mkdirSync(path.dirname(apk), { recursive: true }); fs.writeFileSync(apk, Buffer.alloc(6 * 1024 * 1024)); }

    // HR administrator signed in before the film starts (its sign-in is not part of this story)
    a = await newPage(browser);
    await lib.adminLogin(a, BASE);
    await a.goto(BASE + '/admin/dashboard'); await settle(a, 600);

    // ============ 1. find the registration page
    g = await newPage(browser, { permissions: ['camera'] });
    await g.goto(BASE + '/', { waitUntil: 'networkidle' }); await g.waitForTimeout(1500);
    await g.locator('#services').scrollIntoViewIfNeeded(); await g.waitForTimeout(1200);
    await step(g, 1, 'F01', 'Open PCG HRMIS', 'Open the portal address. Under Digital services, select "Open MEPCOM HRMIS".',
      [{ sel: '.ph-card--azure .ph-btn', kind: 'click', label: 'Open MEPCOM HRMIS' }]);
    await g.locator('.ph-card--azure .ph-btn').first().click(); await settle(g, 1500);
    await g.locator('header a:has-text("Services")').first().click(); await g.waitForTimeout(1300);
    const regLink = g.locator(OFFICER ? 'a:has-text("Officer"):not(:has-text("Non"))' : 'a:has-text("Non-officer")').first();
    await step(g, 1, 'F02', 'Choose your registration', `Open Services. Under "New personnel registration", select ${OFFICER ? 'Officer' : 'Non-officer'}.`,
      [{ loc: regLink, kind: 'click', label: OFFICER ? 'Officer' : 'Non-officer' }]);
    await regLink.click(); await settle(g, 800);
    if (!g.url().includes('type=' + ROLE)) { WARN.push('F02 link went to ' + g.url()); await g.goto(BASE + '/register?type=' + ROLE); await settle(g, 600); }

    // ============ 2. register
    await step(g, 2, 'F03', 'The registration form', 'Four steps: Basic, Service, Unit, Verify.',
      [{ sel: 'h2:has-text("Register as")', kind: 'result', label: 'Form' }, { sel: '.reg-steps, nav[aria-label*="step" i], ol:has(button)', kind: 'field', label: 'Steps' }]);
    await pick(g, 'select[name=rank]', P.rank); await g.waitForTimeout(300);
    await typeIn(g, '#regSerial', P.serial);
    await typeIn(g, '#regName', `${P.first} ${P.last}`);
    await typeIn(g, '#regEmail', P.email);
    await step(g, 2, 'F04', 'Step 1: who you are', 'Choose your Rank, type your Serial number, Full name and Email address, then select Next.',
      [{ sel: '#regRank', kind: 'field', label: 'Rank' }, { sel: '#regSerial', kind: 'field', label: 'Serial number' }, { sel: '#regName', kind: 'field', label: 'Full name' }, { sel: '#regEmail', kind: 'field', label: 'Email' }, { sel: 'button[\\@click="next()"]', kind: 'click', label: 'Next' }]);
    const next = async () => { await g.locator('button[\\@click="next()"]').click(); await g.waitForTimeout(600); };
    await next();
    await setVal(g, '#dob', P.dob); await g.waitForTimeout(400);
    await setVal(g, '#date_of_appointment', P.appt); await g.waitForTimeout(600);
    await step(g, 2, 'F05', 'Step 2: service dates', 'Enter your Date of birth and Date of appointment. ETE is filled in for you.',
      [{ sel: '#dob', kind: 'field', label: 'Date of birth' }, { sel: '#date_of_appointment', kind: 'field', label: 'Date of appointment' }, { sel: '#ete', kind: 'result', label: 'ETE (automatic)' }, { sel: 'button[\\@click="next()"]', kind: 'click', label: 'Next' }]);
    await next();
    await pick(g, '#regCommand', 'Operational'); await g.waitForTimeout(450);
    await pick(g, '#regCategory', 'MEPLEF'); await g.waitForTimeout(450);
    await pick(g, '#regUnit', ''); await g.waitForTimeout(450);
    await pick(g, '#regSubUnit', ''); await g.waitForTimeout(300);
    await step(g, 2, 'F06', 'Step 3: your unit', 'Choose the Command, then the category, unit and sub-unit. Select Next.',
      [{ sel: '#regCommand', kind: 'field', label: 'Command' }, { sel: '#regCategory', kind: 'field', label: 'Category' }, { sel: '#regUnit', kind: 'field', label: 'Unit' }, { sel: '#regSubUnit', kind: 'field', label: 'Sub-unit' }]);
    await next();
    await typeIn(g, '#regPassword', PASSWORD); await typeIn(g, '#regPasswordConfirm', PASSWORD);
    await g.waitForTimeout(900);
    await step(g, 2, 'F07', 'Step 4: password and photo', 'Type and confirm a password, allow the camera, then select "Capture selfie".',
      [{ sel: '#regPassword', kind: 'field', label: 'Password' }, { sel: '#regPasswordConfirm', kind: 'field', label: 'Confirm' }, { sel: '#captureBtn', kind: 'click', label: 'Capture selfie' }]);
    await g.click('#captureBtn'); await g.waitForTimeout(700);
    await g.click('.swal2-confirm', { timeout: 1500 }).catch(() => {}); await g.waitForTimeout(300);
    await g.check('#regPrivacy');
    await step(g, 2, 'F08', 'Privacy notice, then submit', 'Check your photo, tick the privacy notice, then select "Submit registration".',
      [{ sel: '#regPrivacy', kind: 'field', label: 'Privacy notice' }, { sel: '#registerForm button:has-text("Submit")', kind: 'click', label: 'Submit registration' }]);
    await Promise.all([g.waitForNavigation({ timeout: 15000 }), g.locator('#registerForm button:has-text("Submit")').click()]);
    await step(g, 2, 'F09', 'Registration received', 'The account waits for an HR administrator.',
      [{ sel: '.pcg-alert, [role=status], .pcg-flash', kind: 'result', label: 'Pending approval' }]);
    await g.fill('#email', P.email); await g.fill('#password', PASSWORD);
    await Promise.all([g.waitForNavigation(), g.click('button[type=submit]')]);
    await step(g, 2, 'F10', 'Signing in too early', 'Before approval, the sign-in page says the account is waiting.',
      [{ sel: '.pcg-alert, .pcg-error, [role=alert], .pcg-field__error', kind: 'error', label: 'Waiting for approval' }]);

    // ============ 3. HR approves
    const uid = sql(`select id from users where email='${P.email}'`);
    if (!uid) throw new Error('registration not saved');
    await a.reload(); await settle(a, 800);
    await a.click('button.ad-head__cta').catch(() => {}); await a.waitForTimeout(800);
    const rev = a.locator(`[data-ad-review="${uid}"]`).last();
    await step(a, 3, 'F11', 'Self-registrations', 'Open Self-registrations, review the pending list and select Review.',
      [{ sel: '#sidebar a:has-text("Self-registrations")', kind: 'field', label: 'Self-registrations' }, { loc: rev, kind: 'click', label: 'Review' }]);
    await rev.click(); await a.waitForSelector('.swal2-popup'); await a.waitForTimeout(700);
    await step(a, 3, 'F12', 'Compare and approve', 'Compare the photo and details with the records, then select Approve.',
      [{ sel: '.swal2-confirm', kind: 'click', label: 'Approve' }], { noScroll: true });
    await a.click('.swal2-confirm'); await a.waitForTimeout(1300);
    await step(a, 3, 'F13', 'Approved', 'The member can now sign in.', [{ sel: '.swal2-popup', kind: 'result', label: 'Approved' }], { noScroll: true });
    await a.click('.swal2-confirm').catch(() => {});

    // ============ 4. first sign-in
    n = g;
    await n.goto(BASE + '/login'); await settle(n, 500);
    await typeIn(n, '#email', P.email); await n.fill('#password', PASSWORD);
    await step(n, 4, 'F14', 'Sign in', 'Type your email address and password, then select Sign in.',
      [{ sel: '#email', kind: 'field', label: 'Email' }, { sel: '#password', kind: 'field', label: 'Password' }, { sel: 'button[type=submit]:has-text("Sign in")', kind: 'click', label: 'Sign in' }]);
    await Promise.all([n.waitForNavigation(), n.click('button[type=submit]:has-text("Sign in")')]);
    await settle(n, 800);
    if (n.url().includes('/security') || n.url().includes('/device')) WARN.push('landed on ' + n.url());
    await step(n, 4, 'F15', 'Your dashboard', 'The banner says what to do first. My records shows each record and its status.',
      [{ sel: '.pcg-hero', kind: 'result', label: 'What to do first' }, { sel: '.pcg-rows', kind: 'field', label: 'My records' }], { noScroll: true });

    // ============ 5. SOI
    await n.locator('.pcg-row', { hasText: 'SOI profile' }).first().locator('a, button').last().click(); await settle(n, 1000);
    if (await n.locator('a:has-text("Edit SOI")').count()) { await n.click('a:has-text("Edit SOI")'); await settle(n, 1000); }
    for (const [model, val] of [['basic.last_name', P.last], ['basic.first_name', P.first]]) {
      const el = n.locator(`[x-model="${model}"]`).first();
      if (!(await el.inputValue().catch(() => ''))) await typeIn(n, `[x-model="${model}"]`, val);
    }
    if (!(await n.locator('[x-model="basic.birthday"]').inputValue().catch(() => ''))) await setVal(n, '[x-model="basic.birthday"]', P.dob);
    await step(n, 5, 'F16', 'SOI step 1: basic information', 'Six steps, listed on top. Check your name and birth date; correct anything wrong.',
      [{ sel: '[x-model="basic.last_name"]', kind: 'field', label: 'Last name' }, { sel: '[x-model="basic.first_name"]', kind: 'field', label: 'First name' }, { sel: '[x-model="basic.birthday"]', kind: 'field', label: 'Birth date' }]);
    await step(n, 5, 'F17', 'Save the step', 'Select Next step: each step is saved before the next opens.',
      [{ sel: 'button[x-show="step === 1"]', kind: 'click', label: 'Next step' }]);
    const soiNext = async k => {
      await n.locator(`button[x-show="step === ${k}"]`).click(); await n.waitForTimeout(1600);
      const err = await n.locator('.swal2-icon-error').count();
      if (err) { WARN.push(`SOI step ${k}: ` + (await n.locator('.swal2-html-container').innerText().catch(() => ''))); await n.click('.swal2-confirm').catch(() => {}); }
    };
    await soiNext(1);
    await soiNext(2);
    // the list starts with one empty row; Add only when no row is shown
    if (!(await n.locator('[x-model="dep.name"] >> visible=true').count())) { await n.locator('button.soi-add:visible').first().click(); await n.waitForTimeout(400); }
    const depName = n.locator('[x-model="dep.name"] >> visible=true').last();
    await depName.click(); await depName.pressSequentially(P.last === 'Dela Cruz' ? 'Liza Dela Cruz' : 'Teresa Villanueva', { delay: 28 });
    await n.locator('select[x-model="dep.relationship"] >> visible=true').last().evaluate(el => { const o = [...el.options].find(o => /mother|parent/i.test(o.textContent)) || [...el.options].find(o => o.value); el.value = o.value; el.dispatchEvent(new Event('change', { bubbles: true })); });
    await n.locator('input[x-model="dep.bday"] >> visible=true').last().evaluate(el => { el.value = '1972-05-09'; el.dispatchEvent(new Event('input', { bubbles: true })); });
    await step(n, 5, 'F18', 'Step 3: dependents', 'Select Add, then type the name, relationship and birthday.',
      [{ sel: 'button.soi-add', kind: 'click', label: 'Add' }, { sel: '[x-model="dep.name"]', kind: 'field', label: 'Name' }, { sel: 'select[x-model="dep.relationship"]', kind: 'field', label: 'Relationship' }]);
    await soiNext(3);
    await step(n, 5, 'F19', 'Steps 4 and 5', 'Education and training; appointments and duties. Add rows that apply, then Next step.',
      [{ sel: 'button[x-show="step === 4"]', kind: 'click', label: 'Next step' }]);
    await soiNext(4); await soiNext(5);
    await step(n, 5, 'F20', 'Step 6, then submit', 'Awards and career. Select "Save and submit SOI".',
      [{ sel: 'button[x-show="step === 6"]:has-text("Save and submit")', kind: 'click', label: 'Save and submit SOI' }]);
    await n.locator('button[x-show="step === 6"]:has-text("Save and submit")').click();
    await n.waitForSelector('.swal2-popup'); await n.waitForTimeout(500);
    await step(n, 5, 'F21', 'Confirm', 'Select "Yes, submit my SOI" if everything is correct.',
      [{ sel: '.swal2-confirm', kind: 'click', label: 'Yes, submit my SOI' }], { noScroll: true });
    await n.click('.swal2-confirm'); await n.waitForTimeout(2500);
    await n.click('.swal2-confirm', { timeout: 2000 }).catch(() => {});
    await settle(n, 1000);
    if (!sql(`select ifnull(soi_submitted_at,'') from users where id=${uid}`)) WARN.push('SOI not submitted');
    await n.goto(BASE + '/profile'); await settle(n, 1000);
    if (await n.locator('a:has-text("Edit SOI")').count()) { await n.click('a:has-text("Edit SOI")'); await settle(n, 1000); }
    await n.locator('[x-model="basic.first_name"]').click().catch(() => {}); await n.keyboard.type('x').catch(() => {}); await n.waitForTimeout(600);
    await step(n, 5, 'F22', 'Submitted: read-only', 'Changes now go through your Adjutant or HR Unit Admin.',
      [{ sel: '.swal2-popup, .soi-submitted-note, .pcg-toast', kind: 'error', label: 'Locked' }], { noScroll: true });
    await n.click('.swal2-confirm', { timeout: 800 }).catch(() => {});

    // ============ 6. documents and 201
    await n.goto(BASE + '/upload-documents'); await settle(n, 900);
    await step(n, 6, 'F23', 'Required documents', 'One PDF per box. Clearances also need their valid-until date.',
      [{ sel: 'article.ud-doc:has(#lbl-soi)', kind: 'field', label: 'SOI' }, { sel: 'article.ud-doc:has(#lbl-nbi_clearance)', kind: 'caution', label: 'NBI clearance + valid until' }]);
    await n.setInputFiles('input[name=soi]', PDF).catch(e => WARN.push('soi file: ' + e.message.split('\n')[0]));
    await n.setInputFiles('input[name=nbi_clearance]', PDF).catch(e => WARN.push('nbi file: ' + e.message.split('\n')[0]));
    await n.fill('[name=nbi_clearance_expiration]', iso(new Date(Date.now() + 200 * 864e5))).catch(() => {});
    await n.setInputFiles('input[name=ofr]', PDF).catch(() => {});
    await step(n, 6, 'F24', 'Choose the files', 'Choose each file, set Valid until, then select "Save and upload".',
      [{ sel: '[name=nbi_clearance_expiration]', kind: 'field', label: 'Valid until' }, { sel: 'button:has-text("Save and upload")', kind: 'click', label: 'Save and upload' }]);
    await Promise.all([n.waitForNavigation({ timeout: 15000 }), n.click('button:has-text("Save and upload")')]).catch(() => {});
    await settle(n, 900);
    await step(n, 6, 'F25', 'Waiting for the unit checker', 'Every box locks until the checker decides.',
      [{ sel: '.pcg-alert, [role=status]', kind: 'result', label: 'Status' }], { noScroll: true });
    await n.goto(BASE + '/upload-201'); await settle(n, 800);
    await n.setInputFiles('input[name=appointment]', PDF).catch(e => WARN.push('201 appointment: ' + e.message.split('\n')[0]));
    await step(n, 6, 'F26', '201 files', 'Choose a file for a section (here B. Appointment), then select "Upload files".',
      [{ sel: '*:has(> input[name=appointment]), label[for=appointment]', kind: 'field', label: 'B. Appointment' }, { sel: 'button:has-text("Upload files")', kind: 'click', label: 'Upload files' }]);
    await Promise.all([n.waitForNavigation({ timeout: 15000 }), n.locator('form[action$="/upload-201"] [type=submit]').first().click()]).catch(() => {});

    // ============ 7. off camera: the M1 checker approves the documents; the member is told
    const offCtx = await browser.newContext({ viewport: DESK });
    const u = await offCtx.newPage();
    await u.goto(BASE + '/unit/login'); await u.fill('#email', 'm1@demo.test'); await u.fill('#password', 'Demo@12345');
    await Promise.all([u.waitForNavigation(), u.click('button[type=submit]')]);
    if (u.url().includes('/unit/two-factor')) await lib.passUnitCode(u, 'm1@demo.test');
    await u.goto(BASE + '/unit/dashboardM1'); await settle(u, 800);
    const row = u.locator('.uc-table tr', { hasText: P.serial }).first();
    if (await row.count()) {
      await row.getByRole('button', { name: /Review/ }).click(); await u.waitForSelector('#uc-dialog[open] #uc-items .uc-item');
      await Promise.all([u.waitForNavigation(), u.click('#uc-approve-btn')]);
    } else WARN.push('M1 queue: record not found');
    await offCtx.close();
    await n.goto(BASE + '/dashboard'); await settle(n, 900);
    await step(n, 7, 'F27', 'A new notification', 'The bell shows that something was decided.',
      [{ sel: '.pcg-bell', kind: 'click', label: 'Notifications' }], { noScroll: true });
    await n.click('.pcg-bell'); await settle(n, 800);
    await step(n, 7, 'F28', 'Read the decision', 'A returned item comes back with the checker\'s comment and opens again.',
      [{ sel: 'main li, main article, main .pcg-card', kind: 'result', label: 'Decision' }], { noScroll: true });

    // ============ 8. leave
    await n.goto(BASE + '/leave'); await settle(n, 900);
    const days = await n.locator('.lc-day[data-date]').evaluateAll(cs => cs.map(c => c.getAttribute('data-date')));
    const today = iso(new Date());
    const future = days.filter(d => d > today);
    const d1 = future[7] || future[0], d2 = future[8] || future[1];
    if (d1) await n.locator(`.lc-day[data-date="${d1}"]`).first().click();
    await n.waitForTimeout(500);
    if (d2) await n.locator(`.lc-day[data-date="${d2}"]`).first().click();
    await n.waitForTimeout(500);
    await step(n, 8, 'F29', 'Pick the days', 'Click the first day, then the last day of your leave.',
      [{ sel: '#leave-credits-heading', kind: 'result', label: 'Leave credits' }, { sel: '.lc-day.is-selected, .lc-day[aria-selected="true"], .lc-day.is-start', kind: 'field', label: 'Your days' }]);
    if (!(await n.inputValue('#leave-start').catch(() => ''))) { await setVal(n, '#leave-start', d1); await setVal(n, '#leave-end', d2); }
    await n.check('input[name=leave_type][value=pass]');
    await typeIn(n, '#leave-reason', 'Family matter in the province.');
    await step(n, 8, 'F30', 'Type and reason', 'Choose the type (here a Pass), add a reason, then select "File leave".',
      [{ sel: 'label:has(input[name=leave_type][value=pass])', kind: 'field', label: 'Pass' }, { sel: '#leave-reason', kind: 'field', label: 'Reason' }, { sel: '.lc-form__submit', kind: 'click', label: 'File leave' }]);
    await Promise.all([n.waitForNavigation({ timeout: 10000 }), n.click('.lc-form__submit')]).catch(() => {});
    await settle(n, 800);
    await step(n, 8, 'F31', 'Leave filed', 'Pending until your unit checker decides; you are notified either way.',
      [{ sel: '#leave-mine-heading', kind: 'result', label: 'My leave' }]);
    if (sql(`select count(*) from leave_requests where serial_number='${P.serial}'`) === '0') WARN.push('leave not filed');

    // ============ 9. training, app, security
    await n.goto(BASE + '/applicant/operational-training'); await settle(n, 900);
    await step(n, 9, 'F32', 'Training tracks', 'Courses set for your rank and years in grade. Choose your time in grade.',
      [{ sel: '.tt-fact, .tt-lede', kind: 'result', label: 'Your rank' }, { sel: 'a:has-text("1 year")', kind: 'click', label: 'Time in grade' }]);
    await n.goto(BASE + '/mobile-app'); await settle(n, 800);
    await step(n, 9, 'F33', 'The Android app', 'Available once your SOI is submitted.',
      [{ sel: 'main .pcg-btn--cta', kind: 'click', label: 'Download the app' }], { noScroll: true });
    await n.goto(BASE + '/security'); await settle(n, 800);
    await step(n, 9, 'F34', 'Sign-in and devices', 'Turn on an emailed sign-in code; see the devices that signed in.',
      [{ sel: 'main form, main .pcg-card', kind: 'field', label: 'Sign-in code' }], { noScroll: true });

    const errs = [a, g].flatMap(x => x.jsErrors);
    if (errs.length) WARN.push('JS errors: ' + [...new Set(errs)].slice(0, 4).join(' | '));
  } catch (err) {
    WARN.push('CRASH: ' + err.message.split('\n')[0]);
    console.error(err);
  }
  for (const pg of PAGES) {
    await pg.page.context().close().catch(() => {});
    pg.path = await pg.page.video().path().catch(() => null);
    delete pg.page;
  }
  fs.writeFileSync(path.join(VIDEO_DIR, 'timeline.json'), JSON.stringify({ pages: PAGES, marks: MARKS, pauses: PAUSES }, null, 1));
  const title = OFFICER ? 'Walkthrough: commissioned officer' : 'Walkthrough: non-officer';
  fs.writeFileSync(path.join(VIDEO_DIR, 'film.json'), JSON.stringify({
    title, subtitle: 'From registration to everyday use in MEPCOM HRMIS', note: 'MEPCOM HRMIS · development copy with sample data',
    outroTitle: 'End of the walkthrough', outroSub: 'Every step was performed live in the HRMIS; nothing was staged',
    file: OFFICER ? 'MEPCOM_HRMIS_Walkthrough_Officer.mp4' : 'MEPCOM_HRMIS_Walkthrough_Non-officer.mp4',
    chapters: OFFICER ? 'MEPCOM_HRMIS_Walkthrough_Officer_chapters.txt' : 'MEPCOM_HRMIS_Walkthrough_Non-officer_chapters.txt',
  }, null, 1));
  console.log('marks', MARKS.length, 'warnings', WARN.length); WARN.forEach(w => console.log('WARN', w));
  await browser.close();
})();
