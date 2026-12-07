# MEPCOM HRMIS test report

| Item | Value |
|---|---|
| System | MEPCOM HRMIS (PCG_CORE), Laravel 12 |
| Build tested | branch `main` plus the remaining-partials change (service record, reconciliation, archiving, design and integration documents), 2026-12-07 |
| Prepared | 2026-12-07, by the development team, for PCG acceptance |
| Requirements | `docs/SRS.md` (requirement ids FR-… / NFR-…; traceability in its section 7) |
| Results key | **Passed** (run and met), **Failed** (run and not met), **Not tested** (not run yet), **Blocked** (cannot be run until something outside the system is supplied) |

This report covers the tests the developers ran. The user acceptance test (UAT) in section 6 is run by PCG
users on the staging copy and signed by PCG; its result columns are blank until then.

## 1. Summary

| Test level | Result | Evidence |
|---|---|---|
| Automated feature and unit tests (74 files) | **Passed**: 677 tests, 4,158 assertions, 0 failures, 0 skipped, 29 s | `php artisan test` on PHP 8.3, in-memory SQLite (section 2) |
| Route access control (every non-public route) | **Passed**: 272 cases | `AccessControlTest` (section 3) |
| Security checks | **Passed** | section 3 |
| Dependency vulnerabilities | **Passed** after update: `composer audit` found 24 advisories in laravel/framework (2 high) and three Symfony packages; patched within the same major versions (laravel/framework 12.70.2 → 12.75.0, Symfony 7.4 patches); audit now reports none and the full suite passes | `composer audit`, `composer.lock` |
| Browser end-to-end checks on `pcg_core_dev` | **Passed** for the flows in section 4 | Playwright scripts in `tests/e2e` |
| Performance | **Passed** against the proposed targets; availability and recovery time **Not tested** until live | `docs/PERFORMANCE.md` (section 5) |
| Phone and tablet layout | **Passed** for the pages checked (no sideways scrolling at 390 px) | `tests/e2e/responsive.js`, section 4 |
| User acceptance test | **Not tested** | section 6, to be run by PCG |
| Live server (Hermes) | **Not tested** for this build; previous builds verified with `deploy/verify.sh` | deploy with `-Migrate`, then `verify.sh` |

## 2. Automated tests by area

All run with `php artisan test` (`phpunit.xml`: in-memory SQLite, never the real database; mail, two-factor
for unit checkers and outside services replaced by test doubles). Each file creates only the tables it needs.

| Area | Test files (tests) | Total | Result |
|---|---|---|---|
| Access control and security | AccessControlTest (272), SecurityHardeningTest (5), ContentSecurityPolicyTest (7), FileAccessTest (9), FileEncryptionTest (7), UploadKeepsFilesTest (3), AppKeyRotateTest (2), SampleDataGuardTest (2), SeederGuardTest (2) | 309 | Passed |
| Sign-in, accounts and passwords | AuthenticationTest (14), EmailTwoFactorTest (5), UnitTwoFactorTest (5), MemberSecurityTest (4), MemberSessionTest (1), TemporaryPasswordTest (10), AdminAccountsTest (12), UnitAccountCreateTest (2), SerialNumberTest (5), Unit/TotpTest (3) | 61 | Passed |
| Registration, documents and 201 files | DocumentUploadModuleTest (12), Review201Test (3), UnitAccessTest (13), ResetDocumentsTest (3), RegistrationLogTest (1), MoveUploadsTest (3), ReverseEngineeringReviewTest (6), ReviewNovember8Test (2) | 43 | Passed |
| Statement of Information | SoiLockTest (8), ProfileSaveTest (6), AdjutantTest (4) | 18 | Passed |
| Personnel master, organization, positions | PersonnelTest (7), HrmisWorkflowTest (12), HrmisDashboardTest (4), OrganizationTest (7), ImportOrgUnitsTest (4), PositionsTest (9), SeparationsTest (7), UnitMismatchTest (3), PromotionEligibilityTest (2) | 55 | Passed |
| Service record, data reconciliation, retention archiving | ServiceRecordAndDataTest (4) | 4 | Passed |
| Leave, credits, readiness, deployments, recall | LeaveTest (12), LeaveCreditsTest (11), LeaveExtrasTest (15), AdminLeaveTest (9), RecallTest (2) | 49 | Passed |
| Re-enlistment, certificates and expiry | ReenlistmentTest (8), ServiceCertificateTest (2), CertificateExpiryTest (2), ClearanceExpiryTest (2), OsaertVerificationTest (4) | 18 | Passed |
| Functional units (HRPC, CMC, PMC, GAD, RBAS) | FunctionalUnitsTest (19) | 19 | Passed |
| Reports, trends, analytics and HR assistant | GapReportsTest (3), TrendsTest (1), InsightsTest (4), AiAssistantTest (17) | 25 | Passed |
| NUP attendance and document signing | AttendanceTest (6), DocumentSigningTest (10) | 16 | Passed |
| API for other PCG systems | ApiV1Test (7) | 7 | Passed |
| Support, manuals and training records | SupportAndTrainingTest (9) | 9 | Passed |
| Notifications, Android app, privacy, public pages | MemberNotificationsTest (3), MobileAppTest (5), PrivacyTest (4), ContactTest (4), PublicLandingTest (2) | 18 | Passed |
| Operations and tooling | AuditTrailTest (3), MonitorTest (7), MailTestCommandTest (2), PurgeAccountsTest (3), SchemaReportTest (1), DataDictionaryTest (2), DeployKitTest (3), PerformanceToolsTest (3), Feature/ExampleTest (1), Unit/ExampleTest (1) | 26 | Passed |
| **Total** | **74 files** | **677** | **Passed** |

