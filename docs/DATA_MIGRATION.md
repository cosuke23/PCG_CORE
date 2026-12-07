# Data migration plan and reconciliation

Owner request 2026-12-07 (TOR IV data migration; TOR V deliverable "Integration and data migration").
This is the written plan for moving records into MEPCOM HRMIS, and for loading other commands later, with
the checks that prove nothing was lost. Every tool named here exists in the code; every step that changes
data has a dry run first.

## 1. What is migrated, from where

| Data | Source | Tool | Target tables |
|---|---|---|---|
| Organization tree (commands, units, sub-units) | `database/data/mepcom_units.json` (one file per command when others join) | `php artisan pcg:import-org-units FILE [--apply]` (insert-only; never changes or removes a unit) | `org_units` |
| Member accounts and registrations | Self-registration in the HRMIS (members register themselves and are approved by HR) | none (entered by the members) | `users`, `personnel_registrations` |
| Personnel master | Approved registrations | `php artisan pcg:personnel-sync [--assign-to=MEPCOM] [--map-units=FILE] [--apply]` | `personnel`, `personnel_assignments` |
| Ranks on accounts and SOI | Personnel master | `php artisan pcg:rank-sync [--apply]` | `users.rank`, `reinlist_basic_info.rank` |
| Leave opening balances | CSV from each unit's leave records | `/unit/leave/credits/import`, `/admin/leave/credits/import` (preview first; the file is never stored) | `leave_credit_entries` |
| Older uploads kept in `public/` | Earlier installation | `php artisan pcg:move-uploads [--apply]` (copies, never deletes), then `php artisan pcg:files encrypt --apply` | upload areas (encrypted) |
| NUP attendance history | Time clock attlog or CSV | `/admin/attendance/import` (preview first) | `attendance_punches` |
| Training completions | MEPTDI LMS | already in the same database | `course_students` |

Not migrated by tool: disciplinary records and paper 201 files. HR uploads them document by document
(`/admin/personnel/{id}`, 201 documents), so each one is verified by a second person.

## 2. Rules

* **Back up first.** Every step that writes runs after `deploy/backup.sh` (or the nightly backup) has a fresh copy.
* **Dry run, read, then apply.** Every command above changes nothing without `--apply`. Keep the dry-run output.
* **Staging first.** Rehearse the whole sequence on the staging copy (`INSTANCE=staging`) with sample data,
  then on live. Never copy live personnel data to development or staging.
* **Additive only.** Imports insert; they never overwrite or delete history. Corrections are new rows
  (transfers, promotions, reversals) recorded by HR with a reference.
* **The serial number is the join key.** It is compared trimmed and upper-cased (`Personnel::normalizeSerial`).
  Two records with the same serial are merged by hand, never automatically.
* **No invented values.** Missing ranks, units or dates stay empty and appear in the reconciliation report;
  they are not guessed.

## 3. Sequence for one command

| Step | Command or action | Check before going on |
|---|---|---|
| 0 | Backup; `php artisan pcg:row-counts > before.json` | backup verified (`pcg:backup-verify`) |
| 1 | `php artisan pcg:reconcile --json > reconcile-before.json` | baseline kept |
| 2 | `pcg:import-org-units FILE` → read → `--apply` | the units appear under the right parent on `/admin/organization` |
| 3 | members register; HR approves (`/admin/dashboard`) | approved count matches the unit's list |
| 4 | `pcg:personnel-sync --map-units=FILE` → read → `--apply` | reconcile: "Approved accounts with no personnel record" = 0 |
| 5 | `pcg:rank-sync` → read → `--apply` | reconcile: "Account or SOI rank differs" = 0 |
| 6 | `/admin/unit-check`: fix sign-up unit or assignment per person | reconcile: "Sign-up unit differs" reviewed |
| 7 | leave balance CSV per unit (preview, then import) | credits page totals match the unit's sheet |
| 8 | `php artisan pcg:reconcile --details --fail-on-error` | exit code 0 (no error-level differences) |
| 9 | `php artisan pcg:row-counts > after.json`; compare with before | only the expected tables grew |
| 10 | Sign-off: unit HR confirms a sample of 10 records against paper (name, serial, rank, unit, date entered) | sample matches |

## 4. Reconciliation report (`pcg:reconcile`)

`php artisan pcg:reconcile [--details] [--json] [--fail-on-error]` (`App\Support\Reconciliation`).
It is read-only, prints counts, and lists serial numbers (no names) only with `--details`.

| Check | Level | Fixed with |
|---|---|---|
| Serial numbers held by more than one approved account | error | keep one account (HR decides) |
| Serial numbers with more than one personnel record | error | merge by hand |
| Approved accounts with no personnel record | error | `pcg:personnel-sync` |
| Personnel records with no approved account | info | expected until people register |
| Active personnel with no current assignment | warning | record an assignment |
| Personnel with more than one current assignment | error | end the wrong one with a transfer |
| Current assignments to a missing or inactive unit | error / warning | import the unit, or transfer |
| Account or SOI rank differs from the master | warning | `pcg:rank-sync` |
| Personnel records with no rank | warning | a promotion entry with the order |
| Sign-up unit differs from the current assignment | warning | `/admin/unit-check` |
| Retired or separated without a separation record, or the reverse | warning / error | record or reverse the separation |
| SOI, required-document or 201 rows whose serial has no account | warning | correct the serial (`pcg:rename-person` or the account) |

Keep the before and after reports (JSON) with the migration record for each command. They hold serial
numbers only when `--details` is used; store them like other HR records.

## 5. Loading other PCG commands later

The tree and scope already support every command (`org_units`, `OrgScope`). For each new command:
import its units (step 2) under the PCG root, create its HR admin with that command as scope
(`/admin/accounts`), then run steps 3–10 for its people. Reports, exports and the API follow the scope.

## 6. Rollback

* Before step 4: nothing to undo (units are insert-only and can be made inactive).
* After an apply that went wrong: restore the backup taken in step 0 (`deploy/README.md`, restore), then
  repeat from step 1. Do not delete rows by hand.
* Uploads: `pcg:move-uploads` never deletes the originals; `pcg:files verify` checks every encrypted file.
