#!/usr/bin/env bash
# AIYU Whiteboard - Phase 2: isolated server preparation.  Run as root.
#
# Adds ONLY new things; never edits Workspace files, database, users or backups:
#   /var/www/aiyu-whiteboard (+ .env with its own APP_KEY, DB password, cookie name)
#   MySQL database aiyu_whiteboard + user aiyu_whiteboard_user (that database only)
#   /etc/nginx/sites-available/aiyu-whiteboard (+ sites-enabled link), graceful reload
#   /usr/local/sbin/aiyu-whiteboard-backup + aiyu-whiteboard-backup.{service,timer}
# Safe to re-run: anything that already exists is left alone.
# Secrets are generated here and written straight into files; they are never printed.
set -Eeuo pipefail
umask 027

DOMAIN="whiteboard.aiyubuilders.com"
APP_DIR="/var/www/aiyu-whiteboard"
DEPLOY_USER="aiyu-admin"
WEB_GROUP="www-data"
DB_NAME="aiyu_whiteboard"
DB_USER="aiyu_whiteboard_user"
FPM_SOCK="/run/php/php8.5-fpm.sock"
VHOST="/etc/nginx/sites-available/aiyu-whiteboard"
BACKUP_BIN="/usr/local/sbin/aiyu-whiteboard-backup"
BACKUP_DIR="/srv/aiyu-data/aiyu-whiteboard-backups"
TS="$(date +%Y%m%d-%H%M%S)"
SNAP="/root/aiyu-whiteboard-prep-$TS"

h() { printf '\n===== %s =====\n' "$1"; }
ok() { printf 'OK   %s\n' "$1"; }
skip() { printf 'SKIP %s\n' "$1"; }
die() { printf 'STOP %s\n' "$1"; exit 1; }

[ "$(id -u)" -eq 0 ] || die "run as root"

