#!/bin/bash
# Swan Star — keep APIs + sockets up. Never mass-kill workers.

LOCK="/tmp/swanstar_stability_guardian.lock"
exec 9>"$LOCK"
flock -n 9 || exit 0

LOG="/var/log/swanstar_stability.log"
log() { echo "$(date '+%Y-%m-%d %H:%M:%S') swanstar-guardian: $1" >> "$LOG"; }

PHP="/usr/bin/php8.3"
DIR="/var/www/swanstar/public"
export DB_HOST="${DB_HOST:-127.0.0.1}"
export DB_USER="${DB_USER:-swanstar}"
export DB_PASS="${DB_PASS:-}"
export DB_NAME="${DB_NAME:-swanstar_api}"
export APP_BASE_URL="${APP_BASE_URL:-https://swanstarvoice.online/}"

raise_nofile() {
    local pid="$1"
    [ -n "$pid" ] && [ -d "/proc/$pid" ] || return 0
    prlimit --pid "$pid" --nofile=1048576:1048576 >/dev/null 2>&1 || true
}

for svc in nginx php8.3-fpm redis-server; do
    if ! systemctl is-active --quiet "$svc" 2>/dev/null; then
        log "core was down, starting: $svc"
        systemctl start "$svc" 2>/dev/null || true
    fi
done

SERVICE="swanstar-websockets.service"
if systemctl is-enabled "$SERVICE" >/dev/null 2>&1; then
    if ! systemctl is-active --quiet "$SERVICE"; then
        log "websocket watchdog was stopped, starting (workers kept if already up)"
        systemctl start "$SERVICE" 2>/dev/null || true
    fi
fi

port_up() {
    python3 - "$1" <<'PY' 2>/dev/null
import socket, sys
p=int(sys.argv[1])
s=socket.socket(); s.settimeout(0.25)
try:
    s.connect(('127.0.0.1', p)); raise SystemExit(0)
except Exception:
    raise SystemExit(1)
finally:
    s.close()
PY
}

ensure_worker() {
    local file="$1"
    local port="$2"
    local envline="$3"
    local pid
    pid=$(pgrep -f "^${PHP} ${DIR}/${file}" 2>/dev/null | head -1)
    if [ -n "$pid" ]; then
        raise_nofile "$pid"
        if port_up "$port"; then
            return 0
        fi
        sleep 0.4
        if port_up "$port"; then
            return 0
        fi
        log "port $port dead, replacing $file pid=$pid"
        kill "$pid" 2>/dev/null || true
        sleep 0.3
    elif port_up "$port"; then
        return 0
    fi
    log "starting missing $file on $port"
    env $envline "$PHP" "$DIR/$file" >/dev/null 2>&1 &
    raise_nofile "$!"
}

ensure_worker "seat_websocket.php" 58083 "WS_PORT=58083"
ensure_worker "get_all_rooms_websocket.php" 58084 "ROOMS_WS_PORT=58084 APP_BASE_URL=https://swanstarvoice.online/"
ensure_worker "get_all_gifts_websocket.php" 58085 "GIFTS_WS_PORT=58085"
ensure_worker "user_search_websocket.php" 58087 "USER_SEARCH_WS_PORT=58087"
ensure_worker "User-to-User_Chat_websockets.php" 58088 "CHAT_WS_PORT=58088"
ensure_worker "posts_websocket.php" 58079 "POSTS_WS_PORT=58079"
ensure_worker "channel_websocket.php" 59094 "CHANNEL_WS_PORT=59094 APP_BASE_URL=https://swanstarvoice.online/"

for p in $(pgrep nginx) $(pgrep php-fpm); do
    raise_nofile "$p"
done

check_http() {
    local url="$1"
    local code
    code=$(curl -sk -o /dev/null -w '%{http_code}' --max-time 8 "$url" 2>/dev/null || echo 000)
    case "$code" in
        200|400|401|405) return 0 ;;
        *) log "WARN http $url code=$code"; return 1 ;;
    esac
}

check_http "https://swanstarvoice.online/get_rooms.php?page=1" >/dev/null 2>&1 || true

exit 0
