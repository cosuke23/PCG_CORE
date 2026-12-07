#!/usr/bin/env bash
# managed-by: mepcom-hrmis deploy kit
# Database encryption at rest for MEPCOM HRMIS (docs/DB_ENCRYPTION.md).
#     sudo bash ~/mepcom-hrmis-deploy/db-encryption.sh            # status, read-only
#     sudo bash ~/mepcom-hrmis-deploy/db-encryption.sh prepare    # key file + MariaDB setting, NO restart
#
# MariaDB keeps its encryption keys in one key file read at start-up by the
# file_key_management plugin. Key ids:
#     1 = MariaDB's default key (required by the plugin; used by tables that ask for none)
#     2 = live HRMIS database (mepcom_hrmis)
#     3 = staging database   (mepcom_hrmis_staging)
# so live and staging never share a key. "prepare" adds only the ids that are
# missing and never changes an existing key (a changed key makes its tables
# unreadable). It never restarts MariaDB: loading the plugin needs a restart of
# the MariaDB server that AFPC, BioVerify and pcg-core also use, which is a
# shared change for the server owner, in a maintenance window, after a backup.
# Until then nothing is encrypted and every app keeps working as before.
# Tables are encrypted afterwards by the app (php artisan pcg:db-encryption).
set -Eeuo pipefail
HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
. "$HERE/config.sh"; . "$HERE/lib.sh"
[[ $EUID -eq 0 ]] || die "run with sudo"

KEY_DIR="${DB_KEY_DIR:-/etc/mepcom-hrmis-dbkeys}"
KEY_FILE="$KEY_DIR/keys.txt"
if [[ -n "${DB_CNF_DIR:-}" ]]; then CNF_DIR="$DB_CNF_DIR"
elif [[ -d /etc/my.cnf.d ]]; then CNF_DIR=/etc/my.cnf.d                 # Rocky / RHEL
elif [[ -d /etc/mysql/mariadb.conf.d ]]; then CNF_DIR=/etc/mysql/mariadb.conf.d   # Debian / Ubuntu
else die "MariaDB configuration folder not found (set DB_CNF_DIR)"; fi
CNF="$CNF_DIR/90-mepcom-hrmis-encryption.cnf"
WANT_IDS=(1 2 3)

sql() { mysql -N -B -e "$1" 2>/dev/null; }

status() {
    say "Database encryption at rest - status (read-only)"
    have mysql || die "mysql client not found"
    ok "MariaDB $(sql 'select version()' || echo '?')"
    local plugin; plugin="$(sql "select plugin_status from information_schema.plugins where plugin_name='file_key_management'" || true)"
    if [[ "$plugin" == "ACTIVE" ]]; then ok "key plugin file_key_management is loaded"
    else warn "key plugin not loaded (needs 'prepare' and a MariaDB restart approved by the server owner)"; fi
    other="$(sql "select plugin_name from information_schema.plugins where plugin_type='ENCRYPTION' and plugin_name<>'file_key_management'" || true)"
    [[ -n "$other" ]] && warn "another key plugin is loaded: $other (do not run prepare; ask the server owner)"
    if [[ -f "$KEY_FILE" ]]; then
        ok "key file $KEY_FILE ($(stat -c '%a %U:%G' "$KEY_FILE")), key ids: $(cut -d';' -f1 "$KEY_FILE" | grep -E '^[0-9]+$' | paste -sd' ')"
    else warn "no key file yet ($KEY_FILE)"; fi
    if ours "$CNF"; then ok "setting $CNF present"; else warn "no setting file yet ($CNF)"; fi
    for db in mepcom_hrmis mepcom_hrmis_staging; do
        [[ -n "$(sql "select schema_name from information_schema.schemata where schema_name='$db'")" ]] || continue
        total="$(sql "select count(*) from information_schema.tables where table_schema='$db' and table_type='BASE TABLE' and engine='InnoDB'")"
        enc="$(sql "select count(*) from information_schema.tables where table_schema='$db' and table_type='BASE TABLE' and engine='InnoDB' and lower(create_options) like '%encrypted=%yes%'")"
        ok "$db: $enc of $total InnoDB tables encrypted"
    done
}