## 3. Security tests

| Check | How it is tested | Result |
|---|---|---|
| Every non-public route refuses guests and the wrong audience, and every route points at an existing controller method | `AccessControlTest` (272 cases: member, unit checker, M1, each admin capability) | Passed |
| Admin capabilities and organization scope (OrgScope): a scoped admin never sees or changes another unit's people, sessions or documents | PersonnelTest, HrmisWorkflowTest, PositionsTest, SeparationsTest, AttendanceTest, DocumentSigningTest, InsightsTest, SupportAndTrainingTest | Passed |
| Members reach only their own records; serial number always taken from the signed-in account | UnitAccessTest, FileAccessTest, AiAssistantTest (other people's records refused), SupportAndTrainingTest (other members' tickets: 404) | Passed |
| Separation of duties (preparer never approves; drafter never approves an article; uploader never verifies) | HrmisWorkflowTest, FunctionalUnitsTest, AiAssistantTest | Passed |
| Content Security Policy: every script has the nonce, no inline event handlers, no outside origins | ContentSecurityPolicyTest | Passed |
| Uploads encrypted at rest (AES-256-GCM), served only after an access check, never written with unsafe calls | FileEncryptionTest, FileAccessTest, UploadKeepsFilesTest | Passed |
| Two-factor sign-in for admins and checkers, rate-limited sign-in, temporary passwords never shown, must be changed | AuthenticationTest, EmailTwoFactorTest, UnitTwoFactorTest, TemporaryPasswordTest | Passed |
| API tokens stored as SHA-256, scopes, unit subtree, IP allowlist, no personal contact data returned; refused calls (also with a missing or unknown token) audited without the token | ApiV1Test | Passed |
| Signed documents: only an appended valid PNPKI signature by the registered certificate is accepted; private keys refused | DocumentSigningTest | Passed |
| Audit trail written for sensitive actions, with the actor | AuditTrailTest and the module tests | Passed |
| Sample-data commands refuse to run on a live database | SampleDataGuardTest, SeederGuardTest | Passed |
| Archives encrypted, manifest without personal data, removal needs approval and a verified archive, damaged archive detected | ServiceRecordAndDataTest | Passed |
| Known vulnerabilities in dependencies | `composer audit` | Passed (after the update in section 1) |
| Penetration test by an independent party | not part of this report | **Not tested** (recommended before go-live) |

## 4. Browser end-to-end checks

Run with Playwright (headless Chromium) against `php artisan serve` on the sample database `pcg_core_dev`
(`php artisan db:seed`), never on live data. Scripts in `tests/e2e` (see its README).

| Flow | Script | Last run | Result |
|---|---|---|---|
| Member registration and sign-in | `flow-register.js`, `flows-users.js` | earlier builds | Passed |
| Unit and M1 checker review (documents, 201 files, leave) | `flows-users.js`, `flow-hrmis.js` | earlier builds | Passed |
| Admin console pages and actions | `flows-admin.js`, `flow-new-modules.js`, `flow-soi-admin.js` | earlier builds | Passed |
| Functional units HRPC, CMC, PMC, GAD, RBAS | `flow-units.js`, `flow-units-more.js` | 2026-12-01/02 | Passed |
| Every page answers without script errors | `crawl.js` | earlier builds | Passed |
| Phone and tablet widths | `responsive.js` | earlier builds | Passed |
| AI analytics and HR assistant | session script (insights, articles, try, questions for HR, oversight, member assistant at phone width) | 2026-12-07 | Passed |
| Support tickets: member files at phone width (no sideways scroll), support replies and resolves, member sees status and bell notification, SLA report | session script | 2026-12-07 | Passed |
| User manuals: member manual at phone width, admin list (7 manuals), super admin manual | session script | 2026-12-07 | Passed |
| Training records: plan a session, add a guest, attendance sheet print | session script | 2026-12-07 | Passed |

No script errors or console errors were recorded in the 2026-12-07 runs. A layout defect found during that run
(the detail lists on the ticket and session pages were unstyled) was fixed and checked again.

## 5. Performance

From `docs/PERFORMANCE.md` (measured 2026-12-07 on the development machine; the targets are **proposals for PCG approval**):

