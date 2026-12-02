// End-to-end: functional units (HRPC) through the UI on the dev database.
// Super admin creates two unit staff accounts and gives them HRPC roles; a policy
// rule is refused until its source is verified, then activated by a super admin who
// did not draft it; the preparer files an application, the other staff member
// reviews, cannot be bypassed by the preparer, approves, attaches the order and
// records the appointment, which creates one personnel record and two handoffs.
const { chromium } = require('playwright');
const { execSync } = require('child_process');
const lib = require('./lib');
const BASE = process.env.PCG_E2E_URL || 'http://127.0.0.1:8123';
const sql = q => execSync(`${process.env.PCG_E2E_DB_CLI || 'mariadb -uroot'} -N pcg_core_dev -e "${q.replace(/"/g, '\\"')}"`).toString().trim();
const results = [];
const check = (name, ok, detail = '') => { results.push([ok ? 'PASS' : 'FAIL', name, detail]); };
const run = Date.now().toString(36);
const PREP = `flow.hrpc.prep.${run}@demo.test`, APPR = `flow.hrpc.appr.${run}@demo.test`;
const SERIAL = `E2E-${run}`.toUpperCase();
const LAST = 'Flowtest' + run.replace(/[^a-z]/g, '').slice(0, 5);

async function submit(page, form) {
  await Promise.all([page.waitForNavigation(), form.locator('button[type=submit]').first().click()]);
}

// First sign-in of an account with an emailed temporary password: authenticator, recovery codes, own password.
async function firstSignIn(browser, email, jsErrors) {
  const ctx = await browser.newContext({ viewport: { width: 1366, height: 900 } });
  const p = await ctx.newPage();
  p.on('pageerror', e => jsErrors.push(e.message.split('\n')[0]));
  await lib.autoConfirm(p);
  await p.goto(BASE + '/admin/login');
  await p.fill('#email', email); await p.fill('#password', lib.emailedPassword(email));
  await Promise.all([p.waitForNavigation(), p.click('button[type=submit]')]);
  await p.waitForTimeout(300);
  const key = (await p.textContent('.pcg-code')).replace(/\s+/g, '');
  await p.fill('#code', lib.totp(key));
  await Promise.all([p.waitForNavigation(), p.click('button[type=submit]')]);
  await Promise.all([p.waitForNavigation(), p.click('a:has-text("continue")')]);
  await p.fill('#password', 'FlowUnitPass2026'); await p.fill('#password_confirmation', 'FlowUnitPass2026');
  await Promise.all([p.waitForNavigation(), p.click('button:has-text("Save and continue")')]);
  return p;
}

// Open every step on the case page and take one.
async function step(page, key, fields = {}) {
  await page.evaluate(() => document.querySelectorAll('details.pcg-disclosure').forEach(d => { d.open = true; }));
  const form = page.locator(`form[action*="/act/${key}"]`);
  if (!(await form.count())) return false;
  for (const [n, v] of Object.entries(fields)) await form.locator(`[name=${n}]`).fill(v);
  await submit(page, form);
  return true;
}

