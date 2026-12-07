// Per-role walkthrough film for the unit checker and the M1 checker: from the account the
// administrator creates, through the first sign-in (emailed temporary password, emailed code,
// own password), to the daily work. Live on the development database, about 6 minutes, Kokoro
// narration. Same steps as film.js:
//
//   node tools/walkthrough/film-checker.js ROLE OUT_DIR --lines
//   KOKORO_SPEED=1.1 KOKORO_DIR=<models> python3 tools/walkthrough/kokoro_say.py OUT_DIR/video/voice/lines.json
//   bash tools/walkthrough/reseed.sh
//   node tools/walkthrough/film-checker.js ROLE OUT_DIR
//   WALKTHROUGH_ACTION_SPEED=2.5 node tools/walkthrough/build_video.js OUT_DIR
//
// ROLE is unit (own-unit checker of MEPLEF) or m1 (M1 checker, every unit). Needs the dev mail
// log (MAIL_MAILER=log, MAIL_LOG_CHANNEL=mail): the temporary password and the code are read
// there, as the checker would read them in their inbox. Never point this at the real pcg_core.
const { chromium } = require('playwright');
const path = require('path');
const lib = require('../../tests/e2e/lib');
const { createFilm, writeLines, sqlDev: sql } = require('./film_lib');

const ROLE = process.argv[2];
if (!['unit', 'm1'].includes(ROLE)) { console.error('ROLE must be unit or m1'); process.exit(1); }
const M1 = ROLE === 'm1';
const OUT = path.resolve(process.argv[3] || `film-${ROLE}`);
const BASE = process.env.PCG_E2E_URL || 'http://127.0.0.1:8123';
const C = M1
  ? { name: 'Rosa Mendoza', email: 'rosa.mendoza@demo.test', unit: 'MEPCOM', label: 'M1 checker' }
  : { name: 'Jose Ramos', email: 'jose.ramos@demo.test', unit: 'MEPLEF', label: 'Unit checker (MEPLEF)' };
const OWN = 'CheckerFilm2026';

const PARTS = {
  1: ['The administrator creates the account', 'Super admin'],
  2: ['First sign-in', C.label],
  3: [M1 ? 'Document review, all units' : 'Document review', C.label],
  4: ['201 file review', C.label],
  5: ['Leave approval', C.label],
  6: ['Leave credits', C.label],
  7: [M1 ? 'Readiness across the command' : 'Readiness, duty roster and recall', C.label],
};

