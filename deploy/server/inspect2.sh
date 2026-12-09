#!/usr/bin/env bash
# AIYU Whiteboard - Phase 1b inspection (backups, tunnel, workspace vhost). READ-ONLY.
redact() { sed -E 's/(-p|--password=|password[=:] *|PASSWORD[=:] *|IDENTIFIED BY *|--token[= ] *|TUNNEL_TOKEN=)[^ "]+/\1[REDACTED]/g'; }
h() { printf '\n===== %s =====\n' "$1"; }

h "Backup timer + service"
systemctl cat aiyu-workspace-backup.timer 2>/dev/null | grep -vE '^\s*#|^\s*$'
systemctl cat aiyu-workspace-backup.service 2>/dev/null | grep -vE '^\s*#|^\s*$' | redact
systemctl list-timers aiyu-workspace-backup.timer --no-legend 2>/dev/null
echo "--- last run:"; journalctl -u aiyu-workspace-backup.service -n 8 --no-pager -o cat 2>/dev/null | redact

h "Backup script /usr/local/sbin/aiyu-workspace-backup (redacted)"
stat -c '%U:%G %a %s bytes' /usr/local/sbin/aiyu-workspace-backup
grep -vE '^\s*#|^\s*$' /usr/local/sbin/aiyu-workspace-backup | redact

h "/srv/aiyu-data"
df -h /srv/aiyu-data
ls -la /srv/aiyu-data
for d in /srv/aiyu-data/*/; do echo "$d: $(du -sh "$d" 2>/dev/null | cut -f1)"; ls -1t "$d" 2>/dev/null | head -4 | sed 's/^/   /'; done

h "Cloudflare tunnel"
systemctl cat cloudflared.service 2>/dev/null | grep -E 'ExecStart|EnvironmentFile' | redact
ls -la /etc/cloudflared 2>/dev/null
journalctl -u cloudflared -n 200 --no-pager -o cat 2>/dev/null | grep -oE 'Updated to new configuration config=.{0,600}' | tail -1 | redact

h "Workspace vhost (structure only)"
grep -nE '^\s*(server|location|listen|server_name|root|index|add_header|fastcgi_param|try_files|deny|allow|error_page|access_log|error_log)\b' /etc/nginx/sites-available/aiyu-workspace | sed -E 's/\s+/ /g'
echo "--- snippets used:"; ls /etc/nginx/snippets/
echo "--- sites-available:"; ls -l /etc/nginx/sites-available/
echo "--- nginx.conf real_ip:"; grep -rn 'real_ip\|set_real_ip_from' /etc/nginx/nginx.conf /etc/nginx/conf.d /etc/nginx/snippets 2>/dev/null

h "Workspace scheduler / workers"
grep -vE '^\s*#|^\s*$' /etc/cron.d/php
systemctl list-units --type=service --all --no-legend 2>/dev/null | grep -iE 'aiyu|workspace|laravel'
ls /etc/systemd/system | grep -iE 'aiyu|workspace|laravel'

h "MySQL: aiyu_app grants (no passwords)"
mysql -N -e "SHOW GRANTS FOR 'aiyu_app'@'localhost'" 2>&1 | redact
ls -la /root/.my.cnf /etc/mysql/debian.cnf 2>/dev/null | awk '{print $1, $3, $4, $NF}'
echo; echo "INSPECTION 2 DONE"
