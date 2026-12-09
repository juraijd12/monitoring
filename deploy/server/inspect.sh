#!/usr/bin/env bash
# AIYU Whiteboard - Phase 1 server inspection. READ-ONLY: changes nothing.
# Prints no passwords, keys or .env values (lines that may hold secrets are redacted).
# Run as root: sudo bash inspect.sh

redact() { sed -E 's/(-p|--password=|password[=:] *|PASSWORD[=:] *|IDENTIFIED BY *)[^ ]+/\1[REDACTED]/g'; }
h() { printf '\n===== %s =====\n' "$1"; }

h "1. OS, disk, RAM"
lsb_release -ds 2>/dev/null || grep PRETTY_NAME /etc/os-release
uname -r; nproc | sed 's/^/CPUs: /'
free -m | head -2
df -h / /var /var/www 2>/dev/null | awk '!seen[$0]++'
uptime

h "2. Nginx"
nginx -v 2>&1; systemctl is-active nginx
echo "--- sites-enabled:"; ls -l /etc/nginx/sites-enabled/ 2>/dev/null
echo "--- conf.d:"; ls -l /etc/nginx/conf.d/ 2>/dev/null
for f in /etc/nginx/sites-enabled/* /etc/nginx/conf.d/*.conf; do
  [ -e "$f" ] || continue
  echo "--- $f"
  grep -nE '^\s*(listen|server_name|root|fastcgi_pass|ssl_certificate|ssl_certificate_key|return|include|client_max_body_size|set_real_ip_from|real_ip_header)\b' "$f" | sed -E 's/\s+/ /g'
done
echo "--- default_server / catch-all:"; grep -rn 'default_server' /etc/nginx/sites-enabled/ /etc/nginx/conf.d/ 2>/dev/null
echo "--- nginx -t:"; nginx -t 2>&1 | tail -2

h "3. PHP"
php -v | head -1
ls -d /etc/php/*/ 2>/dev/null
systemctl list-units --type=service --no-legend 'php*-fpm*' 2>/dev/null
for p in /etc/php/*/fpm/pool.d/*.conf; do
  [ -e "$p" ] || continue
  echo "--- pool $p"; grep -nE '^\s*(\[|user|group|listen|listen\.owner|listen\.group|pm|pm\.max_children)\b' "$p"
done
echo "--- CLI extensions:"; php -m | tr '\n' ' '; echo
for e in ctype dom fileinfo filter hash iconv json libxml mbstring openssl pcre session tokenizer pdo_mysql xml curl intl bcmath zip; do
  php -m | grep -qix "$e" || echo "MISSING (CLI): $e"
done
for v in /etc/php/*/fpm; do
  ver=$(basename "$(dirname "$v")")
  echo "--- FPM $ver missing (vs CLI): $(comm -13 <(php-fpm"$ver" -m 2>/dev/null | sort -u) <(php -m | sort -u) | tr '\n' ' ')"
done
echo "--- composer:"; (command -v composer && sudo -u www-data composer --version 2>/dev/null || composer --version 2>/dev/null) | head -2
echo "--- git: $(git --version 2>/dev/null)  node: $(node -v 2>/dev/null || echo none)  npm: $(npm -v 2>/dev/null || echo none)"

h "4. MySQL"
mysql --version
systemctl is-active mysql 2>/dev/null || systemctl is-active mariadb
echo "--- databases (names only):"
mysql -N -e "SHOW DATABASES" 2>&1 | redact
echo "--- accounts (user@host only, no passwords):"
mysql -N -e "SELECT CONCAT(user,'@',host) FROM mysql.user ORDER BY user" 2>&1 | redact
echo "--- charset/collation defaults:"
mysql -N -e "SELECT @@character_set_server, @@collation_server, @@bind_address" 2>&1

h "5. HTTPS / Cloudflare"
systemctl list-units --type=service --no-legend 2>/dev/null | grep -iE 'cloudflared|certbot' || echo "no cloudflared/certbot service unit"
command -v cloudflared && cloudflared --version 2>/dev/null
for c in /etc/cloudflared/config.yml /etc/cloudflared/config.yaml /root/.cloudflared/config.yml /home/*/.cloudflared/config.yml; do
  [ -e "$c" ] || continue
  echo "--- $c (hostname/service lines only)"; grep -nE '^\s*(-\s*)?(hostname|service|tunnel):' "$c" | sed -E 's/(tunnel:).*/\1 [id hidden]/'
done
echo "--- certbot certificates (names/expiry):"
certbot certificates 2>/dev/null | grep -E 'Certificate Name|Domains|Expiry' || echo "certbot not present or no certs"
ls /etc/ssl/cloudflare* /etc/nginx/ssl 2>/dev/null
echo "--- firewall:"; ufw status 2>/dev/null | head -15

h "6. Backups"
echo "--- root crontab (redacted):"; crontab -l 2>/dev/null | grep -v '^#' | grep -v '^\s*$' | redact
for u in $(ls /home); do
  echo "--- $u crontab (redacted):"; crontab -l -u "$u" 2>/dev/null | grep -v '^#' | grep -v '^\s*$' | redact
done
echo "--- /etc/cron.d and cron.daily:"; ls /etc/cron.d /etc/cron.daily 2>/dev/null
echo "--- systemd timers:"; systemctl list-timers --all --no-legend 2>/dev/null | awk '{print $(NF-1), $NF}' | grep -viE 'apt|motd|fstrim|logrotate|man-db|e2scrub|update-notifier|systemd|snap|fwupd|ua-|sysstat|dpkg'
echo "--- scripts mentioning mysqldump/backup:"
grep -rlsE 'mysqldump|mariadb-dump' /usr/local/bin /usr/local/sbin /opt /root /home/*/ /etc/cron* /var/www/*/scripts 2>/dev/null | grep -v node_modules | grep -v vendor | head -20
echo "--- backup directories:"
for d in /backups /var/backups/* /srv/backups /home/*/backups /mnt/* /media/*; do
  [ -d "$d" ] && { echo "$d: $(ls -1 "$d" 2>/dev/null | wc -l) entries, $(du -sh "$d" 2>/dev/null | cut -f1)"; ls -1t "$d" 2>/dev/null | head -3 | sed 's/^/   /'; }
done
echo "--- mounts:"; findmnt -rn -o TARGET,SOURCE,FSTYPE | grep -vE '^/(proc|sys|dev|run|snap)|tmpfs|cgroup|overlay|squashfs'

h "7. Workspace app and /var/www"
ls -la /var/www/
for d in /var/www/*/; do
  [ -f "$d/artisan" ] || continue
  echo "--- $d"; stat -c '%U:%G %a' "$d"
  (cd "$d" && sudo -u "$(stat -c %U "$d")" php artisan --version 2>/dev/null)
  [ -f "$d/.env" ] && echo ".env keys present: $(grep -oE '^(APP_ENV|APP_DEBUG|SESSION_COOKIE|SESSION_DRIVER|SESSION_DOMAIN|DB_DATABASE|CACHE_STORE|QUEUE_CONNECTION)=' "$d/.env" | tr -d '=' | tr '\n' ' ')"
  [ -f "$d/.env" ] && echo "APP_ENV value: $(grep -E '^APP_ENV=' "$d/.env" | cut -d= -f2)  APP_DEBUG value: $(grep -E '^APP_DEBUG=' "$d/.env" | cut -d= -f2)"
done
echo "--- queue workers / supervisor:"; systemctl list-units --type=service --no-legend 2>/dev/null | grep -iE 'supervisor|queue|horizon|reverb' || echo none
echo; echo "INSPECTION DONE"