const N = {
  intro: M1
    ? 'Welcome. This walkthrough follows an M1 checker in M E P C O M, H R M I S. The M1 checker does what a unit checker does, but for every unit of the command. Everything is done live on the development copy, with sample data.'
    : 'Welcome. This walkthrough follows a unit checker in M E P C O M, H R M I S: the person who reviews the records of their own unit\'s members. Everything is done live on the development copy, with sample data.',
  'card:1': 'Checker accounts are not self-registered. A super admin creates them.',
  'card:2': 'Next, the checker\'s first sign-in.',
  'card:3': M1 ? 'Reviewing required documents, across all units.' : 'The main task: reviewing required documents.',
  'card:4': 'The two-oh-one file is reviewed the same way.',
  'card:5': 'Members file leave in the portal. The checker decides.',
  'card:6': 'Leave credits are kept as a ledger for each member.',
  'card:7': M1 ? 'Finally, readiness across the whole command.' : 'Finally, readiness, the duty roster and recall.',
  C01: M1
    ? 'The super admin opens Unit accounts, under M E P C O M registrations. Under Create account, they type the full name and email, and choose the unit.'
    : 'The super admin opens Unit accounts, under M E P C O M registrations. Under Create account, they type the checker\'s full name and email, and choose the unit, here M E P L E F.',
  C02: M1
    ? 'The account is created, and a temporary password is emailed to the checker. To review every unit, the super admin selects Grant M one access on the account.'
    : 'The account is created, and a temporary password is emailed to the checker. Nobody else ever sees it, not even the super admin.',
  C03: M1
    ? 'The account is now an M one checker. The same button takes M one access away again.'
    : 'The new account appears in the list, active, for M E P L E F.',
  C04: 'The checker opens the unit sign-in page and types their email and the temporary password from the email. Then Sign in.',
  C05: 'A six-digit sign-in code is emailed as a second step. Type it and select Verify.',
  C06: 'On the first sign-in, the checker must choose their own password: at least twelve characters, with letters and numbers. Select Save and continue.',
  C07: M1
    ? 'The review queue opens with every unit of the command. The headline says how many records are waiting. Use the filters, the unit list or search to narrow it down.'
    : 'The review queue opens. The headline says how many records of your unit are waiting. The filters show Waiting, Returned, Approved, or All.',
  C08: 'Select Review on a record. The window lists all ten documents and the residence location. Select one to view it on the right.',
  C09: 'If a document must be uploaded again, tick Return on it. Returning without a comment is refused: the member must know what to fix.',
  C10: 'Type what to fix, then select Return one item. The member is notified, and only that item opens again for a new file.',
  C11: 'The record shows Returned in the queue.',
  C12: 'When every document is correct, open the record and select Approve record. The documents lock for the member, who is notified.',
  C13: M1
    ? 'Two-oh-one file review works the same way, for every unit. Select Review on a record.'
    : 'Open two-oh-one file review in the sidebar. It works like document review, for your unit\'s members. Select Review on a record.',
  C14: 'Check each section, then approve the record, or return sections with a comment.',
  C15: M1
    ? 'Leave approval lists the requests waiting from every unit; the unit shows next to each serial number, and the count also shows in the sidebar. Each request shows the dates, the type and the reason. Print leave form gives the paper copy.'
    : 'Leave approval lists the requests waiting for you; the count also shows in the sidebar. Each request shows the dates, the type and the reason. Print leave form gives the paper copy.',
  C16: 'Add a note if you like, then select Approve. Declining needs a note, so the member knows why. Either way, the member is notified.',
  C17: 'The decision is recorded, and approved leave shows on the unit calendar.',
  C18: 'Leave credits lists each member\'s balances. Select Open on a member.',
  C19: 'The opening balance is set once, from the member\'s leave card. From then on, two and a half days are added on the first of every month. Below it, add R N R days earned, with what they were for. Adjustments also need a note.',
  C20: 'The member\'s balance and history update at once.',
  C21: M1
    ? 'Readiness shows strength, leave, training and deployments for every unit of the command. Every number opens the list of those people, and each unit row opens that unit.'
    : 'Readiness shows how many members are available today, and who is on leave, in training or deployed. Every number opens the list of those people.',
  C22: M1
    ? 'Choose a unit and select Show, to see just that unit\'s numbers.'
    : 'The duty roster plans the week. Choose the member, the date, the shift and the post, then Add duty. Members away on leave are refused.',
  C23: M1
    ? 'Leave summary gives the totals by type and month, and exports them to C S V. Reasons are never exported.'
    : 'Recall sends an urgent message to every member of the unit, and shows who has acknowledged it.',
  C24: 'When you are done, select Sign out at the top right.',
  outro: M1
    ? 'That is the M one checker\'s work in M E P C O M, H R M I S: the same reviews and decisions as a unit checker, across every unit of the command. Thank you for watching.'
    : 'That is the unit checker\'s work in M E P C O M, H R M I S: review documents and two-oh-one files, decide leave, keep credits, and know who is available. Thank you for watching.',
};

if (process.argv.includes('--lines')) { writeLines(OUT, N); process.exit(0); }

const { step, newPage, settle, typeIn, setVal, iso, finish, WARN } = createFilm({ OUT, PARTS, BASE });

