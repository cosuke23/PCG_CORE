# MEPCOM HRMIS user manual: super administrators

## Who this is for

This manual is for administrators with the **super admin** role (`super_admin`). A super admin holds every capability in the HRMIS, including those only a super admin has:

| Capability | What it allows |
|---|---|
| `org.manage` | Change the organizational structure (add, edit, deactivate units) |
| `api.manage` | API clients for other PCG systems |
| `signing.certificates` | Register and deactivate signatories' PNPKI certificates |
| `units.manage` | Functional units: unit settings, staff and roles, policy and source registers |
| `support.manage` | The whole support ticket queue and the SLA report |
| `audit.view` | Audit log (shared with organisation-wide auditors) |
| `ai.oversight` | AI oversight (shared with auditors) |
| Admin accounts | Create, change, deactivate admin accounts and reset their two-factor sign-in |
| `documents.restricted` | Restricted documents, and creating unit checker accounts and setting their passwords |

Everything in the HR administrators manual (`hr-admin.md`) applies to you too: signing in, the console, registrations, personnel, leave, attendance, signing, insights, the assistant, SOI and the rest. Read that manual first. This one covers only the extra tasks.

A super admin account should be organisation-wide (scope "All of PCG"). Keep the number of super admins small, and never share an account.

## Contents

1. Admin accounts and roles
2. Unit checker accounts
3. Organizational structure
4. Signatory certificates
5. API clients
6. AI oversight
7. Functional units administration
8. Audit log
9. Support ticket queue and SLA
10. HRMIS training records
11. Operator commands (server)
12. Backups and restores
13. Deploying a release
14. What is audited, scoped and locked
15. Troubleshooting
16. Getting help

## 1. Admin accounts and roles

Sidebar **Security > Admin accounts** (`/admin/accounts`, headline "Administrator accounts").

### Roles

| Role | Purpose |
|---|---|
| Super admin | Everything, including admin accounts and the audit log |
| HR admin | Registrations, personnel, leave, attendance, signing, the assistant, SOI, training records |
| LMS admin | Training tracks, applications, MEPTDI courses and students, OSAERT |
| Records reviewer | Reviews registrations and verifies documents; no approval |
| Records approver | Approves or rejects registrations, verifies documents, opens restricted documents |
| Auditor | Read-only: personnel, documents list, reports, insights, AI oversight and the audit log |
| Re-enlistment admin | Non-officers whose ETE ends within a year; nothing else. Signs in at `/reenlistment/login` |
| Adjutant | Coast Guard awards and schooling in members' SOI, SOI reopen and leave for their own command or unit. Signs in at `/adjutant/login` |
| Functional unit staff (`service_unit`) | Works only in the functional units given on Units, staff and policies |

The exact split of capabilities lives in one place in the code (`App\Support\AdminPermissions`) and is a proposal to be confirmed against PCG procedures.

### Access scope

Each account has an **Access scope**: "All of PCG (organisation-wide)" or one unit "and its units only". Scope applies to the HR, records and audit roles and to Adjutants. A scoped account sees and works only on personnel assigned in that unit or below it. Pages that list everyone refuse scoped accounts.

### Create an admin account

1. Under **Create admin account**, enter the **Full name** and **Email**.
2. Choose the **Role** and the **Access scope**.
3. Select **Create account**.

The HRMIS creates a random temporary password and emails it. Nobody else sees it. If the email cannot be sent, the account is not created. At first sign-in the person finishes the second step and must choose their own password.

The setup account from `.env` works only while no admin account exists. If you are using it, create a super admin account for yourself, sign out and sign in with that account.

### Change an account

On the account's row:

- **Role** and **Access scope**: change and select **Save**.
- **Email new password**: emails a new temporary password; the person must choose their own at next sign-in.
- **Reset 2FA**: use when someone lost their authenticator phone. They set it up again at next sign-in.
- **Deactivate** / **Activate**: a deactivated account cannot sign in. Accounts are never deleted, so their audit trail stays.

