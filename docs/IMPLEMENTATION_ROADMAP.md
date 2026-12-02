# Implementation Roadmap — PCG_CORE

Legend: ✅ done & verified · 🟡 done, needs verification on your PC / real data ·
⬜ not started · ⛔ blocked (reason) · 🔒 needs your approval · 👤 only you can do it

Last updated: 2026-10-30 · branch `claude/cool-wozniak-rni95k`

## Your action list (in order)

1. 👤 **Change the leaked admin password everywhere it is used**, make the GitHub repo private (SECURITY_AUDIT §0, A1–A2).
2. 👤 On your PC: `scripts\windows\setup.ps1`, set `.env` (DB, `ADMIN_EMAIL`, `ADMIN_PASSWORD_HASH`), then `php artisan pcg:check` until all `[ OK ]`. **PHP 8.2+ is required** (Laravel 12).
2b. 👤 Upgrade PHP to 8.5.12 — `docs/PHP_UPGRADE_WINDOWS.md` (verified compatible).
2c. 👤 Back up, `php artisan migrate`, `php artisan pcg:create-admin`, sign in and set up two-factor (SECURITY_AUDIT A8).
3. 👤 Run `database/audit/inspect_schema.sql` in phpMyAdmin and send me the output — the only way to confirm the inferred schema matches `pcg_core`.
4. 👤 Admin → **Unit accounts**: set passwords where flagged, **Grant M1 access** to M1 checkers (A6, A6b).
5. 👤 Move uploaded files out of `public/` and set `PCG_UPLOAD_ROOT` (A7) — production data, so your call.
6. 👤 `tailscale serve --bg http://127.0.0.1:8000`, then fill in DEPLOYMENT_GUIDE §6.
7. 👤 Copy the missing images/videos from production (FEATURE_INVENTORY → Missing files).

## Phase 1 — Discovery ✅
- ✅ Architecture, database (inferred), security, feature docs
- ✅ Schema reconstructed from code: `database/dev/schema_inferred.sql` (40 tables)
- ⛔ Real schema: needs `inspect_schema.sql` output from you
- ⛔ Visual reference https://cgmeptdi.com/ blocked by this session's network policy

## Phase 2 — Planning ✅

## Phase 3 — Backup
- ✅ Git history on a branch; baseline `83459a9`
- 👤 `mysqldump` before any schema change (DEPLOYMENT_GUIDE §7)

## Phase 4 — Security ✅ (code side complete)
- ✅ Hardcoded credentials removed; access control on every route; unit password check; rejected-user bypass; upload validation; serial IDOR; PII out of logs; transactions; security headers; throttling
- ✅ Personnel files served only via access-checked `/files/{path}`; direct access blocked in `.htaccess`
- ✅ Own-unit vs M1 checkers separated (role, middleware, review and file scoping)
- ✅ Stored XSS fixed (rejection comments; registrant data in admin dialog); password hashes removed from admin page
- ✅ **Laravel 9.52 → 12**; `composer audit` 50 advisories → 0; Ignition removed
- 🔒 Purge leaked secret from git history (rewrite)
- ✅ Admin accounts in the database with roles + mandatory TOTP 2FA + audit log (approved 2026-10-30)
- ✅ Content-Security-Policy with nonces; 41 inline handlers converted; 0 violations
- ✅ Separate rate limiters per login form (shared counter locked admins out)
- 🔒 Random verification tokens for OSAERT certificates (schema change + reprint)

- ✅ AES-256-GCM encryption of every uploaded file (envelope keys, streaming, audit of views and downloads, key rotation, backup and restore checks) — `docs/FILE_ENCRYPTION.md`
- 👤 Hermes: back up the key ring off the server after the first release; label `shared/keys` for SELinux; `php artisan pcg:files encrypt --apply` after a backup (FILE_ENCRYPTION procedure 1)

- ✅ Full re-check 2026-11-06 (SECURITY_AUDIT §0h): Symfony 7.4.23; /files re-checks admin sessions; photos need `documents.view`; checker accounts are created and reset only by admins with `documents.restricted`; member status re-checked per request; maker-checker counts editors; key ring never auto-created; random upload names
- 👤 Hermes: re-run `deploy/server-setup.sh` as root once (key ring group without nginx)
- ✅ Reverse-engineering review 2026-11-07 (SECURITY_AUDIT §0i): unit decisions change one row; CSP `strict-dynamic`; dispatcher locked down; member write/upload limits; bounded SOI lists; training rank check; approval lock; selfie re-encode; Apache/nginx deny rules; unused npm build tools removed; `deploy/audit-server.sh`; PHP `open_basedir`
- ✅ Registration fixed on Hermes (2026-11-08): users.mother_unit/sub_unit/unit_assignment widened to VARCHAR(255) (migration 2026_11_08_000001, reversible, owner request); the page shows every refusal by step; password eye toggle and strength meter; database errors logged without SQL values
- ✅ Checker accounts on Hermes (2026-11-08): create/M1/password/status fit the real unit_users columns; migration 2026_11_08_000002 adds m1_checker to the role ENUM (reversible, owner approval pending); `pcg:schema-report` (read-only) to align the dev schema with Hermes
- ✅ Admin redesign (2026-11-08): dark/light console theme for every admin page (`pcg-console.css`); HRMIS overview rebuilt as an interactive dashboard (clickable KPI cards and bars as combinable filters, search, sort, person details, 30-day movement chart, scoped and audited CSV export); Edit Profile fix
- ✅ Adjutant module (2026-11-08): role `adjutant` with OTP sign-in at /adjutant/login; records Coast Guard awards and decorations and Coast Guard schooling in members' SOI, scoped to its command/unit, audited; members see them read-only; SOI Education & Trainings save fixed (every training was refused)
- 👤 Hermes: create Adjutant accounts (Admin accounts → role Adjutant, access scope = command/unit) after `deploy.ps1 -Migrate`
- ✅ Member "Required documents" page redesigned (2026-11-08): grouped checklist with status (uploaded / expires soon / expired / not uploaded), progress, chosen-file names, drag and drop, AES-256 note, map script moved out of the page; residential sketch now accepts PDF/JPG/PNG like the server
- 👤 Hermes: `update-web-config.sh`, then `sudo bash ~/mepcom-hrmis-deploy/audit-server.sh` and send the output; owner decisions in §0i (email squatting, unique serial index, disciplinary soft delete, watchlist)

