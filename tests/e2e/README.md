# Browser end-to-end checks (development database only)

These scripts drive the real UI in Chromium against a **`pcg_core_dev`**
database filled by `php artisan pcg:dev-seed`. They change data, so never
point them at the real `pcg_core`.

Setup (once): Node.js 18+, then `npm install --no-save playwright@1 && npx playwright install chromium`.

```bash
# fresh dev database
mariadb -uroot -e "DROP DATABASE IF EXISTS pcg_core_dev; CREATE DATABASE pcg_core_dev CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
mariadb -uroot pcg_core_dev < database/dev/schema_inferred.sql
php artisan migrate --force   # admin accounts, audit log, contact messages, indexes
php artisan db:seed   # sample data in every table (core set, units, personnel master, SOI sections, HRMIS records, messages, audit)
php artisan serve --host=127.0.0.1 --port=8123

node tests/e2e/crawl.js /tmp            # every page, every role: HTTP, PHP and JS errors
node tests/e2e/flows-admin.js           # approve/reject, unit accounts, courses, students, CSV, OSAERT
node tests/e2e/flows-users.js           # unit review, disciplinary upload, uploads, SOI save, training apply
node tests/e2e/flow-register.js         # self-registration with a fake camera
node tests/e2e/flow-hrmis.js            # registration -> approval -> 201 upload/verify -> promotion -> reports, scope, auditor
node tests/e2e/flow-soi-admin.js        # admin edits a submitted SOI (steps 1-6, audited), confirm dialog on Reopen, phone width
node tests/e2e/responsive.js /tmp/shots # every page at 320-1920px: sideways scroll, cut-off content, iOS zoom fields, tap targets
node tests/e2e/flow-new-modules.js      # unit sign-in code, leave summary + CSV, deployments -> RNR -> readiness, clearance card,
                                        # notifications bell + app poll, unit check fixes, audit Who filter, privacy consent, /health
node tests/e2e/flow-units.js            # functional units: unit staff accounts, HRPC roles, rule activation only after a verified source,
                                        # application draft -> return -> approve (not the preparer) -> order -> appointment, one personnel record, handoffs
node tests/e2e/flow-units-more.js       # CMC dossier -> recommendation -> approval by someone else -> order changes the rank; PMC absence (AWOL only
                                        # with the attached order), leave check; GAD plan line, report hides small groups, referral handlers only;
                                        # RBAS beneficiary verified by someone else, approval is not payment, "paid" only from the evidenced outcome
```

Each flow signs the demo super admin in, and admin sign-in allows 5 tries a minute per email: leave a minute between two flows.

`.env` for the run: `APP_ENV=local`, `DB_DATABASE=pcg_core_dev`, `PCG_ADMIN_2FA=totp` (the scripts compute authenticator codes). Add `MAIL_MAILER=log` and `MAIL_LOG_CHANNEL=mail` too (the log mailer writes at debug level, so emails land in `storage/logs/mail-*.log` whatever `LOG_LEVEL` is): new accounts get their temporary password by email, and `flows-admin.js` reads it from `storage/logs/laravel.log` (`emailedPassword()` in `lib.js`); unit and M1 checker sign-in codes are read the same way (`passUnitCode()`). The seeder
creates admin@ / hr@ / lms@demo.test (password `Admin@Demo12345`) with two-factor
enrolled on a fixed dev-only key; `lib.js` computes the codes. Admin sign-in is
limited to 5 attempts/min per email, so wait a minute between repeated runs.
Environment variables: `PCG_E2E_URL` (default `http://127.0.0.1:8123`),
`PCG_E2E_DB_CLI` (default `mariadb -uroot`; e.g. `C:/xampp/mysql/bin/mysql -uroot`).
Re-seed before re-running the flow scripts: they expect the seeded state.
