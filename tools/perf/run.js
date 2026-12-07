#!/usr/bin/env node
// Load test for the HRMIS performance targets (docs/PERFORMANCE.md, TOR V5 IV.F).
// Times real HTTP requests at several concurrency levels and prints p50 / p95 / max
// per page, errors and requests a second. Read-only: GET requests only.
//
//   node tools/perf/run.js --base http://127.0.0.1:8123 --dev-login        # dev: signs in as the seeded super admin
//   PERF_ADMIN_COOKIE='name=value; ...' node tools/perf/run.js --base https://<host>   # another server: a signed-in admin's cookies
//   PERF_API_TOKEN=pcgk_... adds the API endpoints.
// Options: --levels 1,10,25  --requests 40 (per page and level)  --json out.json
//
// Every admin request is written to the audit log; on production run it outside office
// hours with a token and a test admin account made for the purpose.

const args = process.argv.slice(2);
const opt = (name, def) => { const i = args.indexOf('--' + name); return i >= 0 ? args[i + 1] : def; };
const flag = (name) => args.includes('--' + name);
const BASE = opt('base', 'http://127.0.0.1:8123').replace(/\/$/, '');
const LEVELS = opt('levels', '1,10,25').split(',').map(Number);
const PER = Number(opt('requests', '40'));

const PUBLIC = [['Health check', '/health'], ['Landing page', '/mepcom'], ['Member sign-in page', '/login']];
const ADMIN = [
  ['Registrations dashboard', '/admin/dashboard'],
  ['HRMIS overview', '/admin/hrmis'],
  ['Personnel list', '/admin/personnel'],
  ['Positions and complement', '/admin/positions'],
  ['Separations and attrition', '/admin/separations'],
  ['Readiness', '/admin/leave/readiness'],
  ['Promotion eligibility', '/admin/promotions'],
  ['Report: roster (page)', '/admin/reports?type=roster'],
  ['Report: roster (CSV)', '/admin/reports?type=roster&format=csv'],
  ['Report: training gaps', '/admin/reports?type=training_gaps'],
];
const API = [['API: personnel', '/api/v1/personnel?per_page=100'], ['API: complement', '/api/v1/complement']];

async function devCookie() {
  if (!/^https?:\/\/(127\.0\.0\.1|localhost)(:\d+)?$/.test(BASE)) throw new Error('--dev-login only works against a local dev server');
  const { chromium } = require('playwright');
  const lib = require('../../tests/e2e/lib.js');
  const b = await chromium.launch();
  const ctx = await b.newContext();
  const page = await ctx.newPage();
  await lib.adminLogin(page, BASE);
  const cookies = await ctx.cookies();
  await b.close();
  return cookies.map((c) => c.name + '=' + c.value).join('; ');
}

function pct(sorted, p) { return sorted.length ? sorted[Math.min(sorted.length - 1, Math.ceil((p / 100) * sorted.length) - 1)] : 0; }

async function measure(path, headers, level) {
  const times = []; let errors = 0; let next = 0;
  const t0 = performance.now();
  async function worker() {
    while (next < PER) {
      next++;
      const s = performance.now();
      try {
        const r = await fetch(BASE + path, { headers, redirect: 'manual' });
        await r.arrayBuffer();
        if (r.status !== 200) errors++;
      } catch (e) { errors++; }
      times.push(performance.now() - s);
    }
  }
  await Promise.all(Array.from({ length: level }, worker));
  const wall = (performance.now() - t0) / 1000;
  times.sort((a, b) => a - b);
  return { p50: pct(times, 50), p95: pct(times, 95), max: times[times.length - 1], errors, rps: PER / wall };
}

(async () => {
  const groups = [['public', PUBLIC, {}]];
  let cookie = process.env.PERF_ADMIN_COOKIE || null;
  if (!cookie && flag('dev-login')) cookie = await devCookie();
  if (cookie) groups.push(['admin', ADMIN, { cookie }]);
  if (process.env.PERF_API_TOKEN) groups.push(['api', API, { authorization: 'Bearer ' + process.env.PERF_API_TOKEN }]);

  const results = [];
  for (const [group, pages, headers] of groups) {
    for (const [label, path] of pages) {
      // one warm-up request (opcache, query cache)
      await fetch(BASE + path, { headers, redirect: 'manual' }).then((r) => r.arrayBuffer()).catch(() => {});
      for (const level of LEVELS) {
        const r = await measure(path, headers, level);
        results.push({ group, label, path, level, ...r });
        process.stderr.write('.');
      }
    }
  }
  process.stderr.write('\n');

  const ms = (v) => Math.round(v).toLocaleString('en-US');
  console.log(`Measured ${new Date().toISOString().slice(0, 16).replace('T', ' ')} UTC against ${BASE}, ${PER} requests per page and level.\n`);
  console.log('| Page | Users at once | p50 ms | p95 ms | max ms | Errors | Requests/s |');
  console.log('|---|---:|---:|---:|---:|---:|---:|');
  for (const r of results) console.log(`| ${r.label} | ${r.level} | ${ms(r.p50)} | ${ms(r.p95)} | ${ms(r.max)} | ${r.errors} | ${r.rps.toFixed(1)} |`);
  const out = opt('json', null);
  if (out) require('fs').writeFileSync(out, JSON.stringify({ base: BASE, per: PER, levels: LEVELS, results }, null, 2));
  if (results.some((r) => r.errors)) process.exitCode = 1;
})().catch((e) => { console.error(e.message); process.exit(2); });