## Phase 5 — UI/UX
- ✅ Design system `public/css/pcg-ui.css` + `public/js/pcg-ui.js` (no build, no CDN)
- ✅ All sign-in pages; public certificate verification pages
- ✅ Admin app shell (one sidebar, top bar, messages) on all admin pages; six copied sidebars removed
- ✅ New Unit accounts page
- ✅ Unit pages: real navigation, messages, logo
- ✅ All CDN assets self-hosted (Tailwind compiled, jQuery, DataTables, SweetAlert2, Chart.js, Font Awesome, Leaflet, Alpine, Inter font)
- ⬜ Restyle page content of legacy admin/unit/applicant pages with pcg-ui components (works today with compiled Tailwind)
- ✅ Personnel app shell + redesigned personnel dashboard; admin dashboard summary
- ⬜ Move remaining personnel pages (SOI form, uploads, training) into the personnel shell
- ✅ Landing page redesigned in the cgmeptdi.com style (maroon/gold/cream/navy, serif headings) from the owner's screenshot; self-hosted font and images; fixed boat backdrop with panels scrolling over it, scroll dimming, solid-on-scroll header, reveal animations (`public/js/landing.js`, honours reduced motion)

## Phase 6 — Functional fixes ✅
- ✅ Unit review route; admin Reject button; add/remove student; student list; OSAERT verify page, certificate page, year filters and numbers; `/upload-201` 500; training-courses JS error; SOI undefined components; logout bugs; disciplinary delete; dead routes and links
- ✅ Contact form built (stored + admin inbox)
- ✅ Face verification removed (unfinished, unlinked)
- ✅ Uploading one 201 file no longer unlinks the member's other 201 files; uploading required documents no longer wipes expiry dates or the map location the form did not send (2026-11-05)
- ⬜ Track create/edit UI (routes exist for operational tracks only)
- ⬜ Delete dead controllers and backup views (after your confirmation)

## Phase 7 — Database validation
- ✅ Dev database: `schema_inferred.sql` + `php artisan pcg:dev-seed` (refuses anything but `*_dev`)
- ⛔ Real schema comparison (needs your `inspect_schema.sql` output)
- ✅ Lookup indexes migration (approved; tested add / re-run / rollback)
- ✅ Missing training/LMS tables migration (`000005`): the owner's local `pcg_core` had none of the 7 training tables; creates only missing ones, empty (tested add / re-run / rollback keeps data, MariaDB)
- 🔒 Normalise status casing; OSAERT dates → DATE

## Phase 8 — Testing ✅
- ✅ 70 PHPUnit tests (access control, logins, uploads, files, unit/M1, OSAERT, transactions, route integrity)
- ✅ Browser end-to-end (`tests/e2e`): 47 pages × roles with no PHP/JS errors; 34 form-flow checks
- 🟡 Same suites against a copy of the real data

## Phase 9 — Localhost (Windows) 🟡
- ✅ Scripts, `pcg:check`, docs; app verified on PHP 8.3 + MariaDB 10.11 (Linux)
- 👤 Run on your Windows PC (action list 2)

## Phase 10 — Tailscale 🟡
- ✅ Guide, helper script, trusted-proxy support (simulated)
- 👤 Run and validate (action list 6)

- ✅ Funnel (public) helper `scripts/windows/tailscale-funnel.ps1` + `server.php` upload block under `artisan serve` (owner chose public access 2026-10-30)
- 👤 Run `tailscale-funnel.ps1 on` on the PC (script not executed here: no Windows/PowerShell)

## Enterprise HRMIS (Functional Commands) — see `docs/HRMIS_ENTERPRISE_PLAN.md`
- ✅ Checkpoint 1: organisational hierarchy (`org_units`, Admin → Organization; tree, add/edit/move, activate/deactivate, cycle and duplicate-code checks, audited; 7 tests; browser-checked desktop + mobile)
- ✅ Checkpoints 2–4: personnel master, ranks, effective-dated assignments/transfers, `pcg:personnel-sync`, command-scoped HR admins with isolation tests
- ✅ D7 tool: `pcg:move-uploads` (copy + verify, never deletes)
- ✅ HRMIS overview (`/admin/hrmis`): personnel, officer/non-officer, 30-day movements, records needing attention, by unit and by rank, recent movements — all from the personnel master, limited to the admin's scope; landing page for command-scoped admins
- ✅ Roles (reviewer, approver, auditor) with a capability matrix; registration workflow; 201 file repository; promotions; training records; controlled editing; 11 scoped reports with CSV/print
- ⛔ Real-data run and PCG policy confirmations: see HRMIS_ENTERPRISE_PLAN §9
- 👤 On the PC: `git pull`, back up, `php artisan migrate`, `php artisan pcg:personnel-sync` (dry run) and send the output