(async () => {
  const browser = await chromium.launch({ channel: 'chromium', slowMo: Number(process.env.WALKTHROUGH_SLOWMO || 45) });
  let a, u;
  try {
    // ============ 1. the super admin creates the account
    a = await newPage(browser);
    await lib.adminLogin(a, BASE);
    await a.goto(BASE + '/admin/unit-users'); await settle(a, 700);
    await typeIn(a, '#full_name', C.name);
    await typeIn(a, '#email', C.email);
    await a.selectOption('#unit_name', C.unit).catch(async () => { await a.selectOption('#unit_name', { index: 1 }); WARN.push('unit option ' + C.unit); });
    await step(a, 1, 'C01', 'Create the checker account', 'Unit accounts > Create account: Full name, Email, Unit.',
      [{ sel: '#full_name', kind: 'field', label: 'Full name' }, { sel: '#email', kind: 'field', label: 'Email' }, { sel: '#unit_name', kind: 'field', label: 'Unit' }, { sel: 'form[action$="/unit-users/store"] button[type=submit]', kind: 'click', label: 'Create account' }]);
    await Promise.all([a.waitForNavigation(), a.click('form[action$="/unit-users/store"] button[type=submit]')]);
    await settle(a, 700);
    const id = sql(`select id from unit_users where email='${C.email}'`);
    if (!id) throw new Error('checker account not created');
    const temp = lib.emailedPassword(C.email); // read now: later log writes make another file the newest
    if (!temp) throw new Error('no temporary password in the dev mail log');
    const row = a.locator('tr', { hasText: C.email }).first();
    await step(a, 1, 'C02', 'Account created', 'A temporary password is emailed to the checker.',
      [{ sel: '.pcg-alert, [role=status]', kind: 'result', label: 'Created' }, M1 ? { sel: `form[action$="/unit-users/${id}/role"] button`, kind: 'click', label: 'Grant M1 access' } : { loc: row, kind: 'result', label: C.name }]);
    if (M1) {
      await Promise.all([a.waitForNavigation(), a.click(`form[action$="/unit-users/${id}/role"] button`)]);
      await settle(a, 600);
      if (sql(`select role from unit_users where id=${id}`) !== 'm1_checker') WARN.push('M1 access not granted');
    }
    await step(a, 1, 'C03', M1 ? 'M1 access granted' : 'In the list', M1 ? 'The same button removes M1 access.' : 'Active, for MEPLEF.',
      [{ loc: a.locator('tr', { hasText: C.email }).first(), kind: 'result', label: M1 ? 'M1 checker' : C.name }]);

    // ============ 2. first sign-in
    u = await newPage(browser);
    await u.goto(BASE + '/unit/login'); await settle(u, 500);
    await typeIn(u, '#email', C.email); await u.fill('#password', temp);
    await step(u, 2, 'C04', 'Sign in with the temporary password', 'Unit sign-in: your email and the temporary password from the email.',
      [{ sel: '#email', kind: 'field', label: 'Email' }, { sel: '#password', kind: 'field', label: 'Temporary password' }, { sel: 'button[type=submit]', kind: 'click', label: 'Sign in' }]);
    await Promise.all([u.waitForNavigation(), u.click('button[type=submit]')]);
    if (u.url().includes('/unit/two-factor')) {
      await u.waitForTimeout(500);
      const code = lib.emailedUnitCode(C.email);
      await typeIn(u, '#code', code || '');
      await step(u, 2, 'C05', 'The emailed sign-in code', 'Type the 6-digit code from the email, then Verify.',
        [{ sel: '#code', kind: 'field', label: 'Code' }, { sel: 'button[type=submit]:has-text("Verify")', kind: 'click', label: 'Verify' }]);
      await Promise.all([u.waitForNavigation(), u.click('button[type=submit]:has-text("Verify")')]);
    } else WARN.push('no sign-in code step (PCG_UNIT_2FA off?)');
    await settle(u, 500);
    if (u.url().includes('/password')) {
      await typeIn(u, '#password', OWN); await typeIn(u, '#password_confirmation', OWN);
      await step(u, 2, 'C06', 'Choose your own password', '12 or more characters, letters and numbers. Save and continue.',
        [{ sel: '#password', kind: 'field', label: 'New password' }, { sel: '#password_confirmation', kind: 'field', label: 'Again' }, { sel: 'button[type=submit]', kind: 'click', label: 'Save and continue' }]);
      await Promise.all([u.waitForNavigation(), u.click('button[type=submit]')]);
    } else WARN.push('not asked to choose a password: ' + u.url());
    await settle(u, 900);

    // ============ 3. document review
    const juan = sql("select serial_number from users where email='member@demo.test'");
    await step(u, 3, 'C07', 'The review queue', M1 ? 'Every unit. Filter, choose a unit or search.' : 'Waiting, Returned, Approved, All.',
      [{ sel: '.uc-head, .pcg-page__header h2, h2', kind: 'result', label: 'Waiting' }, { sel: '.uc-filter', kind: 'field', label: 'Filters' }], { noScroll: true });
    const juanRow = () => u.locator('.uc-table tr', { hasText: juan }).first();
    await juanRow().getByRole('button', { name: /Review/ }).click();
    await u.waitForSelector('#uc-dialog[open] #uc-items .uc-item'); await u.waitForTimeout(600);
    await u.locator('#uc-items .uc-item', { hasText: '2×2' }).first().click().catch(() => {});
    await u.waitForTimeout(800);
    await step(u, 3, 'C08', 'Check each document', 'Select a document on the left to view it on the right.',
      [{ sel: '#uc-items', kind: 'field', label: 'Documents' }, { sel: '#uc-v-frame', kind: 'result', label: 'Viewer' }], { noScroll: true });
    await u.locator('#uc-items .uc-item', { hasText: 'NBI' }).first().click().catch(() => {});
    await u.check('#uc-ret-nbi_clearance'); await u.waitForTimeout(200);
    await u.click('#uc-return-btn'); await u.waitForTimeout(400);
    await step(u, 3, 'C09', 'A return needs a comment', 'Tick Return on the item. Without a comment it is refused.',
      [{ sel: '#uc-com-nbi_clearance', kind: 'error', label: 'Comment required' }, { sel: '#uc-return-btn', kind: 'caution', label: 'Return 1 item' }], { noScroll: true });
    await typeIn(u, '#uc-com-nbi_clearance', 'The NBI clearance is blurred. Upload a clear scan.');
    await step(u, 3, 'C10', 'Return the item', 'Type what to fix, then "Return 1 item".',
      [{ sel: '#uc-com-nbi_clearance', kind: 'field', label: 'Comment' }, { sel: '#uc-return-btn', kind: 'click', label: 'Return 1 item' }], { noScroll: true });
    await Promise.all([u.waitForNavigation(), u.click('#uc-return-btn')]);
    await u.click('[data-uc-filter="all"]').catch(() => {}); await u.waitForTimeout(400);
    await step(u, 3, 'C11', 'Returned', 'The record shows Returned; the member is notified.',
      [{ loc: juanRow(), kind: 'result', label: 'Returned' }], { noScroll: true });
    const unitFilter = M1 ? "u.mother_unit<>'MEPLEF'" : "u.mother_unit='MEPLEF'";
    const other = sql(`select pd.serial_number from personnel_data pd join users u on u.serial_number=pd.serial_number where ${unitFilter} and lower(ifnull(pd.status,'pending'))='pending' and pd.serial_number<>'${juan}' order by pd.id limit 1`);
    if (other) {
      await u.click('[data-uc-filter="all"]').catch(() => {});
      await u.locator('.uc-table tr', { hasText: other }).first().getByRole('button', { name: /Review/ }).click();
      await u.waitForSelector('#uc-dialog[open] #uc-items .uc-item'); await u.waitForTimeout(600);
      await step(u, 3, 'C12', 'Approve a complete record', 'Every document correct: select "Approve record".',
        [{ sel: '#uc-approve-btn', kind: 'click', label: 'Approve record' }], { noScroll: true });
      await Promise.all([u.waitForNavigation(), u.click('#uc-approve-btn')]);
      if (sql(`select lower(status) from personnel_data where serial_number='${other}'`) !== 'approved') WARN.push('record not approved');
    } else WARN.push('no second pending record to approve');

    // ============ 4. 201 review
    await u.goto(BASE + '/unit/201-files'); await settle(u, 800);
    const r201 = u.locator('.uc-table tr', { hasText: juan }).first();
    await step(u, 4, 'C13', '201 file review', 'Same queue and window as document review.',
      [{ sel: '#sidebar a:has-text("201 file review"), .pcg-sidebar a:has-text("201 file review")', kind: 'field', label: '201 file review' }, { loc: r201.getByRole('button', { name: /Review/ }), kind: 'click', label: 'Review' }], { noScroll: true });
    await r201.getByRole('button', { name: /Review/ }).click(); await u.waitForSelector('#uc-dialog[open]'); await u.waitForTimeout(700);
    await step(u, 4, 'C14', 'Approve or return sections', 'Check each section, then approve, or return sections with a comment.',
      [{ sel: '#uc-items', kind: 'field', label: 'Sections' }, { sel: '#uc-approve-btn', kind: 'click', label: 'Approve record' }], { noScroll: true });
    await Promise.all([u.waitForNavigation(), u.click('#uc-approve-btn')]);

    // ============ 5. leave approval
    await u.goto(BASE + '/unit/leave'); await settle(u, 800);
    // M1: a request from another unit (shows the unit next to the serial)
    const reqItem = M1 && await u.locator('li.lc-mine__item:not(:has-text("MEPLEF"))').count()
      ? u.locator('li.lc-mine__item:not(:has-text("MEPLEF"))').first() : u.locator('li.lc-mine__item').first();
    const firstReq = reqItem.locator('form.lc-review');
    await step(u, 5, 'C15', 'Requests waiting for you', 'Dates, type and reason; "Print leave form" for the paper copy.',
      [{ sel: '#leave-pending-heading', kind: 'result', label: 'Waiting for approval' }, { loc: reqItem.locator('.lc-print'), kind: 'click', label: 'Print leave form' }]);
    const reqId = (await firstReq.getAttribute('action').catch(() => '') || '').split('/').slice(-2)[0];
    await firstReq.locator('input[name=note]').fill('').catch(() => {});
    await firstReq.locator('input[name=note]').pressSequentially('Approved. Enjoy your leave.', { delay: 25 }).catch(() => WARN.push('no pending leave'));
    await step(u, 5, 'C16', 'Approve or decline', 'Approve, with an optional note. Declining needs a note.',
      [{ loc: firstReq.locator('input[name=note]'), kind: 'field', label: 'Note' }, { loc: firstReq.locator('button[value=approve]'), kind: 'click', label: 'Approve' }, { loc: firstReq.locator('button[value=decline]'), kind: 'caution', label: 'Decline' }]);
    await Promise.all([u.waitForNavigation(), firstReq.locator('button[value=approve]').click()]).catch(() => WARN.push('leave approve click'));
    await settle(u, 700);
    await step(u, 5, 'C17', 'Decision recorded', 'Approved leave shows on the unit calendar; the member is notified.',
      [{ sel: '.pcg-alert, [role=status]', kind: 'result', label: 'Recorded' }], { noScroll: true });
    if (reqId && /^\d+$/.test(reqId) && sql(`select lower(status) from leave_requests where id=${reqId}`) !== 'approved') WARN.push('leave not approved');

    // ============ 6. leave credits
    await u.goto(BASE + '/unit/leave/credits'); await settle(u, 800);
    const open = u.locator('a.pcg-btn:has-text("Open")').first();
    await step(u, 6, 'C18', 'Members\' balances', 'Each member\'s leave balances. Select Open.',
      [{ sel: 'table', kind: 'result', label: 'Balances' }, { loc: open, kind: 'click', label: 'Open' }]);
    await Promise.all([u.waitForNavigation(), open.click()]); await settle(u, 700);
    await typeIn(u, '#g-days', '3');
    await typeIn(u, '#g-note', 'Oil spill response, Batangas, 1 to 10 December');
    const grantBtn = u.locator('form:has(input[name=action][value=grant]) button[type=submit]');
    await step(u, 6, 'C19', 'Add RNR days', 'Opening balance once (then 2.5 days each 1st); RNR days and adjustments, each with a note.',
      [{ sel: '#open-heading', kind: 'field', label: 'Opening balance' }, { sel: '#g-days', kind: 'field', label: 'Days earned' }, { sel: '#g-note', kind: 'field', label: 'For' }, { loc: grantBtn, kind: 'click', label: 'Add RNR days' }]);
    await Promise.all([u.waitForNavigation(), grantBtn.click()]);
    await settle(u, 700);
    await step(u, 6, 'C20', 'Balance updated', 'The balance and the history update at once.',
      [{ sel: '.pcg-alert, [role=status]', kind: 'result', label: 'Saved' }, { sel: '#hist-heading', kind: 'result', label: 'History' }]);

    // ============ 7. readiness, roster, recall (M1: readiness, unit filter, summary)
    await u.goto(BASE + '/unit/leave/readiness'); await settle(u, 900);
    await step(u, 7, 'C21', 'Readiness', 'Available, on leave, in training, deployed. Every number opens the list.',
      [{ sel: '.pcg-page__header h2, h2', kind: 'result', label: 'Available today' }, { sel: 'main a[href*="show=leave"], main a[href*="show="]', kind: 'click', label: 'Open the list' }], { noScroll: true });
    if (M1) {
      const unit = await u.evaluate(() => { const el = document.querySelector('#rd-unit'); const o = el && ([...el.options].find(o => o.value === 'MEPLEF') || [...el.options].find(o => o.value)); return o ? o.value : null; });
      if (unit) await u.selectOption('#rd-unit', unit); else WARN.push('no unit to choose');
      await step(u, 7, 'C22', 'One unit', 'Choose a unit, then Show.',
        [{ sel: '#rd-unit', kind: 'field', label: 'Unit' }, { sel: 'form:has(#rd-unit) button[type=submit]', kind: 'click', label: 'Show' }], { noScroll: true });
      await Promise.all([u.waitForNavigation(), u.click('form:has(#rd-unit) button[type=submit]')]); await settle(u, 800);
      await u.goto(BASE + '/unit/leave/summary'); await settle(u, 800);
      await step(u, 7, 'C23', 'Leave summary', 'Totals by type and month; export to CSV (reasons never exported).',
        [{ sel: 'table', kind: 'result', label: 'By type and month' }, { sel: 'button:has-text("Download CSV")', kind: 'click', label: 'Download CSV' }], { noScroll: true });
    } else {
      await u.goto(BASE + '/unit/roster'); await settle(u, 800);
      const member = await u.evaluate(() => { const el = document.querySelector('#ro-member'); const o = el && [...el.options].find(o => o.value); if (o) { el.value = o.value; el.dispatchEvent(new Event('change', { bubbles: true })); } return o ? o.value : null; });
      if (!member) WARN.push('roster: no member to choose');
      const nextWeekday = (() => { const d = new Date(); do { d.setDate(d.getDate() + 1); } while ([0, 6].includes(d.getDay())); return iso(d); })();
      await setVal(u, '#ro-date', nextWeekday);
      await u.evaluate(() => { const el = document.querySelector('#ro-shift'); if (el && el.tagName === 'SELECT') { const o = [...el.options].find(o => o.value); if (o) { el.value = o.value; el.dispatchEvent(new Event('change', { bubbles: true })); } } });
      if ((await u.locator('#ro-post').evaluate(e => e.tagName).catch(() => '')) === 'INPUT') await typeIn(u, '#ro-post', 'Officer of the deck');
      await step(u, 7, 'C22', 'Duty roster', 'Member, date, shift and post, then Add duty. Members on leave are refused.',
        [{ sel: '#ro-member', kind: 'field', label: 'Member' }, { sel: '#ro-date', kind: 'field', label: 'Date' }, { sel: '#ro-shift', kind: 'field', label: 'Shift' }, { sel: '#ro-post', kind: 'field', label: 'Post' }, { sel: 'form:has(#ro-member) button[type=submit]', kind: 'click', label: 'Add duty' }]);
      await Promise.all([u.waitForNavigation(), u.click('form:has(#ro-member) button[type=submit]')]).catch(() => WARN.push('roster submit'));
      await u.goto(BASE + '/unit/recall'); await settle(u, 800);
      await step(u, 7, 'C23', 'Recall', 'An urgent message to every member of the unit; see who acknowledged.',
        [{ sel: '#rc-new', kind: 'result', label: 'Send a recall' }, { sel: '#rc-list', kind: 'result', label: 'Recent recalls' }]);
    }
    await step(u, 7, 'C24', 'Sign out', 'Sign out at the top right when you are done.',
      [{ sel: 'form[action$="/unit/logout"] button', kind: 'click', label: 'Sign out' }], { noScroll: true });

    const errs = [a, u].flatMap(x => x.jsErrors);
    if (errs.length) WARN.push('JS errors: ' + [...new Set(errs)].slice(0, 4).join(' | '));
  } catch (err) {
    WARN.push('CRASH: ' + err.message.split('\n')[0]);
    console.error(err);
  }
  await finish({
    title: M1 ? 'Walkthrough: M1 checker' : 'Walkthrough: unit checker',
    subtitle: M1 ? 'From the new account to reviews and decisions across every unit' : 'From the new account to reviews, leave and readiness for your unit',
    note: 'MEPCOM HRMIS · development copy with sample data',
    outroTitle: 'End of the walkthrough', outroSub: 'Every step was performed live in the HRMIS; nothing was staged',
    file: M1 ? 'MEPCOM_HRMIS_Walkthrough_M1_Checker.mp4' : 'MEPCOM_HRMIS_Walkthrough_Unit_Checker.mp4',
    chapters: M1 ? 'MEPCOM_HRMIS_Walkthrough_M1_Checker_chapters.txt' : 'MEPCOM_HRMIS_Walkthrough_Unit_Checker_chapters.txt',
  });
  await browser.close();
})();