The row shows the security state: email code at sign-in, 2FA on, 2FA at next sign-in, or Must choose a password, and the last sign-in.

### Second step at sign-in

- `PCG_ADMIN_2FA=email` (default): a one-time code by email. Needs working mail settings (`MAIL_*`). Test them with `php artisan pcg:mail-test` and an address you control.
- `PCG_ADMIN_2FA=totp`: an authenticator app with recovery codes.
- `PCG_ADMIN_PASSWORD_ONLY_ROLES` (default `reenlistment_admin`) lists roles that sign in with the password only. It never applies to super admins.
- `PCG_ADMIN_MAX_SESSION_HOURS` limits how long a session lasts.

## 2. Unit checker accounts

Sidebar **MEPCOM registrations > Unit accounts** (`/admin/unit-users`, headline "Unit checker accounts"). Unit checkers review members' required documents, 201 files and leave.

- **Own-unit checkers** sign in at `/unit/login` and see personnel whose mother unit matches their unit.
- **M1 checkers** sign in at `/unit/loginM1` and see all units, 201 files and disciplinary records.

Creating checker accounts, setting their passwords and granting M1 access need `documents.restricted`, because every checker account can open medical clearances. HR admins can see the page and activate or deactivate accounts, but in practice only a super admin creates them.

### Create a checker account

1. Under **Create account**, enter the **Full name** and **Email**, choose the unit and, optionally, the **Serial number**.
2. Select **Create account**. A temporary password is emailed; the checker chooses their own at first sign-in.

### Change a checker account

- **Email new password** for an account that cannot sign in (the page warns about active accounts with no password).
- **Grant M1 access** / **Remove M1 access**.
- **Deactivate** / **Activate**.

Checkers also enter an emailed code after the password while `PCG_UNIT_2FA=email` (default).

## 3. Organizational structure

Sidebar **HRMIS > Organization** (`/admin/organization`). Only a super admin can change it.

1. Select a unit in **Hierarchy**.
2. **Edit details** (open "Edit CODE"), change the fields and select **Save changes**.
3. **Add a unit under CODE**: open **New unit**, fill in the form and select **Add unit**.
4. **Deactivate unit** / **Activate unit**.

Units are never deleted: deactivating one keeps its history. Never hardcode commands or units elsewhere; the hierarchy here is the single source. A bulk import of units is done on the server with `pcg:import-org-units` (insert-only, dry run by default).

## 4. Signatory certificates

Sidebar **Digital signatures > Signatory certificates** (`/admin/signing/certificates`).

The HRMIS accepts a signature for a signing step only when it was made with the certificate registered for that signatory.

### Before first use (server owner)

1. Get DICT's PNPKI root and intermediate certificates. Confirm their SHA-256 fingerprints with DICT by a second channel.
2. Save them as one PEM file at the path in `PCG_PNPKI_CA_BUNDLE`. The card "PNPKI certificates trusted by this server" then lists them.
3. Check that the server can reach the revocation list address in a real PNPKI certificate. If it cannot, set `PCG_SIGNING_CHECK_REVOCATION=false` and accept that limit in writing.

### Register a certificate

1. Ask the signatory to export their **public** certificate (`.cer`) from Adobe Acrobat, PhilSign or the Windows certificate store.
2. Under **Register a certificate**, enter the **Name as shown**, **Position** and **Serial number** (optional) and choose the **Public certificate** (`.cer`, `.crt` or `.pem`).
3. Select **Register**.

The HRMIS refuses private keys and `.p12` files, CA certificates, expired certificates and, while `PCG_SIGNING_REQUIRE_TRUSTED` is on, certificates that do not lead to PNPKI. Never accept a private key from anyone.

### Deactivate a certificate

On its row, type a **Reason** (for example "Replaced by a new certificate") and select **Deactivate**. Certificates are never deleted.

## 5. API clients

Sidebar **Security > API clients** (`/admin/api-clients`). Other PCG systems read HRMIS data through a read-only API (`docs/API.md`).