| Area | Proposed target | Measured | Result |
|---|---|---|---|
| Everyday pages | 1 s for one user; 2 s at p95 with 25 at once | 14–56 ms; p95 0.3–1.5 s | Passed |
| Heavy overview pages | 3 s for one user at MEPCOM size | 0.2–0.5 s | Passed |
| Database transactions | 50 ms at p95 | 1.0–1.3 ms | Passed |
| Reports | 5 s at MEPCOM size, 15 s at 30,000 personnel | 0.3 s; 4.2 s | Passed |
| Concurrent users | 25 at once, no errors | 0 errors | Passed |
| Scalability | 30,000 personnel, 200,000 audit entries | every page answers; remediation list for a whole-PCG roll-out | Passed |
| Availability | 99.5 % a month | counted from the monitor once live | Not tested |
| Recovery time | 4 hours | measured by the first monthly restore drill | Not tested |

## 6. User acceptance test (UAT) checklist

Run on the **staging copy** (sample data) by the named PCG users after the training session for their role
(`docs/SUPPORT_AND_TRAINING.md`). File every defect as a support ticket and write its reference in Remarks.

| # | Role | Step | Expected result | Result | Tester / date | Remarks |
|---|---|---|---|---|---|---|
| M1 | Member | Register with the privacy consent; sign in | Account pending until approved; then the dashboard opens | | | |
| M2 | Member | Fill in and submit the SOI | All six steps read-only after Yes; Adjutant/HR can reopen | | | |
| M3 | Member | Upload the required documents and pin the residence | Locked while waiting for the checker; returned items open again | | | |
| M4 | Member | Upload the 201 file sections | Same locks as M3 | | | |
| M5 | Member | File leave on the calendar; see credits | Request waits for the checker; credits shown per type | | | |
| M6 | Member | Ask the HR assistant about own leave and about another person | Own answer with source; other person refused | | | |
| M7 | Member | File a support ticket; read the manual | Reference HD-…; reply and status shown; bell notification | | | |
| U1 | Unit checker | Sign in with the emailed code | Review queue of own unit only | | | |
| U2 | Unit checker | Review documents: accept some, return one with a comment | Member sees Accepted and the returned item open | | | |
| U3 | Unit checker | Review a 201 file | Same as U2 for 201 sections | | | |
| U4 | Unit checker | Approve and decline leave; set opening credits | Decline needs a note; credits posted | | | |
| U5 | M1 checker | Open another unit's queue | All units visible | | | |
| H1 | HR admin | Approve a registration prepared by someone else | Approved; own preparations cannot be approved by self | | | |
| H2 | HR admin | Transfer and promote a person | History kept; rank shown on the member's account and SOI | | | |
| H3 | HR admin | Record a separation; reverse it with a reason | Assignment ended; reversal kept, nothing deleted | | | |
| H4 | HR admin | Run three reports and a CSV export | Only people in scope; export audited | | | |
| H5 | HR admin | Plan a training session, add participants, print, mark attendance | Sheet prints; attendance saved | | | |
| A1 | Adjutant | Record a CG award and schooling; reopen an SOI | Member sees them read-only; reopen audited with reason | | | |
| F1 | Functional unit staff | Work a case through its stages | Separation of duties enforced; evidence per step | | | |
| R1 | Re-enlistment admin | List by ETE, open a case, export | ETE window in Manila dates; views and export audited | | | |
| R2 | Auditor | Open the audit log and training records | Read-only; no change buttons | | | |
| S1 | Super admin | Create an admin account and a checker account | Temporary password emailed, must be changed | | | |
| S2 | Super admin | Triage a support ticket to resolved; run the SLA report | Due times, met or missed counted | | | |
| S3 | Super admin | Create an API client; call `/api/v1/personnel` | Token shown once; scope enforced; call audited | | | |
| S4 | Super admin | Run `pcg:check` and `pcg:monitor` on staging | All checks pass | | | |

Acceptance: signed by the PCG representative when every step is Passed or its defect is resolved.

| Name | Position | Signature | Date |
|---|---|---|---|
| | | | |

## 7. Blocked or open items

| Item | Status | Needs |
|---|---|---|
| Policy values (leave limits, attendance hours, promotion time-in-grade, retirement age, SLA hours) | **Blocked** as final values; the system runs on defaults marked as proposals | the PCG directives and the SLA contract |
| HR assistant policy articles | **Blocked** | HR-approved policies and FAQs |
| PNPKI trust (signatures confirmed against DICT's root) | **Blocked** on live | DICT's certificate bundle on the server |
| Independent penetration test | **Not tested** | an independent tester |
| Availability and recovery-time targets | **Not tested** | one month live; first restore drill |
| UAT | **Not tested** | PCG users on staging (section 6) |

## 8. How to repeat

```bash
php artisan test
```

```bash
composer audit
```

```bash
node tests/e2e/responsive.js
```

Browser flows need a re-seeded `pcg_core_dev` (`php artisan db:seed`) and `php artisan serve`; see `tests/e2e/README.md`.
Performance: `docs/PERFORMANCE.md` ("How it was measured").
