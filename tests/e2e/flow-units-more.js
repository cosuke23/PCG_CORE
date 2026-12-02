// End-to-end: CMC, PMC, GAD and RBAS through the UI on the dev database (HRPC is flow-units.js).
// Two unit staff accounts (A prepares, B reviews/decides/records) plus the demo super admin as
// the CMC approver, so every separation-of-duty rule can be exercised by real sign-ins.
const { chromium } = require('playwright');
const { execSync } = require('child_process');
const lib = require('./lib');
const BASE = process.env.PCG_E2E_URL || 'http://127.0.0.1:8123';
const sql = q => execSync(`${process.env.PCG_E2E_DB_CLI || 'mariadb -uroot'} -N pcg_core_dev -e "${q.replace(/"/g, '\\"')}"`).toString().trim();
const results = [];
const check = (name, ok, detail = '') => { results.push([ok ? 'PASS' : 'FAIL', name, detail]); };
const run = Date.now().toString(36);
const A = `flow.units.a.${run}@demo.test`, B = `flow.units.b.${run}@demo.test`;
const PDF = { name: 'order.pdf', mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n') };

async function submit(page, form) {
  await Promise.all([page.waitForNavigation(), form.locator('button[type=submit]').first().click()]);
}
async function open(page, code, id) { await page.goto(`${BASE}/admin/units/${code}/cases/${id}`); }
async function canStep(page, key) {
  await page.evaluate(() => document.querySelectorAll('details.pcg-disclosure').forEach(d => { d.open = true; }));
  return (await page.locator(`form[action*="/act/${key}"]`).count()) > 0;
}
async function step(page, key, fields = {}) {
  if (!(await canStep(page, key))) return false;
  const form = page.locator(`form[action*="/act/${key}"]`);
  for (const [n, v] of Object.entries(fields)) {
    const el = form.locator(`[name=${n}]`);
    if ((await el.evaluate(e => e.tagName)) === 'SELECT') await el.selectOption(v); else await el.fill(v);
  }
  await submit(page, form);
  return true;
}
async function attach(page, label) {
  const up = page.locator('form[action$="/attachments"]');
  await up.locator('input[name=label]').fill(label);
  await up.locator('input[name=file]').setInputFiles(PDF);
  await submit(page, up);
}
// New case through the form; returns its id.
async function create(page, code, type, fields) {
  await page.goto(`${BASE}/admin/units/${code}/cases/new?type=${type}`);
  for (const [id, v] of Object.entries(fields)) {
    const el = page.locator('#' + id);
    if ((await el.evaluate(e => e.tagName)) === 'SELECT') await el.selectOption(v); else await el.fill(v);
  }
  await submit(page, page.locator(`form[action$="/admin/units/${code}/cases"]`));
  return sql(`select max(c.id) from unit_cases c join admin_users a on a.id=c.created_by where c.case_type='${type}' and a.email='${A}'`);
}
const status = id => sql(`select status from unit_cases where id=${id}`);

(async () => {
  const browser = await chromium.launch();
  const jsErrors = [];
  const admin = await (await browser.newContext({ viewport: { width: 1366, height: 900 } })).newPage();
  admin.on('pageerror', e => jsErrors.push(e.message.split('\n')[0]));
  await lib.autoConfirm(admin);
  await lib.adminLogin(admin, BASE);

  for (const [email, name] of [[A, 'Flow Units Preparer'], [B, 'Flow Units Checker']]) {
    await admin.goto(BASE + '/admin/accounts');
    await admin.fill('#name', name); await admin.fill('#email', email);
    await admin.check('input[name=role][value=service_unit]');
    await Promise.all([admin.waitForNavigation(), admin.click('button:has-text("Create account")')]);
  }
  const memberships = [
    ['CMC', A, ['processor']], ['CMC', B, ['reviewer', 'recorder']], ['CMC', 'admin@demo.test', ['approver']],
    ['PMC', A, ['processor', 'sensitive_handler']], ['PMC', B, ['reviewer', 'recorder', 'sensitive_handler']],
    ['GAD', A, ['processor', 'sensitive_handler']], ['GAD', B, ['head', 'reviewer', 'approver']],
    ['RBAS', A, ['processor']], ['RBAS', B, ['reviewer', 'approver', 'recorder']],
  ];
  for (const [unit, email, roles] of memberships) {
    await admin.goto(BASE + '/admin/units-admin');
    const f = admin.locator('form[action$="/admin/units-admin/members"]');
    await f.locator('select[name=unit]').selectOption(unit);
    await f.locator('input[name=email]').fill(email);
    for (const r of roles) await f.locator(`input[name="roles[]"][value=${r}]`).check();
    await submit(admin, f);
  }
  check('Memberships for CMC, PMC, GAD and RBAS saved', sql(`select count(*) from functional_unit_members m join admin_users a on a.id=m.admin_user_id where a.email in ('${A}','${B}')`) === '8');

  const a = await lib.firstAdminSignIn(browser, BASE, A, jsErrors);
  const b = await lib.firstAdminSignIn(browser, BASE, B, jsErrors);
  const navA = await a.locator('.pcg-nav').innerText();
  check('Sidebar lists the four units of the account, not HRPC', ['CMC', 'PMC', 'GAD', 'RBAS'].every(u => navA.includes(u)) && !navA.includes('HRPC') && navA.includes('New GAD plan and budget'), navA.replace(/\s+/g, ' ').slice(0, 200));

  // ---------------------------------------------------------------- CMC promotion dossier
  const person = sql("select concat(p.id,'|',p.serial_number,'|',p.rank_id) from personnel p join personnel_assignments s on s.personnel_id=p.id and s.end_date is null where p.serial_number='DEMO-0005' limit 1").split('|');
  const target = sql(`select id from ranks where id <> ${person[2]} and code in ('PO2','PO1') order by code='PO2' desc limit 1`);
  // promotions must be later than the last one recorded (re-runs on the same dev database)
  const orderDate = sql(`select date_format(greatest('2026-12-01', coalesce(max(effective_date) + interval 1 day, '2026-12-01')), '%Y-%m-%d') from promotions where personnel_id=${person[0]}`);
  const cmc = await create(a, 'CMC', 'cmc_promotion', { serial_number: person[1], 'f-category': 'non_officer', 'f-target_rank_id': target });
  check('CMC dossier created', !!cmc && status(cmc) === 'draft');
  await open(a, 'CMC', cmc); await step(a, 'submit');
  await open(b, 'CMC', cmc); await step(b, 'recommend', { reference: 'Board E2E-1' });
  await open(b, 'CMC', cmc);
  check('Recorder of the recommendation has no approve step', !(await canStep(b, 'approve')));
  await open(admin, 'CMC', cmc); await step(admin, 'approve', { reference: 'Appr E2E-1', date: orderDate });
  check('Approved by a different person', status(cmc) === 'approved' && sql(`select rank_id from personnel where id=${person[0]}`) === person[2]);
  await open(b, 'CMC', cmc); await attach(b, 'Promotion order');
  await step(b, 'order', { reference: `PO E2E-${run}`, date: orderDate });
  check('Promotion order changes the rank, with history', status(cmc) === 'effective' && sql(`select rank_id from personnel where id=${person[0]}`) === target
    && sql(`select count(*) from promotions where personnel_id=${person[0]} and order_reference='PO E2E-${run}'`) === '1');
  await b.goto(`${BASE}/admin/units/CMC/career/${person[0]}`);
  check('Career profile shows the new rank history and awards card', /Rank history/.test(await b.content()) && /Awards and decorations|award/.test(await b.content()));

  // ---------------------------------------------------------------- PMC absence and leave check
  const abs = await create(a, 'PMC', 'pmc_absence', { serial_number: person[1], 'f-absence_from': '2026-11-28' });
  check('Absence starts as pending verification (not AWOL)', status(abs) === 'pending_verification');
  await open(b, 'PMC', abs); await step(b, 'review'); await step(b, 'forward');
  await open(b, 'PMC', abs); await step(b, 'record_awol', { reference: 'Order E2E-7', date: '2026-12-01' });
  check('AWOL refused without the attached order', status(abs) === 'for_decision');
  await attach(b, 'AWOL order'); await step(b, 'record_awol', { reference: 'Order E2E-7', date: '2026-12-01' });
  check('AWOL recorded only from the evidenced order', status(abs) === 'awol_recorded');
  const lv = await create(a, 'PMC', 'pmc_leave_check', { serial_number: person[1], 'f-pool': 'annual' });
  await open(b, 'PMC', lv); await step(b, 'verify');
  check('Leave balance verified', status(lv) === 'verified');
  check('Leave monitoring page opens', (await b.goto(BASE + '/admin/units/PMC/leave')).status() === 200);

  // ---------------------------------------------------------------- GAD plan, report, referral
  const plan = await create(a, 'GAD', 'gad_plan', { 'f-year': '2026', 'f-office': 'MEPCOM' });
  await open(a, 'GAD', plan);
  const item = a.locator('form[action$="/items"]');
  await item.locator('[name=activity]').fill('Gender sensitivity training');
  await item.locator('[name=budget]').fill('50000');
  await item.locator('[name=participants_female]').fill('3');
  await item.locator('[name=participants_male]').fill('12');
  await submit(a, item);
  check('GAD line added', sql(`select count(*) from unit_case_items where case_id=${plan}`) === '1');
  await step(a, 'submit');
  check('GAD preparer cannot approve', !(await canStep(a, 'approve')));
  await open(b, 'GAD', plan); await step(b, 'review'); await step(b, 'approve', { reference: 'GPB E2E-1' });
  check('GAD plan approved', status(plan) === 'approved');
  await b.goto(BASE + '/admin/units/GAD/report?year=2026');
  const rep = await b.content();
  check('GAD report hides small groups', rep.includes('fewer than 5') && /12/.test(rep));
  const ref = await create(a, 'GAD', 'gad_referral', { 'f-designated_body': 'codi', 'f-received_on': '2026-11-30' });
  check('Referral created by a handler', !!ref && status(ref) === 'received');
  check('Referral hidden from a GAD member who is not a handler', (await b.goto(`${BASE}/admin/units/GAD/cases/${ref}`)).status() === 404);
  check('Referral hidden from a super admin who is not a handler', (await admin.goto(`${BASE}/admin/units/GAD/cases/${ref}`)).status() === 404);

  // ---------------------------------------------------------------- RBAS claim
  const clm = await create(a, 'RBAS', 'rbas_claim', { serial_number: person[1], 'f-claim_type': 'benefit_claim' });
  await open(a, 'RBAS', clm);
  const ben = a.locator('form[action$="/beneficiaries"]');
  await ben.locator('[name=name]').fill('Maria Dela Cruz'); await ben.locator('[name=relationship]').fill('Spouse');
  await submit(a, ben);
  await step(a, 'submit');
  await open(b, 'RBAS', clm);
  const ver = b.locator('form[action*="/beneficiaries/"]').first();
  await ver.locator('[name=reference]').fill('Cert E2E-1');
  await submit(b, ver);
  check('Beneficiary verified by another person with a reference', sql(`select status from unit_case_beneficiaries where case_id=${clm}`) === 'verified');
  await step(b, 'to_clearance'); await step(b, 'forward_review'); await step(b, 'approve', { reference: 'Appr RBAS E2E' });
  check('Approval is not payment', status(clm) === 'approved' && !sql(`select data from unit_cases where id=${clm}`).includes('finance_outcome'));
  await open(a, 'RBAS', clm); await step(a, 'forward_office', { reference: 'Transmittal E2E' });
  await open(b, 'RBAS', clm); await attach(b, 'Disbursement voucher');
  await step(b, 'record_outcome', { reference: 'DV E2E-1', date: '2026-12-01', outcome: 'paid' });
  check('"Paid" only from the recorded, evidenced outcome', status(clm) === 'outcome_recorded' && sql(`select data from unit_cases where id=${clm}`).includes('"result":"paid"'));

  // ---------------------------------------------------------------- export and phone width
  const csv = await b.request.get(BASE + '/admin/units/RBAS/export');
  check('RBAS export downloads', csv.status() === 200 && (await csv.text()).includes('RBAS-CLM'));
  await b.setViewportSize({ width: 390, height: 844 });
  for (const [code, id] of [['CMC', cmc], ['PMC', abs], ['GAD', plan], ['RBAS', clm]]) {
    await open(b, code, id);
    check(`${code} case page fits a phone`, (await b.evaluate(() => document.documentElement.scrollWidth)) <= 390);
  }

  check('No JavaScript errors', jsErrors.length === 0, jsErrors.slice(0, 3).join(' | '));
  await browser.close();
  for (const r of results) console.log(r.join('  '));
  if (results.some(r => r[0] === 'FAIL')) process.exit(1);
})().catch(e => { console.error('FLOW CRASH', e.message); for (const r of results) console.log(r.join('  ')); process.exit(1); });