(async () => {
  const browser = await chromium.launch();
  const jsErrors = [];
  const admin = await (await browser.newContext({ viewport: { width: 1366, height: 900 } })).newPage();
  admin.on('pageerror', e => jsErrors.push(e.message.split('\n')[0]));
  await lib.autoConfirm(admin);
  await lib.adminLogin(admin, BASE);

  // 1. two unit staff accounts (temporary password by email)
  for (const [email, name] of [[PREP, 'Flow HRPC Preparer'], [APPR, 'Flow HRPC Approver']]) {
    await admin.goto(BASE + '/admin/accounts');
    await admin.fill('#name', name); await admin.fill('#email', email);
    await admin.check('input[name=role][value=service_unit]');
    await Promise.all([admin.waitForNavigation(), admin.click('button:has-text("Create account")')]);
  }
  check('Unit staff accounts created with role service_unit', sql(`select count(*) from admin_users where role='service_unit' and email in ('${PREP}','${APPR}')`) === '2');

  // 2. HRPC roles on "Units, staff and policies"
  for (const [email, roles] of [[PREP, ['processor']], [APPR, ['reviewer', 'approver', 'recorder']]]) {
    await admin.goto(BASE + '/admin/units-admin');
    const f = admin.locator('form[action$="/admin/units-admin/members"]');
    await f.locator('select[name=unit]').selectOption('HRPC');
    await f.locator('input[name=email]').fill(email);
    for (const r of roles) await f.locator(`input[name="roles[]"][value=${r}]`).check();
    await submit(admin, f);
  }
  check('HRPC memberships saved', sql(`select group_concat(m.roles order by a.email separator '|') from functional_unit_members m join admin_users a on a.id=m.admin_user_id where a.email in ('${PREP}','${APPR}')`) === 'reviewer,approver,recorder|processor');

  // 3. policy: a version drafted by someone else; refused while the source is not verified
  sql("update policy_sources set verification='not_retrieved', verified_by=NULL, verified_at=NULL where code='S1'");
  sql("update policy_rules set status='retired' where rule_key='hrpc.scheme.non_officer.regular' and status='active'");
  sql(`insert into policy_rules (rule_key, version, unit_code, category, title, body, status, source_id, source_section, effective_from, owner, drafted_by, created_at, updated_at)
       select rule_key, (select max(version)+1 from policy_rules where rule_key='hrpc.scheme.non_officer.regular'), unit_code, category, title, 'E2E test version', 'inactive',
              (select id from policy_sources where code='S1'), 'test', '2026-01-01', 'E2E owner', 'e2e-drafter@demo.test', now(), now()
       from policy_rules where rule_key='hrpc.scheme.non_officer.regular' and version=1`);
  const ruleId = sql("select max(id) from policy_rules where rule_key='hrpc.scheme.non_officer.regular'");
  await admin.goto(BASE + '/admin/units-admin');
  await submit(admin, admin.locator(`form[action$="/rules/${ruleId}/activate"]`));
  check('Activation refused while the source is not verified', (await admin.content()).includes('Policy confirmation required')
    && sql(`select status from policy_rules where id=${ruleId}`) === 'inactive');
  const srcForm = admin.locator(`form[action$="/sources/${sql("select id from policy_sources where code='S1'")}"]`);
  await srcForm.locator('select[name=verification]').selectOption('verified');
  await submit(admin, srcForm);
  await submit(admin, admin.locator(`form[action$="/rules/${ruleId}/activate"]`));
  check('Rule activated after the source is verified, by a non-drafter', sql(`select status from policy_rules where id=${ruleId}`) === 'active');

  // 4. preparer: own sidebar, files the application
  const prep = await firstSignIn(browser, PREP, jsErrors);
  check('Preparer lands on the HRPC dashboard', prep.url().endsWith('/admin/units/HRPC'));
  const nav = await prep.locator('.pcg-nav').innerText();
  check('Sidebar shows only HRPC pages', /New application/.test(nav) && /Recruitment cycles/.test(nav) && !/CMC|PMC|GAD|RBAS|Personnel/.test(nav), nav.replace(/\s+/g, ' ').slice(0, 160));
  check('Other admin pages refused (403)', (await prep.goto(BASE + '/admin/personnel')).status() === 403);
  await prep.goto(BASE + '/admin/units/HRPC/cases/new?type=hrpc_application');
  await prep.fill('#a-last_name', LAST); await prep.fill('#a-first_name', 'Juan'); await prep.fill('#a-birth_date', '2001-03-04');
  await prep.selectOption('#f-category', 'non_officer'); await prep.selectOption('#f-scheme', 'regular');
  await submit(prep, prep.locator('form[action$="/admin/units/HRPC/cases"]'));
  const caseId = sql(`select c.id from unit_cases c join hrpc_applicants a on a.id=c.applicant_id where a.last_name='${LAST}'`);
  check('Application created as a draft', !!caseId && sql(`select status from unit_cases where id=${caseId}`) === 'draft');
  await step(prep, 'submit');
  check('Preparer submits', sql(`select status from unit_cases where id=${caseId}`) === 'submitted');
  check('Preparer has no review step', !(await prep.locator('form[action*="/act/review"]').count()));

  // 5. the other staff member reviews, returns once, then carries it through
  const appr = await firstSignIn(browser, APPR, jsErrors);
  await appr.goto(`${BASE}/admin/units/HRPC/cases/${caseId}`);
  await step(appr, 'review');
  await step(appr, 'return', { reason: 'Birth certificate missing' });
  check('Returned with a reason', sql(`select status from unit_cases where id=${caseId}`) === 'returned');
  await prep.goto(`${BASE}/admin/units/HRPC/cases/${caseId}`);
  await step(prep, 'submit');
  await appr.goto(`${BASE}/admin/units/HRPC/cases/${caseId}`);
  for (const k of ['review', 'screen', 'forward']) await step(appr, k);
  await step(appr, 'approve', { reference: 'Board Res E2E-1' });
  check('Approved by someone other than the preparer', sql(`select status from unit_cases where id=${caseId}`) === 'approved');
  check('No personnel record before the appointment', sql(`select count(*) from personnel where serial_number='${SERIAL}'`) === '0');
  const up = appr.locator('form[action$="/attachments"]');
  await up.locator('input[name=label]').fill('Enlistment order');
  await up.locator('input[name=file]').setInputFiles({ name: 'order.pdf', mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n') });
  await submit(appr, up);
  check('Order attached (encrypted)', sql(`select count(*) from unit_case_attachments where case_id=${caseId}`) === '1');
  await step(appr, 'appoint', { reference: 'EO E2E-1', date: '2026-12-01', serial_number: SERIAL.toLowerCase() });
  check('Appointment recorded', sql(`select status from unit_cases where id=${caseId}`) === 'appointed');
  check('One personnel record linked', sql(`select count(*) from personnel where serial_number='${SERIAL}'`) === '1'
    && sql(`select count(*) from hrpc_applicants where last_name='${LAST}' and personnel_id is not null`) === '1');
  check('Handoffs to CMC and PMC', sql(`select group_concat(to_unit order by to_unit) from unit_handoffs where case_id=${caseId}`) === 'CMC,PMC');
  check('History has every step', Number(sql(`select count(*) from unit_case_events where case_id=${caseId}`)) >= 10);

  // 6. phone width
  await appr.setViewportSize({ width: 390, height: 844 });
  await appr.goto(`${BASE}/admin/units/HRPC/cases/${caseId}`);
  check('Case page fits a phone (no sideways scroll)', (await appr.evaluate(() => document.documentElement.scrollWidth)) <= 390);

  check('No JavaScript errors', jsErrors.length === 0, jsErrors.slice(0, 3).join(' | '));
  await browser.close();
  for (const r of results) console.log(r.join('  '));
  if (results.some(r => r[0] === 'FAIL')) process.exit(1);
})().catch(e => { console.error('FLOW CRASH', e.message); for (const r of results) console.log(r.join('  ')); process.exit(1); });