# Files that belong to Workspace / shared services. Fingerprinted before and after.
WATCH=(
  /etc/nginx/nginx.conf
  /etc/nginx/sites-available/aiyu-workspace
  /etc/nginx/sites-available/aiyu-api
  /etc/nginx/sites-available/default
  /etc/php/8.5/fpm/pool.d/www.conf
  /etc/php/8.5/fpm/php.ini
  /etc/systemd/system/aiyu-workspace-backup.service
  /etc/systemd/system/aiyu-workspace-backup.timer
  /usr/local/sbin/aiyu-workspace-backup
  /etc/cloudflared/token
  /var/www/operations-workspace/.env
)
fingerprint() {
  for f in "${WATCH[@]}"; do [ -e "$f" ] && sha256sum "$f"; done
  ls -l /etc/nginx/sites-enabled/ | grep -v aiyu-whiteboard | awk '{print $NF, $(NF-2)}' | sort
  mysql -N -e "SHOW GRANTS FOR 'aiyu_app'@'localhost'"
  mysql -N -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='aiyu_workspace'"
}
ws_health() { curl -s -o /dev/null -w '%{http_code}' -H 'Host: workspace.aiyubuilders.com' http://127.0.0.1/up; }

h "0. Pre-checks and snapshot"
nginx -t >/dev/null 2>&1 || die "nginx -t already failing before any change; not touching anything"
systemctl is-active --quiet "php8.5-fpm" || die "php8.5-fpm not running"
[ -S "$FPM_SOCK" ] || die "missing $FPM_SOCK"
mysql -N -e "SELECT 1" >/dev/null || die "cannot reach MySQL as root via socket"
id "$DEPLOY_USER" >/dev/null && getent group "$WEB_GROUP" >/dev/null || die "missing user/group"
[ -d /srv/aiyu-data ] || die "/srv/aiyu-data not mounted"
mkdir -p -m 700 "$SNAP"
cp -a /etc/nginx/sites-available /etc/nginx/sites-enabled /etc/nginx/nginx.conf "$SNAP/"
fingerprint > "$SNAP/workspace-before.txt"
WS_BEFORE="$(ws_health)"
ok "config snapshot in $SNAP (Workspace /up = $WS_BEFORE)"

h "1. Application directory"
if [ -d "$APP_DIR" ]; then skip "$APP_DIR exists"; else
  install -d -m 2750 -o "$DEPLOY_USER" -g "$WEB_GROUP" "$APP_DIR"; ok "created $APP_DIR"; fi
stat -c '%n %U:%G %a' "$APP_DIR"

h "2. Database and restricted user"
mysql -e "CREATE DATABASE IF NOT EXISTS \`$DB_NAME\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
ok "database $DB_NAME present"
USER_EXISTS="$(mysql -N -e "SELECT COUNT(*) FROM mysql.user WHERE user='$DB_USER' AND host='localhost'")"
ENV_FILE="$APP_DIR/.env"
if [ "$USER_EXISTS" = "0" ]; then
  [ -e "$ENV_FILE" ] && die "$ENV_FILE exists but MySQL user missing; resolve by hand"
  DB_PASS="$(openssl rand -base64 48 | tr -dc 'A-Za-z0-9' | cut -c1-32)"
  mysql <<SQL
CREATE USER '$DB_USER'@'localhost' IDENTIFIED BY '$DB_PASS';
GRANT ALL PRIVILEGES ON \`$DB_NAME\`.* TO '$DB_USER'@'localhost';
SQL
  ok "user $DB_USER created (password written only to .env)"
else
  skip "user $DB_USER exists"
  [ -e "$ENV_FILE" ] || die "MySQL user exists but no $ENV_FILE; resolve by hand"
fi

h "3. Laravel environment (.env)"
if [ -e "$ENV_FILE" ]; then skip "$ENV_FILE exists (not overwritten)"; else
  APP_KEY="base64:$(openssl rand -base64 32)"
  cat > "$ENV_FILE" <<ENV
APP_NAME="AIYU Whiteboard"
APP_ENV=production
APP_KEY=$APP_KEY
APP_DEBUG=false
APP_URL=https://$DOMAIN
APP_TIMEZONE=Asia/Manila
APP_LOCALE=en
APP_FALLBACK_LOCALE=en
APP_FAKER_LOCALE=en_US
APP_MAINTENANCE_DRIVER=file

BCRYPT_ROUNDS=12

LOG_CHANNEL=daily
LOG_DAILY_DAYS=14
LOG_DEPRECATIONS_CHANNEL=null
LOG_LEVEL=warning

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=$DB_NAME
DB_USERNAME=$DB_USER
DB_PASSWORD=$DB_PASS

SESSION_DRIVER=database
SESSION_LIFETIME=120
SESSION_ENCRYPT=false
SESSION_PATH=/
SESSION_DOMAIN=null
SESSION_COOKIE=aiyu_whiteboard_session
SESSION_SECURE_COOKIE=true
SESSION_SAME_SITE=lax

BROADCAST_CONNECTION=log
FILESYSTEM_DISK=local
QUEUE_CONNECTION=sync
CACHE_STORE=database
CACHE_PREFIX=aiyu_whiteboard_

MAIL_MAILER=log
MAIL_FROM_ADDRESS="no-reply@aiyubuilders.com"
MAIL_FROM_NAME="\${APP_NAME}"

VITE_APP_NAME="\${APP_NAME}"
ENV
  chown "$DEPLOY_USER:$WEB_GROUP" "$ENV_FILE"; chmod 640 "$ENV_FILE"
  ok "wrote $ENV_FILE (own APP_KEY, DB password, cookie aiyu_whiteboard_session)"
fi
unset DB_PASS APP_KEY
stat -c '%n %U:%G %a' "$ENV_FILE"

h "4. Nginx virtual host"
if [ -e "$VHOST" ]; then skip "$VHOST exists (not overwritten)"; else
  cat > "$VHOST" <<'NGINX'
# AIYU Whiteboard. Reached through the Cloudflare tunnel (cloudflared -> 127.0.0.1:80).
server {
    listen 80;
    listen [::]:80;
    server_name whiteboard.aiyubuilders.com;

    root /var/www/aiyu-whiteboard/public;
    index index.php;
    charset utf-8;
    client_max_body_size 10M;

    add_header X-Frame-Options "SAMEORIGIN" always;
    add_header X-Content-Type-Options "nosniff" always;
    add_header Referrer-Policy "strict-origin-when-cross-origin" always;

    access_log /var/log/nginx/aiyu-whiteboard.access.log;
    error_log /var/log/nginx/aiyu-whiteboard.error.log;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location = /favicon.ico { access_log off; log_not_found off; }
    location = /robots.txt  { access_log off; log_not_found off; }

    location /build/ {
        expires 1y;
        add_header Cache-Control "public, immutable";
        try_files $uri =404;
    }

    location ~ /\.(?!well-known).* { deny all; }
    location ~* \.(env|log|sql|sqlite|bak)$ { deny all; }

    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.5-fpm.sock;
        fastcgi_hide_header X-Powered-By;
    }
}
NGINX
  chmod 644 "$VHOST"; ok "wrote $VHOST"
fi
[ -L /etc/nginx/sites-enabled/aiyu-whiteboard ] || ln -s "$VHOST" /etc/nginx/sites-enabled/aiyu-whiteboard
if nginx -t 2>&1; then
  systemctl reload nginx; ok "nginx -t passed; graceful reload done"
else
  rm -f /etc/nginx/sites-enabled/aiyu-whiteboard
  die "nginx -t failed; whiteboard link removed, nginx NOT reloaded, Workspace untouched"
fi

h "5. Backup (separate script + timer; Workspace backup untouched)"
install -d -m 700 -o root -g root "$BACKUP_DIR"
if [ -e "$BACKUP_BIN" ]; then skip "$BACKUP_BIN exists"; else
  cat > "$BACKUP_BIN" <<'BACKUP'
#!/usr/bin/env bash
# AIYU Whiteboard daily backup: database dump + application (incl. .env), kept 30 days.
set -Eeuo pipefail
umask 077
APP_DIR="/var/www/aiyu-whiteboard"
BACKUP_DIR="/srv/aiyu-data/aiyu-whiteboard-backups"
DB_NAME="aiyu_whiteboard"
KEEP_DAYS=30
TIMESTAMP="$(date +%Y-%m-%d_%H-%M-%S)"
TEMP_DIR="$(mktemp -d "$BACKUP_DIR/.backup-tmp.XXXXXX")"
trap 'rm -rf "$TEMP_DIR"' EXIT

# root authenticates to MySQL over the local socket; no password file needed.
mysqldump --single-transaction --quick --no-tablespaces --routines "$DB_NAME" | gzip -c > "$TEMP_DIR/database.sql.gz"
gzip -t "$TEMP_DIR/database.sql.gz"
tar -czf "$TEMP_DIR/application.tar.gz" -C "$(dirname "$APP_DIR")" \
    --exclude='aiyu-whiteboard/.git' --exclude='aiyu-whiteboard/vendor' \
    --exclude='aiyu-whiteboard/node_modules' --exclude='aiyu-whiteboard/storage/logs' \
    --exclude='aiyu-whiteboard/storage/framework' \
    aiyu-whiteboard
tar -tzf "$TEMP_DIR/application.tar.gz" > /dev/null
mv "$TEMP_DIR/database.sql.gz" "$BACKUP_DIR/database-$TIMESTAMP.sql.gz"
mv "$TEMP_DIR/application.tar.gz" "$BACKUP_DIR/application-$TIMESTAMP.tar.gz"

# Retention applies ONLY to this app's own backup folder.
find "$BACKUP_DIR" -maxdepth 1 -type f \( -name 'database-*.sql.gz' -o -name 'application-*.tar.gz' \) -mtime +"$KEEP_DAYS" -delete
echo "Whiteboard backup completed: $TIMESTAMP"
BACKUP
  chown root:root "$BACKUP_BIN"; chmod 700 "$BACKUP_BIN"; ok "wrote $BACKUP_BIN"
fi
if [ ! -e /etc/systemd/system/aiyu-whiteboard-backup.service ]; then
  cat > /etc/systemd/system/aiyu-whiteboard-backup.service <<'UNIT'
[Unit]
Description=AIYU Whiteboard Database and Application Backup
After=mysql.service
Requires=mysql.service

[Service]
Type=oneshot
User=root
Group=root
Nice=10
ExecStart=/usr/local/sbin/aiyu-whiteboard-backup
UNIT
  cat > /etc/systemd/system/aiyu-whiteboard-backup.timer <<'UNIT'
[Unit]
Description=Run AIYU Whiteboard Backup Daily

[Timer]
OnCalendar=*-*-* 16:30:00
Persistent=true
Unit=aiyu-whiteboard-backup.service

[Install]
WantedBy=timers.target
UNIT
  chmod 644 /etc/systemd/system/aiyu-whiteboard-backup.{service,timer}
  systemctl daemon-reload
  systemctl enable --now aiyu-whiteboard-backup.timer >/dev/null 2>&1
  ok "backup timer enabled (daily 16:30, after Workspace's 16:00)"
else
  skip "backup units exist"
fi
systemctl start aiyu-whiteboard-backup.service && ok "test backup ran: $(journalctl -u aiyu-whiteboard-backup.service -n 1 -o cat --no-pager)"
ls -l "$BACKUP_DIR" | tail -n +2 | awk '{print "   ", $5, $NF}'

h "6. Verification"
echo "--- PHP-FPM serves the new vhost and reaches the new DB (temporary probe, removed after):"
PROBE_DIR="$APP_DIR/public"; MADE_PUBLIC=0
[ -d "$PROBE_DIR" ] || { install -d -m 2750 -o "$DEPLOY_USER" -g "$WEB_GROUP" "$PROBE_DIR"; MADE_PUBLIC=1; }
PROBE="$PROBE_DIR/wb-probe-$TS.php"
cat > "$PROBE" <<'PHP'
<?php
$env = [];
foreach (file(__DIR__.'/../.env', FILE_IGNORE_NEW_LINES) as $l) {
    if (preg_match('/^(DB_[A-Z]+)=(.*)$/', $l, $m)) { $env[$m[1]] = $m[2]; }
}
$out = ['php' => PHP_VERSION, 'sapi' => PHP_SAPI, 'user' => posix_getpwuid(posix_geteuid())['name']];
$missing = array_values(array_filter(['ctype','dom','fileinfo','filter','hash','iconv','json','mbstring','openssl','pcre','pdo_mysql','session','tokenizer','xml','curl','intl','bcmath','zip'], fn ($e) => ! extension_loaded($e)));
$out['missing_ext'] = $missing ?: 'none';
try {
    $pdo = new PDO("mysql:host={$env['DB_HOST']};port={$env['DB_PORT']};dbname={$env['DB_DATABASE']}", $env['DB_USERNAME'], $env['DB_PASSWORD']);
    $out['db'] = 'connected to '.$pdo->query('SELECT DATABASE()')->fetchColumn();
    $out['visible_dbs'] = implode(',', $pdo->query('SHOW DATABASES')->fetchAll(PDO::FETCH_COLUMN));
    try { $pdo->query('SELECT 1 FROM aiyu_workspace.users LIMIT 1'); $out['workspace_access'] = 'ALLOWED (BAD)'; }
    catch (PDOException $e) { $out['workspace_access'] = 'denied (good)'; }
} catch (PDOException $e) { $out['db'] = 'FAILED: '.$e->getCode(); }
header('Content-Type: text/plain');
foreach ($out as $k => $v) { echo "$k: $v\n"; }
PHP
chown "$DEPLOY_USER:$WEB_GROUP" "$PROBE"; chmod 640 "$PROBE"
curl -s -H "Host: $DOMAIN" "http://127.0.0.1/$(basename "$PROBE")" | sed 's/^/    /'
rm -f "$PROBE"; [ "$MADE_PUBLIC" = 1 ] && rmdir "$PROBE_DIR"
echo "    (probe removed)"

echo "--- routing is independent:"
echo "    whiteboard host, .env blocked:   $(curl -s -o /dev/null -w '%{http_code}' -H "Host: $DOMAIN" http://127.0.0.1/.env)"
echo "    whiteboard host serves its own root (no app yet => 404): $(curl -s -o /dev/null -w '%{http_code}' -H "Host: $DOMAIN" http://127.0.0.1/up)"
echo "    workspace host /up:              $(ws_health)  (before: $WS_BEFORE)"
echo "    LAN IP /up (workspace):          $(curl -s -o /dev/null -w '%{http_code}' http://192.168.254.200/up)"

echo "--- restricted user grants:"
mysql -N -e "SHOW GRANTS FOR '$DB_USER'@'localhost'" | sed -E 's/IDENTIFIED BY.*//; s/^/    /'

echo "--- Workspace files, grants and tables unchanged:"
fingerprint > "$SNAP/workspace-after.txt"
if diff -q "$SNAP/workspace-before.txt" "$SNAP/workspace-after.txt" >/dev/null; then
  echo "    IDENTICAL (sha256 of ${#WATCH[@]} files, enabled sites, aiyu_app grants, table count)"
else
  echo "    DIFFERENCE FOUND:"; diff "$SNAP/workspace-before.txt" "$SNAP/workspace-after.txt" | grep -v PASSWORD | sed 's/^/    /'
fi
systemctl is-active --quiet php8.5-fpm nginx mysql cloudflared && echo "    services php8.5-fpm nginx mysql cloudflared: active"
echo; echo "PREPARE DONE"