prepare() {
    say "Database encryption at rest - prepare (no restart)"
    have mysql || die "mysql client not found"
    have openssl || die "openssl not found"
    local other; other="$(sql "select plugin_name from information_schema.plugins where plugin_type='ENCRYPTION' and plugin_name<>'file_key_management'" || true)"
    [[ -z "$other" ]] || die "another key plugin is loaded ($other); this is the server owner's decision"
    if [[ -e "$CNF" ]] && ! ours "$CNF"; then die "$CNF exists and was not made by this kit"; fi
    if grep -rqs '^[[:space:]]*plugin[_-]load[_-]add[[:space:]]*=.*file_key_management' "$CNF_DIR" /etc/my.cnf 2>/dev/null \
        && ! grep -qs 'file_key_management' "$CNF"; then
        die "file_key_management is already configured elsewhere; ask the server owner"
    fi
    mysql_group="$(getent group mysql >/dev/null && echo mysql || echo root)"

    stamp="$(date +%Y%m%d-%H%M%S)"
    install -d -m 0750 -o root -g "$mysql_group" "$KEY_DIR"
    [[ -f "$KEY_FILE" ]] || install -m 0440 -o root -g "$mysql_group" /dev/null "$KEY_FILE"
    local added=0 id
    for id in "${WANT_IDS[@]}"; do
        if grep -qE "^${id};" "$KEY_FILE"; then ok "key $id kept as it is"; continue; fi
        chmod 0640 "$KEY_FILE"
        printf '%s;%s\n' "$id" "$(openssl rand -hex 32)" >>"$KEY_FILE"
        chmod 0440 "$KEY_FILE"
        added=$((added + 1)); ok "key $id added"
    done
    restorecon -R "$KEY_DIR" 2>/dev/null || true
    if (( added > 0 )); then
        keep="/root/mepcom-hrmis-dbkeys-$stamp"
        install -d -m 0700 "$keep"; cp -p "$KEY_FILE" "$keep/"
        warn "copy of the key file in $keep: store it OFF this server too (password manager / sealed USB)."
        warn "Without this file the encrypted tables AND their backups can never be read again."
    fi

    tmp="$(mktemp)"
    cat >"$tmp" <<EOF
# $MARKER
# Database encryption at rest (docs/DB_ENCRYPTION.md). Read at MariaDB start-up only.
# Loads the key plugin; tables are encrypted one by one by the HRMIS (ENCRYPTED=YES),
# other apps' tables are not changed by this file.
[mariadb]
plugin_load_add = file_key_management
file_key_management_filename = $KEY_FILE
EOF
    if cmp -s "$tmp" "$CNF"; then ok "$CNF unchanged"; rm -f "$tmp"
    else install -m 0644 "$tmp" "$CNF"; rm -f "$tmp"; restorecon "$CNF" 2>/dev/null || true; ok "$CNF written"; fi

    say "Next step: a shared change, for the server owner"
    cat <<EOF
  MariaDB reads this only when it starts. Restarting it briefly stops AFPC, BioVerify,
  pcg-core and MEPCOM HRMIS. Ask the server owner for a maintenance window, then:
      (a fresh backup: backup.sh as the deploy account, or check last night's)
      sudo systemctl restart mariadb
      sudo bash $HERE/db-encryption.sh       # plugin must show as loaded
      sudo bash $HERE/verify.sh              # the other apps must still answer
  Then in the app folder (live: key 2, staging: key 3):
      echo PCG_DB_ENCRYPTION_KEY_ID=2 >> $BASE/shared/.env && cd $BASE/current && php artisan config:cache
      php artisan pcg:db-encryption apply             # dry run
      php artisan pcg:db-encryption apply --apply     # tables are locked while each is rebuilt
  To undo before the restart: sudo rm $CNF (the key file can stay).
EOF
}

case "${1:-status}" in
    status) status ;;
    prepare) prepare ;;
    *) die "usage: db-encryption.sh [status|prepare]" ;;
esac
