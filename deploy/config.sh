# shellcheck shell=bash
# MEPCOM HRMIS on Hermes - every name this kit creates, in one place.
# Sourced by the other scripts. Each name is unique to this app so nothing
# here can collide with AFPC, BioVerify or the existing /srv/pcg-core app.
# BASE can be overridden for tests only.
#
# INSTANCE=live (default) is the production site. INSTANCE=staging is a second,
# fully separate copy for testing releases first (TOR V5 IV, separate
# environments): its own folder, account, database, PHP-FPM pool, nginx site,
# port, Tailscale node, keys and backups, and sample data only (never a copy of
# the real database). Every script takes it the same way:
#     sudo INSTANCE=staging bash ~/mepcom-hrmis-deploy/server-setup.sh

INSTANCE="${INSTANCE:-live}"
case "$INSTANCE" in
    live)    SUFFIX="";         ZONE_SUFFIX="";         DEFAULT_PORT=8010; APP_USER=mepcom;    DB_MAX_CONNECTIONS=20 ;;
    staging) SUFFIX="-staging"; ZONE_SUFFIX="_staging"; DEFAULT_PORT=8011; APP_USER=mepcomstg; DB_MAX_CONNECTIONS=10 ;;
    *) echo "INSTANCE must be live or staging (got '$INSTANCE')" >&2; exit 1 ;;
esac

APP="mepcom-hrmis${SUFFIX}"
BASE="${BASE:-/srv/${APP}}"
# APP_USER (above) owns the PHP-FPM pool; no login shell
DEPLOY_USER="${DEPLOY_USER:-coastguard-admin}"
DB_NAME="mepcom_hrmis${ZONE_SUFFIX}"
DB_USER="mepcom_hrmis${ZONE_SUFFIX}"
# DB_MAX_CONNECTIONS (above): this app can never use up MariaDB for the others
PORT="${PORT:-$DEFAULT_PORT}"        # 127.0.0.1 only; checked to be free before use
FPM_POOL="${APP}"
FPM_SOCK="/run/php-fpm/${APP}.sock"
NGINX_CONF="/etc/nginx/conf.d/${APP}.conf"
NGINX_ZONE="mepcom_hrmis${ZONE_SUFFIX}"   # nginx limit zones are global: one name per instance
FPM_CONF="/etc/php-fpm.d/${APP}.conf"
SUDOERS="/etc/sudoers.d/${APP}-deploy"
TS_NAME="tailscale-mepcom${SUFFIX}"
TS_UNIT="tailscaled-mepcom${SUFFIX}.service"
TS_SOCK="/run/${TS_NAME}/tailscaled.sock"
TS_HOSTNAME="${APP}"
CRON_FILE="/etc/cron.d/${APP}-backup"
SNAP_DIR="/var/tmp/${APP}-snapshots"
KIT_DIR="/home/${DEPLOY_USER}/mepcom-hrmis-deploy"   # one copy of the kit serves both instances
MARKER="managed-by: mepcom-hrmis deploy kit"   # on the first line of every file we install
# prefix for commands this kit prints or schedules ("" for live, so live stays as before)
INSTANCE_ENV=""; [[ "$INSTANCE" == "live" ]] || INSTANCE_ENV="INSTANCE=$INSTANCE "

# PHP extensions PCG_CORE needs (checked, never installed by this kit).
REQUIRED_EXT=(pdo_mysql mbstring openssl fileinfo gd intl zip curl xml tokenizer ctype)