## PCG HRMIS Android app (owner request 2026-11-20) 🟡
- ✅ `mobile/android`: Android app (minSdk 24, targetSdk 35) that opens the member portal full-screen; HTTPS to the configured host only, camera/location/file picking/downloads/print passed through for that host; build steps in `mobile/android/README.md`
- ✅ Portal: `/mobile-app` page and `/mobile-app/download` (only when `users.soi_submitted_at` is set; APK outside `public/`, `config('pcg.android_app')`; downloads audited `mobile_app.downloaded`); sidebar link for every member, dashboard tile after submission; `MobileAppTest`
- 👤 Test the APK on real phones (registration selfie, document upload, residence pin, Print my SOI)
- 👤 Deploy, then copy the signed APK to `/srv/mepcom-hrmis/shared/storage/app/private/mobile/pcg-hrmis.apk` and set `PCG_ANDROID_APK_VERSION` in the server `.env`
- 👤 Back up the release signing key (`pcg-hrmis-release.jks` + its passwords): updates must be signed with the same key

## Leave module (owner request 2026-11-20) 🟡
- ✅ Members file leave at `/leave` (`LeaveController`): pick the first and last day on a month calendar, choose the type (`App\Support\LeaveTypes`: RNR, ordinary, sick, convalescent, emergency, maternity, paternity, solo parent, VAWC, special leave for women, study, terminal, pass, without pay; per-type day limits; up to 30 days back), cancel while pending or before approved leave starts; overlaps refused
- ✅ Unit checkers approve or decline at `/unit/leave` (`UnitLeaveController`; own unit by `users.mother_unit`, M1 all units with a unit filter; a decline needs a note the member sees; audited `leave.filed/approved/declined/cancelled`)
- ✅ Approved leave shows on the calendar of everyone in the unit; each person has a fixed colour and initials, a day shows 3 and "+N" and opens to list everyone; sensitive types (sick, convalescent, maternity, VAWC, special leave for women) show only as "On leave" to others
- ✅ Migration `2026_11_20_000001` (new table `leave_requests`; down refuses while it holds leave); `LeaveSeeder`; `LeaveTest`
- ✅ Leave credits and balances (`App\Support\LeaveCredits`, migration `2026_11_20_000002` `leave_credit_entries`): pools ordinary (opening balance set by the unit, then 2.5 days on the 1st of each month, carried over; used by ordinary and terminal leave), RNR (days added by the unit after duty), solo parent 7 and VAWC 10 a calendar year; filing and approval need enough credits (pending requests hold their days), approval takes the days, cancelling approved leave gives them back; members see balances and history on `/leave`, checkers manage them at `/unit/leave/credits` (opening, RNR, adjustments with a reason; audited `leave_credit.*`); `LeaveCreditsTest`
- ✅ Admin console (`AdminLeaveController`, capabilities `leave.view` super_admin/hr_admin/auditor, `leave.approve` and `leave.credits` super_admin/hr_admin, scoped by OrgScope): `/admin/leave` (counts, calendar with unit filter, requests by status with search, approve/decline) and `/admin/leave/credits` (balances, member credits pages with the same forms); unit checkers and admins share `App\Support\LeaveActions`; people on one calendar get distinct colours; `AdminLeaveTest`
- ✅ Android app 1.0.2 (versionCode 3, published on the server, 1.0.1 kept as `pcg-hrmis-1.0.1.apk.bak`): long-press shortcut "Leave" opens the leave calendar; member dashboard (the app's home) has a Leave row (waiting requests, next leave, ordinary and RNR days available)
- ✅ HR admin: leave at a glance on both landing pages (Self-registrations and HRMIS overview: waiting, away today, starting this week, within the admin's scope; `App\Support\AdminLeaveSummary`) and a calendar icon with the waiting count in the navbar for roles that may approve
- ✅ Unit checker dashboards (own unit and M1): leave at a glance (requests waiting, who is on leave today with until-dates, starting in 7 days, members without an opening balance) with Review leave / Leave credits, and a waiting count on the sidebar's Leave approval link
- ✅ Adjutant: leave.view, leave.approve and leave.credits for the members of their command/unit (OrgScope); leave card on the Adjutant page, Leave section in the sidebar, waiting count in the navbar
- ✅ Follow-ups (2026-11-20): leave rules in `config('pcg.leave')` with working-day counting and holidays; CSV import of opening balances with preview and template; decision emails to members and a daily reminder command for checkers; printable leave form; manpower readiness for unit checkers and admins; 3D model served gzip-compressed by the app; `LeaveExtrasTest`
- ✅ Scheduler installed on Hermes 2026-11-20: deploy account's crontab runs `cd /srv/mepcom-hrmis/current && /usr/bin/php artisan schedule:run` every minute (leave reminders daily 08:00 Manila)
- 👤 Owner: supply the PCG leave directive so the types, day limits, credit rules (2.5 days a month, carry-over, caps) and approvers match it (current values are defaults)
- 👤 Unit checkers: set every member's opening balance of ordinary leave credits from their leave card (until then ordinary and terminal leave cannot be filed)
- 👤 Deploy with `-Migrate` (creates `leave_requests`)

## Phase 11 — Documentation ✅ (living)

## Test results log

| Date | Item | Result |
|------|------|--------|
| 2026-10-30 | `php artisan test` (Laravel 12) | **Passed** — 70 tests, 217 assertions |
| 2026-10-30 | `php artisan test` after admin accounts/2FA, CSP, contact | **Passed** — 91 tests on PHP 8.3.6 and on PHP 8.5.12 |
| 2026-10-30 | Browser suite on PHP 8.5.12 with CSP enforced | **Passed** — 51 pages, 0 CSP violations; 25 admin (incl. 2FA enrolment), 16 user, 2 registration checks; no deprecations |
| 2026-10-30 | Index migration on an index-free schema copy | **Passed** — add, re-run no-op, rollback exact |
| 2026-10-30 | `composer audit` | **Passed** — no advisories |
| 2026-10-30 | Browser crawl, every page × role (dev DB) | **Passed** — 47 pages; only external map tiles fail (no internet in sandbox) |
| 2026-10-30 | Admin flows (approve, reject, unit accounts, courses, students, CSV, OSAERT, applications) | **Passed** — 18/18, twice |
| 2026-10-30 | Unit/M1/personnel flows (review, disciplinary, uploads, own files, SOI save, training apply) | **Passed** — 14/14 |
| 2026-10-30 | Self-registration with camera selfie | **Passed** |
| 2026-10-30 | `config:cache`, `route:cache`, `view:cache` | **Passed** |
| 2026-10-30 | Apache 2.4 virtual host as documented (`public/` docroot, `AllowOverride All`, `Require local`): crawl + all flows | **Passed** — same results as `artisan serve` |
| 2026-10-30 | Apache: direct requests to `documents_toupload/`, `201_files/`, `selfies/` | **Passed** — 403; `/files/...` requires sign-in; `/.env` 404 |
| 2026-10-30 | Training tables migration on a schema copy missing 6 of 7 tables | **Passed** — creates the 6, leaves the existing one, re-run no-op, rollback keeps a table with data |
| 2026-10-30 | Browser flows through the new `server.php` router (fresh dev DB) | **Passed** — 25 admin, 16 user, 2 registration; upload folders 404 (incl. `..`, `%5C`, case tricks), assets 200 |
| 2026-10-31 | Organisation module: `php artisan test` | **Passed** — 102 tests (7 new); MariaDB migrate OK; browser add-unit + confirm dialog, 0 JS/CSP errors |
| 2026-10-31 | Personnel master + scope: `php artisan test` | **Passed** — 119 tests (MEPCOM-vs-MSSC isolation, transfers keep history, duplicates, sync dry-run/apply, move-uploads) |
| 2026-10-31 | Browser: super admin creates MSSC person + transfer; MEPCOM-scoped admin sees 6/7, dashboard 403; crawl + all flows | **Passed** — crawl 51 ok (map tiles need internet), flows 25 + 16 + 2 |
| 2026-10-31 | HRMIS overview: `php artisan test` | **Passed** — 122 tests (scoped figures, org-wide figures, empty state); browser desktop + 390 px, 0 JS/CSP errors, no horizontal scroll |
| 2026-10-31 | HRMIS records modules: `php artisan test` | **Passed** — 144 tests (workflow, no self-approval, scope isolation, private/versioned/restricted documents, promotions, controlled edit, reports + CSV) |
| 2026-10-31 | Browser: `flow-hrmis.js` (4 roles), crawl 76 pages × 7 roles, flows-admin/users/register | **Passed** — 18/18, 76 ok (map tiles need internet), 25 + 16 + 2 |
| 2026-10-31 | MEPCOM unit import + sync mapping | **Passed** — 148 tests; dev MariaDB: 140 units imported, re-run creates nothing |
| 2026-11-02 | Hermes deploy kit (`deploy/`): bash -n + shellcheck, `nginx -t`, `php-fpm -t`, systemd unit verify; release build + migrate, probes (`/`, `/login`, `/admin/login` 200; `/.env` 403; upload folders 404), second release, broken release switched back automatically, `--rollback`, backup, UTF-16 dump import into an empty DB only | **Passed** (Debian sandbox) |
| 2026-11-02 | Kit on Hermes (Rocky 9.8, PHP 8.3.36): preflight, setup, data import, `deploy.ps1 -Migrate`, Funnel at `mepcom-hrmis.tail7d94c9.ts.net`, `verify.sh` | **Passed** — other apps identical before/after; `/`, `/login`, `/admin/login` 200; `/.env` 403; upload folders 404 |
| 2026-11-02 | Security review after going public (N1–N9 fixed, see SECURITY_AUDIT §0d): `php artisan test` | **Passed** — 163 tests, 746 assertions; `composer audit` no advisories |
| 2026-11-02 | `tests/e2e/responsive.js`: 54 pages × 7 sizes (320–1920 px) | **Passed** — no sideways scrolling except the fixed-size A4 SOI form; no iOS-zoom fields; remaining findings are 20 px text links |
| 2026-11-02 | Full security re-run before publication (SECURITY_AUDIT §0e, P1–P12): `php artisan test` | **Passed** — 166 tests; nginx + PHP-FPM config with a no-dev build: pages 200, `/files` reaches the app, blocked files 403/404, PUT/TRACE 405, 413 on oversized bodies, 429 under burst, foreign Host 400 |
| 2026-11-03 | Re-enlistment module (non-officers by ETE) + `reenlistment_admin` role and `/reenlistment/login`: `php artisan test` | **Passed** — 175 tests (6 new: 12-month window incl. boundary, overdue/no-ETE/all lists, filters, mixed-case data, officers and rejected excluded, CSV + audit, role isolation, auditor read-only); browser: sign-in lands on the module, only its menu, pages 200, no JS/CSP errors, no sideways scroll at 390 px |
| 2026-11-03 | Penetration test (SECURITY_AUDIT §0f, Q1–Q6 fixed): `php artisan test` + 24 black-box attacks on the production-like stack + stored-XSS check as 3 roles | **Passed** — 182 tests; 24/24 attacks blocked; no injected script ran |
| 2026-11-04 | `php artisan db:seed` (database/seeders, 7 seeders): every application table filled on a fresh `pcg_core_dev` | **Passed** — 586 rows across all 51 application tables (only the 3 framework tables stay empty, by design); re-run adds nothing; refuses APP_ENV=production and non-`_dev` databases (SeederGuardTest) |
| 2026-11-08 | Second reverse-engineering review (SECURITY_AUDIT §0j, W1–W6): `php artisan test`, pentest on the production-like copy, member browser flows | **Passed** — 238 tests; pentest 30/31 (expected plain-HTTP cookie result); flows-users 16/16; `composer audit` and `npm audit` clean |
| 2026-11-09 | Required documents locked while waiting for the unit checker (`DocumentReview`): `php artisan test`, member browser flows | **Passed** — 239 tests (new: page lock, server refusal, null status, unlock after return and after approval); flows-users 17/17 incl. the lock; desktop and phone: no JS/CSP errors, no sideways scroll |
| 2026-11-09 | Unit checkers can return the residence location; own-unit review lists all 10 documents: `php artisan test`, flows-users | **Passed** — 242 tests (location return clears only the pin, unticked changes nothing, new pin marks it complied, both windows list 10 documents + location); flows-users 20/20; M1 window checked in the browser |
| 2026-11-09 | Design pass 1–2: design rules in pcg-ui (accent, contrast, tabular numbers, balanced headings, radius rule, loading state on every form, feedback motion) + unit checker pages rebuilt on `layouts/unit` | **Passed** — 242 tests; flows-users 27/27 (filters, review dialog, return with comment, location, approve + highlighted row, M1 disciplinary upload, 201 viewer); flows-admin 25/25; crawl: every page OK (2 member pages log the sandbox's blocked map tiles); phone: no sideways scroll, no JS/CSP errors |
| 2026-11-09 | Design pass 3 (older admin pages: training applications, HR analytics, training courses + students, OSAERT, course tracks, personnel trainings) + public pages on `layouts/landing` (home, about, MEPTDI; content visible at rest) | **Passed** — 242 tests; flows-admin 25/25 (courses, students, CSV import, OSAERT upload + filter, application status); "Add track" saves; 11 admin pages in dark and light: no JS/CSP errors, no sideways scroll on phones |
| 2026-11-09 | Design pass 4: SOI form + summary on `layouts.personnel` (`css/soi.css`), registration on `layouts.auth` (`js/register.js`, `css/register.css`), contact on `layouts/landing` | **Passed** — 242 tests; flows-users 27/27; flow-register: Pending user + encrypted selfie; all 6 SOI steps save (200) with no JS errors; desktop and phone: no sideways scroll |
| 2026-11-09 | Required documents: everything locked while waiting for review (incl. Save and upload and the pin); after review only returned items, empty boxes and expired clearances open | **Passed** — 242 tests (rewritten lock tests: waiting, returned, accepted, expired); flows-users 28/28; screenshots of waiting/returned states, no JS errors |
| 2026-11-09 | Clearances need a valid-until date (today or later) when uploaded; `pcg:reset-documents SERIAL` clears one member's required documents (dry run, typed confirmation, audit log) | **Passed** — 246 tests (date rule, page asks for it, command dry run/confirmation/only that member); flows-users 29/29; dry run on the dev copy lists the record correctly. Running it for serial 026713 on Hermes: **Not tested** (owner runs it) |
| 2026-11-09 | 201 file review like the required documents (migration 2026_11_09_000001: nullable `personnel_201_files.status`, owner approval 2026-11-09; own-unit + M1 checkers) | **Passed** — 251 tests (migration up/down, lock while waiting, return a section with comment, accepted locked, own-unit scope, M1 all units, file access by unit); flows-users 33/33 on MariaDB after `migrate`; phone: no sideways scroll |
| 2026-11-09 | SOI submission lock: confirm prompt, read-only after submit, server refusal, reopen by Adjutant / HR admin (migration 2026_11_09_000002: nullable `users.soi_submitted_at`, owner approval 2026-11-09) | **Passed** — 258 tests (submit locks all 6 saves and the profile update, SOI must exist, reopen scoped by command with a reason and audited, other roles refused); browser: prompt, No returns, Yes submits, read-only with "Unable to edit" on typing/Add, Next only navigates, 423 from the server, admin reopen; flows-users 33/33, flows-admin 25/25 |
| — | Real `pcg_core` data | **Blocked** — needs access on your PC |
| — | Windows scripts, Tailscale | **Not tested** — no Windows/Tailscale in this environment |
| 2026-11-09 | In-page confirmation dialog instead of the browser confirm (all `data-pcg-confirm` buttons); admin SOI editor: Adjutant / HR admin (own command) and super admin edit steps 1–6 of a member's SOI, audited per step, submission unchanged | **Passed** — 262 tests (edit within scope, member's validation applies, serial from the member not the input, outside scope 404, other roles 403, members 401); flow-soi-admin 10/10 (6 steps saved and audited, stays submitted, dialog Cancel/Reopen, phone width, no JS/CSP errors); flows-users 33/33, flows-admin 25/25, flow-hrmis 18/18 |
| 2026-11-09 | Home page: "PCG organizational structure" section after Digital services (NHQ-PCG, then Functional, Admin Support, Operational Support, Operating, Special Service and Technical Service commands, MEPCOM highlighted), nav link Structure; `tools/walkthrough` deck generator | **Passed** — 262 tests; browser at 1440 px and 390 px: no sideways scroll, no JS/CSP errors |
| 2026-11-09 | PCG HRMIS main landing page at `/` (design from the PCG-CORE site: official banner, Digital services, PCG organizational structure in the chart's order); MEPCOM HRMIS home moved to `/mepcom` (MEPCOM pages link back) | **Passed** — 264 tests (new PublicLandingTest); browser at 1440, 820 and 390 px: no sideways scroll, no JS/CSP errors, phone menu opens and closes |
| 2026-11-09 | PCG HRMIS motion: the MEPCOM band entrance on the hero (banner settles, eyebrow slides in, headline word by word out of a blur, gold line sweep, text and buttons, gold button glows twice) and on the other sections (headings word by word, cards and command groups one after another, NHQ connector draws); JavaScript only, nothing under reduced motion, on-screen content plays at once | **Passed** — 264 tests; browser: all 14 blocks reveal while scrolling, no JS/CSP errors, reduced motion shows everything at rest; 1440 / 820 / 390 px no sideways scroll |
| 2026-11-09 | PCG HRMIS hero banner: each command panel is a layer cut from the official banner; on hover/focus it zooms with a gold frame, the other two dim, its title lifts with a glow and a light sweep, and a link slides up (MEPCOM → MEPCOM HRMIS, MSSC/MARSLEC → structure); panels rise in on load, titles glow once | **Passed** — 264 tests; at rest the layers match the picture (mean pixel difference 0.7/255); hover checked on all three; no JS/CSP errors; 1440 / 820 / 390 px no sideways scroll |
| 2026-11-12 | Account creation without a typed password: admin and unit checker accounts get a random temporary password by email (account not created if the email fails), "Email new password" replaces "Set password", first sign-in must choose an own password before anything opens (migration 2026_11_12_000001: `must_change_password` on `admin_users` and `unit_users`, owner request 2026-11-12) | **Passed** — 276 tests (generator, email content and sign-in link per role, rollback when mail fails, production log mailer refused, forced change for admin and unit, reset, forms without password); flows-admin all pass (create, emailed password, TOTP, forced change, flag cleared); unit checker: forced change, temporary password refused afterwards. On Hermes: **Not tested** (owner deploys) |
| 2026-11-20 | Leave module: members file leave on a month calendar (`/leave`), unit checkers approve or decline (`/unit/leave`, M1 all units), approved leave on the unit calendar with a colour and initials per person, sensitive types shown as "On leave" (migration 2026_11_20_000001 `leave_requests`) | **Passed** — 298 tests (new LeaveTest: migration rollback guard, filing, date/type/overlap rules, cancel, own-unit vs other unit, decline note, M1, calendar visibility and hidden sensitive types); browser on pcg_core_dev: filed RNR by clicking two days, approved as unit checker, M1 view of a day with 5 people (3 chips + "+2", day list of all 5), phone width with no sideways scroll, no JS/CSP errors. On Hermes: after deploy with -Migrate |
| 2026-11-20 | Leave credits and balances: ordinary leave (opening balance + 2.5 days a month), RNR days added by the unit, yearly solo parent and VAWC days; checks on filing and approval, days taken on approval and returned on cancel; member balances and history on `/leave`; unit credits pages `/unit/leave/credits` (migration 2026_11_20_000002 `leave_credit_entries`) | **Passed** — 312 tests (new LeaveCreditsTest: rollback guard, opening + monthly accrual, hold/approve/cancel, decline, approval refused after an adjustment, RNR grant, yearly reset, uncharged types, validation, unit scope and M1); browser on pcg_core_dev: M1 credits list, member page with history, RNR days added through the form, member balances on `/leave`; phone width with no overflow (date fields fixed), no JS/CSP errors. On Hermes: after deploy with -Migrate |
| 2026-11-20 | Leave in the admin console: `/admin/leave` (requests by status, calendar of the admin's scope with unit filter, approve/decline) and `/admin/leave/credits` (balances, member credits with opening/RNR/adjustment forms); capabilities leave.view/approve/credits; shared `LeaveActions`; distinct colours per calendar | **Passed** — 322 tests (new AdminLeaveTest: scoped HR admin decides and credits only its command, auditor view-only, super admin all units and decline note, other roles refused); browser on pcg_core_dev as the demo super admin: leave page, day list, credits page, phone width no overflow, no JS/CSP errors |
| 2026-11-20 | Leave in the Android app (1.0.2: "Leave" home-screen shortcut, dashboard Leave row) and for the HR admin (summary card on Self-registrations and HRMIS overview, navbar count) | **Passed** — 324 tests (dashboard row states, navbar count per scope and role); APK built, lint clean apart from the existing launcher-icon and unused-attribute warnings, signature verified with the release key, published (checksum matches); browser: dashboard row at phone width, HR summary and navbar count. On a real phone: **Not tested** (shortcut needs a device) |
| 2026-11-20 | Leave on the unit checker dashboards (own unit and M1) and a waiting count on the sidebar link | **Passed** — 325 tests (dashboard card for own unit and M1, who is away, no-opening count, badge); browser as the demo M1 checker at phone width, no sideways scroll |
| 2026-11-20 | Leave for the Adjutant (view, approve, credits within their command/unit; leave card on the Adjutant page) | **Passed** — 326 tests (new AdminLeaveTest case: sees and decides only its command, credits, navbar count); Adjutant page card checked in the browser as the demo super admin. Signed in as an Adjutant: **Not tested** in the browser (needs that account's second step) |
| 2026-11-20 | Leave follow-ups: config-driven rules (working days, holidays, limits, accrual), CSV import of opening balances, decision emails and checker reminders, printable leave form, manpower readiness, compressed 3D model route | **Passed** — 347 tests (new LeaveExtrasTest: working days, config limits/accrual, import preview/confirm/expiry/scope/template guard, decision mail and opt-out, reminders per scope and dry run, print access, readiness counts, gzip/ETag/identity); browser on pcg_core_dev: readiness, print form at phone width (no sideways scroll), import page and template. Reminders on Hermes: **Blocked** until the scheduler is installed |
| 2026-11-20 | Scheduler on Hermes (crontab of the deploy account, every minute) | **Passed** — crontab installed, `schedule:list` shows pcg:leave-reminders at 08:00 Manila, `schedule:run` runs by hand, cron seen starting it at the minute boundary, reminder dry run clean |
| 2026-11-20 | Ten follow-ups: (1) emailed sign-in code for unit and M1 checkers (`PCG_UNIT_2FA`); (2) unit checker, member and system actions copied into the console Audit log with a "Who" filter (the page area decides who when several sign-ins share a browser); (3) monitoring: `/health`, `pcg:monitor --alert` hourly, error emails (throttled), `pcg:backup-verify --alert` weekly; (4) clearance expiry emails 30/7/0 days and a checker dashboard card; (5) leave monthly summary and CSV export (checkers and admins, audited); (6) Data Privacy Act: `/privacy`, consent at registration (migration 2026_11_20_000003), `pcg:retention-report`, `docs/PRIVACY_RECORD.md`; (7) deployments / sea duty with RNR grant and "Deployed" in readiness (migration 2026_11_20_000004); (8) member notifications (bell, `/notifications`, `/api/app/notifications` token poll; migration 2026_11_20_000005) and Android 1.0.3 phone alerts; (9) Unit check (`/admin/unit-check`: sign-up unit vs HRMIS assignment, two one-click fixes); (10) `tests/e2e/flow-new-modules.js` | **Passed** — 394 tests; browser on pcg_core_dev: unit code sign-in (code from the mail log), clearance card, deployment recorded → readiness Deployed → ended with 3 RNR days credited, leave summary and CSV, leave approval → member bell/page/clear, app poll 200 without cookies and 401 with a wrong token, admin audit/deployments/summary/unit check/readiness pages. Live: items 1–5 deployed and checked (health ok, backup verified, schedule listed). `flow-new-modules.js` itself: **Not tested** (Playwright not installed here). Android 1.0.3 on a phone: **Not tested**. Items 6–9 on Hermes: after deploy with -Migrate |
| 2026-11-21 | Second batch of ten: (1) off-site encrypted backup copy on the office PC (`deploy/offsite`, nightly 03:30, key only on the PC) and (2) monthly restore drill into a scratch database with exact row counts (`pcg:row-counts` in every backup), both watched by `pcg:monitor`; (3) members: optional emailed sign-in code and signed-in devices list (`/security`, migration 2026_11_21_000001); (4) promotion eligibility list + CSV (`/admin/promotions`, rules in `pcg.promotion`); (5) re-enlistment process: status + requirements checklist per member, reminders 6 and 3 months before ETE (migration 2026_11_21_000002); (6) training certificate and 201 document expiry reminders, checker card, `/admin/expiring`; (7) service certificates on request with QR check `/verify/certificate` (migration 2026_11_21_000003); (8) emergency recall with answers (migration 2026_11_21_000004); (9) command trends `/admin/trends`; (10) duty roster per unit that refuses members who are away, `/my-duties` (migration 2026_11_21_000005) | **Passed** — 436 tests; off-site copy pulled from Hermes, verified and encrypted; restore drill restored the live backup (55 tables, 2,107 rows) into `mepcom_restore_drill` and dropped it; tasks scheduled; every new page opened on pcg_core_dev with no errors (trends charts checked visually). Rules for promotion, re-enlistment requirements and RNR are defaults until the PCG directives are supplied. On Hermes: after deploy with -Migrate |
| 2026-11-25 | No more "Error: Exception at ScheduleRunCommand.php" emails: the scheduler's "command failed with exit code" is not emailed (pcg:monitor / pcg:backup-verify send their own alerts, real errors in a command are reported by the command); off-site check re-reads file times | **Passed** — 437 tests (new: scheduled-command exit not emailed, a real error still is). On Hermes: **Not tested** (owner deploys) |
| 2026-11-25 | Off-site copy tasks catch up after a missed time (PC asleep/off/on battery at 03:30 stopped copies for 4 days, error 0x800710E0): `install-tasks.ps1` sets StartWhenAvailable, WakeToRun, battery allowed, 2 h limit | **Not tested** here (no Windows); owner re-runs install-tasks.ps1 on the office PC |
| 2026-11-30 | A promotion also updates the rank on the member's account and SOI (`RankSync`); `pcg:rank-sync` fixes earlier promotions (dry run first) | **Passed** — full suite; new: promotion copies the rank to users and reinlist_basic_info (only that serial), command dry run / apply. On Hermes: **Not tested** (owner deploys and runs the command) |
| 2026-11-30 | SOI step 1 rank read-only (only promotions change it; the server saves the official rank); `pcg:rename-person` changes one person's name in every table that keeps it (dry run first) | **Passed** — 441 tests (posted rank ignored for members and admin editor, account rank used without a master record; rename only with --apply, only that serial); browser: rank field read-only with the note. On Hermes: **Not tested** (owner deploys and runs the rename for 070805) |
| 2026-11-30 | Readiness: tiles and unit-row numbers open the list of those people (all / available / on leave / deployed / in training, per unit); admin names open the personnel record | **Passed** — 442 tests (lists per state, own-unit checker cannot open another unit, M1 per unit, unknown filter falls back); browser: tiles, unit numbers and name links work, no JS errors |
| 2026-11-30 | Registration card: "Email new password" for members (random password by email, no old password needed, forced change at next sign-in; migration 2026_11_30_000001 adds `users.must_change_password`, owner request) | **Passed** — 447 tests (emailed password works and the old one does not, pending refused, password not in the audit log, member sent to /password/new until changed, same password refused); browser: button on approved cards, email sent, message shown. On Hermes: **Not tested** (deploy with -Migrate) |
| 2026-11-30 | Choose-password page: eye toggle on both fields, live "Passwords match" note (green/red) that blocks sending until both are equal (`pcg-ui.js` `data-pcg-match`, reusable); Font Awesome on sign-in pages | **Passed** — full suite; browser: note red then green, eye icons switch, no JS errors |
| 2026-12-01 | Functional units HRPC, CMC, PMC, GAD, RBAS (CGRBAS): case engine with roles, scope, separation of duties, optimistic locking, history, handoffs; HRPC applications and cycles (link to personnel only with the appointment order), CMC dossiers (rank only by the recorded order, `App\Support\Promotions`), PMC absence (never automatic AWOL) and leave checks/monitoring, GAD plans/reports/aggregate report and restricted referrals, RBAS cases with beneficiaries (approval is not payment); versioned policy register (all inactive) and source register S1–S8 (not retrieved); `pcg:units-provision`; leave double-approve / double-cancel fixed (migration 2026_12_01_000001, `docs/FUNCTIONAL_UNITS.md`) | **Passed** — 492 tests (new FunctionalUnitsTest 12: provisioning idempotent/conflict/no reset, landing and refusal, HRPC full workflow with return and single link, preparer blocked, CMC order with history, scope via URL/export/create, absence and AWOL order, GAD referrals and sensitive files, RBAS approval vs paid, concurrent leave approval, policy activation; 33 routes in AccessControlTest); migration up/down/up and provisioning twice on pcg_core_dev; browser: pages render, no JS errors, phone width no overflow. Policy rules: **Blocked** until the sources are supplied and verified. On Hermes: **Passed** — deployed b63d1f62 with -Migrate on 2026-12-02, `pcg:units-provision --apply` and `--accounts --apply` run (5 units, 8 sources, 15 inactive rules, 5 accounts, no conflicts); HRPC account signed in and reached its dashboard |
| 2026-12-02 | Functional units follow-ups: per-unit sidebar (unit accounts see only their unit's pages), CMC career search page and awards and decorations on the career profile (Adjutant-recorded vs declared in the SOI), review fixes (handoffs limited to the member's scope, acknowledge/complete recorded once, beneficiary verified by someone other than the preparer, legal hold needs a reason) | **Passed** — 495 tests (sidebar, awards, scoped handoffs, double acknowledge/complete, beneficiary separation, legal hold reason); HRPC sidebar screenshot checked. On Hermes: sidebar and awards **Not tested** until the owner deploys (no migration) |
