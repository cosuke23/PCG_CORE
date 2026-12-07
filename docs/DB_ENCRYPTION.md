# Database encryption at rest

TOR V5 asks for encryption of data at rest, with separate keys for production
and test. MEPCOM HRMIS already encrypts every uploaded file (AES-256-GCM,
`docs/FILE_ENCRYPTION.md`) and the admin second-step secrets (`APP_KEY`). This
page covers the **database tables**: MariaDB's InnoDB data-at-rest encryption
with the `file_key_management` plugin.

## What it protects, and what it does not

| Protects | Does not protect |
|---|---|
| A copy of the MariaDB data folder (`/var/lib/mysql`), a stolen or discarded disk, a VM snapshot: the HRMIS table files cannot be read without the key file | Anyone who can sign in to MariaDB or the app: the server decrypts for every query |
| Live and staging use different keys (2 and 3), so a staging key opens nothing in live | `mysqldump` backups: a dump is plain SQL. Backups stay protected by their own folder permissions and the off-site copy rules (`deploy/offsite/README.md`) |
| | Someone with root on the server: the key file is on the same machine (MariaDB needs it at start-up). Moving the keys to a key server (HashiCorp Vault / AWS KMS plugin) is a later step if PCG requires it |

## Keys

One key file, `/etc/mepcom-hrmis-dbkeys/keys.txt` (root:mysql, 0440), made by
`deploy/db-encryption.sh prepare` with `openssl rand -hex 32` (256-bit):

| Key id | Used by |
|---|---|
| 1 | MariaDB's default key (the plugin needs it; used only by tables that ask for no key) |
| 2 | live HRMIS (`mepcom_hrmis`), `PCG_DB_ENCRYPTION_KEY_ID=2` |
| 3 | staging (`mepcom_hrmis_staging`), `PCG_DB_ENCRYPTION_KEY_ID=3` |

`prepare` adds only missing ids and never changes an existing key: a changed
key makes its tables unreadable. **Keep a copy of the key file off the server**
(password manager or sealed USB, like the file encryption keys). Without it the
encrypted tables cannot be read, and a restore of the data folder is useless.
A `mysqldump` backup can always be restored into a server without the key.

## Turning it on (a shared change)

Loading the plugin needs a MariaDB restart. MariaDB on Hermes is shared with
AFPC, BioVerify and pcg-core, so the restart is the **server owner's decision**,
in a maintenance window, after a backup. Until then nothing changes.

1. Status, read-only: `sudo bash ~/mepcom-hrmis-deploy/db-encryption.sh`
2. Key file and setting, no restart: `sudo bash ~/mepcom-hrmis-deploy/db-encryption.sh prepare`
   (writes `/etc/my.cnf.d/90-mepcom-hrmis-encryption.cnf`; refuses if another key plugin is configured).
3. Server owner, in the window: backup, `sudo systemctl restart mariadb`, status again
   (plugin loaded), `sudo bash ~/mepcom-hrmis-deploy/verify.sh` (the other apps still answer).
4. In each app folder: add `PCG_DB_ENCRYPTION_KEY_ID=2` (live) or `3` (staging) to
   `shared/.env`, `php artisan config:cache`, then
   `php artisan pcg:db-encryption apply` (dry run), and `... apply --apply`.
   Each table is rebuilt (`ALTER TABLE ... ENCRYPTED=YES ENCRYPTION_KEY_ID=n`) and locked
   while that runs: seconds for most tables, longer for `admin_audit_logs`. Run it off-hours.

After that, every release runs `pcg:db-encryption apply --apply --if-enabled`
after migrations, so new tables are encrypted too, and `pcg:check` warns while
any table is not encrypted with the instance's key.
Other apps' databases are never altered: only the connected HRMIS database is.

## Undo

Before the restart: `sudo rm /etc/my.cnf.d/90-mepcom-hrmis-encryption.cnf`.
After tables are encrypted: `ALTER TABLE t ENCRYPTED=NO` per table while the plugin
is still loaded (there is no command for it on purpose), then remove the setting
and restart. Never remove the key file while any table still uses it.

## Checked

On a MariaDB 10.11 dev server (2026-12-07): `prepare`, restart, `apply --apply` on
`pcg_core_dev`, 82 of 82 tables reported encrypted with key 2, `pcg:check` shows 0 left, the site
answers as before, and a member's email address is no longer found in `users.ibd`
(it is found in the same file of an unencrypted copy).