### Give a system a token

1. Under **Give a system a token**, enter the **System** and **Purpose**.
2. Tick only the **Scopes** it needs:
   - `org.read`: units.
   - `personnel.read`: serial number, name, rank, classification, service status, current unit and history.
   - `positions.read`: positions and the manpower complement.
   - `attendance.write`: a time clock sending NUP punches; it cannot read anything.
3. Optionally limit it to a unit (and the units under it), **Allowed addresses** and an **Expires on** date (one year is recommended).
4. Select **Create token**.
5. **Copy the token now.** It is shown only once; the HRMIS keeps only a fingerprint. Give it to that system's administrator through a secure channel.

### Revoke a token

On the client's row, type a **Reason** and select **Revoke token**. Tokens are never deleted.

The API never returns birth dates, emails, contact numbers, addresses, documents, SOI details, leave reasons or disciplinary records. Each token may make 120 requests a minute. Every call, and every refused call, is in the audit log as "api: system name".

## 6. AI oversight

Sidebar **AI and assistant > AI oversight** (`/admin/assistant/oversight`). Super admins and auditors.

1. **Reported outputs** lists insight cards and assistant answers that users reported. Read the reason, check the records, write a **Review note** (what was found and done) and select **Mark reviewed**.
2. **Assistant answers, last 30 days** shows the share of answers by kind (from the member's record, from the HRMIS guide, from an approved article, could not answer, refused) and the recent questions it could not answer. A rising "could not answer" share means HR should add articles.
3. **Disclosure** shows which models run where. Nothing is sent to public AI services.

Any change to a model, the answer threshold (`PCG_ASSISTANT_MIN_SCORE`), the built-in guides or the generator setting (`PCG_AI_GENERATOR_URL`, `PCG_AI_ALLOWED_HOSTS`) is a change to the AI record (`docs/AI_ANALYTICS_AND_ASSISTANT.md`). Run the tests and the try page, update that record, and get the HRMIS owner's approval before deploying. Compare insight breakdowns by unit at least each quarter.

## 7. Functional units administration

Sidebar **Functional units > Units, staff and policies** (`/admin/units-admin`). Also **All units** for an overview. The functional units manual (`functional-units.md`) explains the case work.

As a super admin who is not a member of a unit, you have read-only oversight of its cases.

### Unit settings

For each unit, set the **Official name / alias**, **Organizational parent** and **Service jurisdiction**, then select **Save CODE**. These are settings, not a reorganization.

### Staff and unit roles

1. Create the person's admin account first, with role **Functional unit staff** (section 1).
2. Under **Staff and unit roles**, choose the **Unit**, enter the **Admin account email**, choose **Limit to personnel of** (or "The unit's whole case load") and tick the **Roles in the unit**.
3. Select **Save staff member**. Saving an existing membership replaces its roles.
4. To end a membership, select **End** on its row.

Give one role per person where possible. Approver, recorder and sensitive handler are never implied by another role. Only a super admin designates **sensitive handlers** (needed for PMC absence cases and GAD referrals).

The first card shows staffing readiness: per unit, each step that still needs a person or a second person. With one account per unit, approval steps stay blocked until a second staff member holds the role.

### Policy register

All policy rules start **inactive**. While inactive, nothing that needs a number is applied (age limits, cutoffs, entitlements, AWOL thresholds, pension formulas).

1. Select **New version** on a rule. Enter the text, source, page or section, effective date and owner. Select **Save as inactive version**.
2. Mark its source **Verified** in the source register first.
3. A **different super admin** from the drafter selects **Activate** and confirms. Activating retires the previous active version.
4. **Retire** a rule that no longer applies.

Never type a number that does not come from the verified source.

### Source register

To verify a source, retrieve the full document, set its status to *Verified* and note any amendments.

### Provisioning (server)

`php artisan pcg:units-provision` creates the units, source register and inactive rules. Add `--accounts` to create the five unit accounts, with the initial password only in the environment variable `PCG_UNIT_INITIAL_PASSWORD` for that one command. Dry run by default; add `--apply`. It never resets a password and leaves conflicting emails alone.

## 8. Audit log

Sidebar **Security > Audit log** (`/admin/accounts/audit-log`). Super admins and organisation-wide auditors.

It shows sign-ins (including failed attempts) and every change made in the admin area, plus what unit checkers, members, API clients and scheduled jobs did, newest first.

1. Choose **Who**: Everyone, Admins, Unit checkers, Members or System.
2. Optionally type **Action starts with** (for example `soi.` or `leave.`) and **Admin email**.
3. Select **Filter**.

Each entry shows the time, who, the action, details, the result and the address. Passwords and file contents are never recorded. The log cannot be edited from the console.

## 9. Support ticket queue and SLA

Sidebar **Help and support > Support tickets** (`/admin/support`). Everyone files and follows their own tickets; you (`support.manage`) see the whole queue.

### Triage

1. Choose **Everyone's (queue)**, **Filed by me** or **Not resolved yet**, and a **Severity**. Select **Show**. The queue lists the most severe first, with the SLA due time.
2. Open a ticket. It shows the reference (for example HD-2026-00001), who filed it, the category, severity and the response and resolution due times.
3. Under **Support officer**, choose who handles it and select **Save**.
4. Under **Change to**, choose the next status and select **Change status**. A **Note to the person who filed it** is required when resolving.

| Status | Label | May go to |
|---|---|---|
| open | Waiting for support | Seen by support, Being worked on, Resolved |
| acknowledged | Seen by support | Being worked on, Resolved |
| in_progress | Being worked on | Resolved |
| resolved | Resolved | Closed, Being worked on (reopen) |
| closed | Closed | Being worked on (reopen) |

The first acknowledgement or reply counts as the response. The person who filed it can close a resolved ticket, or write again to reopen it.

### Reply and internal notes

Type in **Reply** and select **Send**. Tick **Internal note** for a note the person who filed it does not see.

### SLA report

Select **SLA report**, choose **From** and **To** and view tickets by severity: targets, filed, still open, response and resolution met or missed, and average hours to resolve. **Download CSV** exports it. A ticket still waiting past its due time counts as missed.

The target hours (`PCG_SLA_CRITICAL_RESPONSE`, `PCG_SLA_CRITICAL_RESOLUTION`, and the same for `HIGH`, `NORMAL`, `LOW`) are **proposals until the support contract (SLA) sets them**. Critical and high tickets are emailed to `PCG_ALERT_EMAIL`, or to the active super admins, when filed. `PCG_SUPPORT_MAX_OPEN` limits open tickets per person.

Every reply, note and status change is kept; nothing is edited or deleted.

## 10. HRMIS training records

Sidebar **Help and support > HRMIS training records** (`/admin/training-records`). It works as described in the HR administrator manual (section 28); as an organisation-wide admin you may also add sessions for all units. The proposed training program per audience is in `docs/SUPPORT_AND_TRAINING.md`. Auditors can view the records; HR admins and super admins manage them.

## 11. Operator commands (server)

These run on the server, in the app folder (on Hermes: `/srv/mepcom-hrmis/current`), as the deploy account: `php artisan COMMAND`. For the staging copy use `/srv/mepcom-hrmis-staging/current`.

**Before any command that changes data, make a backup** (section 12). Commands marked "dry run" change nothing until you add `--apply`. Always run the dry run first and read its output.

### Health and checks (read-only)

| Command | What it does |
|---|---|
| `pcg:check` | Configuration, database, upload folders (must be outside `public/`), admin accounts. Every line should say OK. |
| `pcg:monitor [--alert]` | Live health: database, storage, upload folder, free disk space, and (when `PCG_OFFSITE_EXPECTED` is on) the off-site copy and restore drill. Runs hourly with `--alert` and emails when a check fails. |
| `pcg:backup-verify [--alert]` | Checks the newest backup. Runs Mondays 06:30 Manila. |
| `pcg:row-counts` | Exact row count of every table, as JSON. Stored in each backup for the restore drill. |
| `pcg:retention-report` | Counts records past their retention period, without names. |
| `pcg:schema-report` | Table layout of the database, no rows. |

Alerts go to `PCG_ALERT_EMAIL` or the active super admins.

### File encryption

| Command | Dry run? | What it does |
|---|---|---|
| `pcg:files status` | Read-only | How many uploads are encrypted and with which key |
| `pcg:files encrypt [--apply]` | Dry run | Encrypts older unencrypted uploads |
| `pcg:files verify` | Read-only | Checks every encrypted file opens (after a restore) |
| `pcg:files rewrap [--apply]` | Dry run | Moves files to the new master key after rotation |
| `pcg:file-keys status` | Read-only | Lists the master keys |
| `pcg:file-keys init` | **Acts at once** | Creates the key ring, once. Refuses if one exists |
| `pcg:file-keys rotate` | **Acts at once** | Adds a new active master key |
| `pcg:file-keys retire ID` | **Acts at once** | Removes an old key; refused while any file uses it |
| `pcg:file-keys backup --to=FILE` | Writes a copy | Copies the key ring for offline safe keeping |

The key ring is **not** in the nightly backup. Back it up offline with `pcg:file-keys backup` after `init` and after every rotation. Without it, encrypted files cannot be read. Rotation: `rotate`, then `pcg:files rewrap --apply`, then `retire` the old key, then back up again. See `docs/FILE_ENCRYPTION.md`.

### Database encryption at rest

| Command | Dry run? | What it does |
|---|---|---|
| `pcg:db-encryption status` | Read-only | Which HRMIS tables are encrypted |
| `pcg:db-encryption apply [--apply]` | Dry run | Encrypts the tables with this instance's key (`PCG_DB_ENCRYPTION_KEY_ID`) |

The server owner prepares the MariaDB key first (`deploy/db-encryption.sh`, `docs/DB_ENCRYPTION.md`). After that, each release runs `apply --apply --if-enabled`.

### Privacy and retention

| Command | Dry run? | What it does |
|---|---|---|
| `pcg:assistant-purge [--apply]` | Dry run | Deletes HR assistant conversations older than `PCG_ASSISTANT_RETENTION_DAYS`. Not scheduled until the Data Protection Officer confirms the period |
| `pcg:retention-report` | Read-only | Counts per retention rule (`PCG_RETAIN_*`) |
| `pcg:archive` | Read-only | What is past its retention period, per archivable category |
| `pcg:archive copy CATEGORY [--apply]` | Dry run | Encrypted copy of those records (contact_messages, leave_declined, audit_logs); the database is not changed |
| `pcg:archive list` / `verify NAME` | Read-only | Archives made so far; decrypt and check one |
| `pcg:archive remove NAME --approval="..." [--apply]` | Dry run | Deletes the archived rows still past their period, after verifying the archive. Back up first; needs the owner's or DPO's written approval reference |

### Data maintenance (dry run by default; back up first)

| Command | What it does |
|---|---|
| `pcg:reconcile [--details] [--json] [--fail-on-error]` | Read-only: compares the personnel master with accounts, SOI and units and names the fix for each difference (docs/DATA_MIGRATION.md). Run before and after every import |
| `pcg:personnel-sync [--apply]` | Copies approved registrations into the personnel master |
| `pcg:rank-sync [--apply]` | Copies each person's master rank to their account and SOI |
| `pcg:rename-person SERIAL ... [--apply]` | Corrects one person's name across tables |
| `pcg:reset-documents SERIAL [--apply]` | Clears one member's required documents so they upload again |
| `pcg:purge-accounts ... [--apply]` | Deletes test accounts, keeping the named ones |
| `pcg:app-key-rotate [--apply]` | New application key; everyone signs in again |

Other useful commands: `pcg:create-admin` (create an admin account), `pcg:mail-test` (send a test email).

**Never** run `migrate:fresh`, `migrate:refresh`, `migrate:reset` or `db:wipe` against the live database. Only `php artisan migrate`, after a backup.

## 12. Backups and restores

- **Nightly backup** on the server (`deploy/backup.sh`, kept 14 days in the app's `backups` folder).
- **Off-site copy** every night to the office PC, encrypted, and a **restore drill** on the 1st of each month that restores into a scratch database and compares row counts (`deploy/offsite/README.md`). The off-site key must also be copied to a USB drive kept apart from the PC.
- `pcg:monitor` warns when no off-site copy has arrived for 48 hours, the last drill failed, or no drill ran for 40 days.
- `pcg:backup-verify` checks the newest backup weekly.

Before a migration, a data command with `--apply`, or a key rotation, take a fresh backup and confirm it with `pcg:backup-verify`. A restore uses the backup's database dump; after restoring files, put back the key ring and run `pcg:files verify`.

## 13. Deploying a release

From the office PC, in the project folder:

1. Deploy to **staging** first: `powershell -ExecutionPolicy Bypass -File deploy\deploy.ps1 -Instance staging` (add `-Migrate` when the release has migrations). Check the staging site.
2. Deploy to **live**: `deploy\deploy.ps1` (code only) or `deploy\deploy.ps1 -Migrate` (with migrations; back up first).
3. On the server, run `sudo bash ~/mepcom-hrmis-deploy/verify.sh` to confirm the other applications on the server are unchanged.
4. To go back: `deploy\deploy.ps1 -Rollback` returns to the previous release. A rollback does **not** undo migrations; restore the backup taken before them.

The server address lives only in `deploy/target.local`, never in documents or git. Web server settings change only through `deploy/update-web-config.sh`.

## 14. What is audited, scoped and locked

- **Audited:** account creation and changes, password emails, 2FA resets, certificate registrations and deactivations, API tokens and every API call, policy rule versions and activations, staff changes, support tickets and every change in the admin area.
- **Scoped:** a super admin is organisation-wide. Admins you create are limited by the access scope you set.
- **Locked, and why:**
  - Temporary passwords are never shown or logged; the person must choose their own.
  - API tokens are shown once; only a fingerprint is kept.
  - Private keys are never accepted.
  - A policy rule is activated only by a super admin other than its drafter, with a verified source.
  - Accounts, units, certificates and tokens are deactivated or revoked, never deleted, so history stays.

## 15. Troubleshooting

| What you see | What to do |
|---|---|
| A new account was not created | The password email failed. Check mail settings with `pcg:mail-test`; production refuses the log mailer. |
| Admins do not receive sign-in codes | Mail is down. They can use recovery codes; check `MAIL_*`, then `php artisan config:cache`. |
| Someone lost their authenticator | Select Reset 2FA on their account. |
| A checker account cannot be created | It needs `documents.restricted`; sign in as a super admin. |
| An approval step in a functional unit shows Blocked | Add a second staff member holding that role. |
| A rule cannot be activated | Its source must be Verified, and you must not be its drafter. |
| "No PNPKI root certificate is installed" | Install DICT's certificates at `PCG_PNPKI_CA_BUNDLE`. |
| A page says it needs a database update | Back up, then run `php artisan migrate` (or deploy with `-Migrate`). |
| `pcg:monitor` emails about the off-site copy | Check the office PC is on and the scheduled task ran; run `offsite-pull.ps1` by hand. |
| Encrypted files do not open after a restore | Put back the key ring from the offline backup and run `pcg:files verify`. |

## 16. Getting help

1. Read the manuals under **Help and support > User manuals**: this one, `hr-admin.md` and `functional-units.md`.
2. Technical references are in the `docs/` folder of the project (deployment, file and database encryption, API, digital signatures, AI record, functional units).
3. Record problems on **Support tickets** so they are tracked against the SLA.
4. For server or hosting problems, contact the server owner through the PCG channel agreed for the system.

Never send passwords, tokens, keys or recovery codes by email, chat or ticket.
