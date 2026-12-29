#!/bin/bash
# Keep nginx/php/mysql up for Swan Star. Never mass-kill websocket workers.

LOCK="/tmp/swanstar_api_guardian.lock"
exec 8>"$LOCK"
flock -n 8 || exit 0

LOG="/var/log/swanstar_api_guardian.log"
log() { echo "$(date '+%Y-%m-%d %H:%M:%S') swanstar-api-guardian: $1" >> "$LOG"; }

for svc in nginx php8.3-fpm mysql; do
    if ! systemctl is-active --quiet "$svc" 2>/dev/null; then
        log "restart $svc"
        systemctl restart "$svc" 2>/dev/null || true
    fi
done

for url in \
    "https://swanstarvoice.online/get_rooms.php?page=1"; do
    code=$(curl -sk -o /dev/null -w '%{http_code}' --max-time 12 "$url" 2>/dev/null || echo 000)
    if [ "$code" != "200" ]; then
        log "http_fail $url code=$code"
    fi
done
