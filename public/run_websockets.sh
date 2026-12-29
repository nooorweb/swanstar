#!/bin/bash
# Swan Star websocket watchdog — keeps 8 realtime workers alive 24/7.
# Managed by systemd: swanstar-websockets.service (Restart=always)
# Never mass-kill. Restart only a worker that is dead or whose port is down.

if [ -z "${SWANSTAR_WS_MANAGED_BY_SYSTEMD:-}" ]; then
    LOCK_FILE="/var/run/swanstar-ws-watchdog.lock"
    exec 200>"$LOCK_FILE"
    flock -n 200 || exit 0
fi

ulimit -n 1048576 2>/dev/null || true

PHP="/usr/bin/php8.3"
DIR="/var/www/swanstar/public"
LOG="/var/www/swanstar/public/logs/swanstar-websockets-restart.log"
mkdir -p "$(dirname "$LOG")"

export DB_HOST="${DB_HOST:-127.0.0.1}"
export DB_USER="${DB_USER:-swanstar}"
export DB_PASS="${DB_PASS:-}"
export DB_NAME="${DB_NAME:-swanstar_api}"
export APP_CODE="${APP_CODE:-swanstar}"
export APP_BASE_URL="${APP_BASE_URL:-https://swanstarvoice.online/}"

SOCKET_FILES=(
    "get_all_gifts_websocket.php"
    "get_all_rooms_websocket.php"
    "posts_websocket.php"
    "seat_websocket.php"
    "user_search_websocket.php"
    "User-to-User_Chat_websockets.php"
    "channel_websocket.php"
    "game_win_websocket.php"
)

declare -A SOCKET_PORTS=(
    ["get_all_gifts_websocket.php"]=58085
    ["get_all_rooms_websocket.php"]=58084
    ["posts_websocket.php"]=58079
    ["seat_websocket.php"]=58083
    ["user_search_websocket.php"]=58087
    ["User-to-User_Chat_websockets.php"]=58088
    ["channel_websocket.php"]=59094
    ["game_win_websocket.php"]=58098
)

declare -A PIDS
TICK=0

log_event() {
    echo "$(date '+%Y-%m-%d %H:%M:%S') swanstar-websockets: $1" >> "$LOG"
}

raise_nofile() {
    local pid="$1"
    [ -n "$pid" ] && [ -d "/proc/$pid" ] || return 0
    prlimit --pid "$pid" --nofile=1048576:1048576 >/dev/null 2>&1 || true
}

worker_pid() {
    local socket_file="$1"
    pgrep -f "^${PHP} ${DIR}/${socket_file}" 2>/dev/null | head -1
}

port_up() {
    local port="$1"
    python3 - "$port" <<'PY' 2>/dev/null
import socket, sys
p=int(sys.argv[1])
s=socket.socket(); s.settimeout(0.25)
try:
    s.connect(('127.0.0.1', p))
    sys.exit(0)
except Exception:
    sys.exit(1)
finally:
    s.close()
PY
}

start_socket() {
    local socket_file="$1"
    local file_path="$DIR/$socket_file"
    [ -f "$file_path" ] || return 1

    local existing_pid
    existing_pid=$(worker_pid "$socket_file")
    if [ -n "$existing_pid" ]; then
        PIDS["$socket_file"]=$existing_pid
        raise_nofile "$existing_pid"
        return 0
    fi

    case "$socket_file" in
        channel_websocket.php)
            env CHANNEL_WS_PORT=59094 APP_BASE_URL="${APP_BASE_URL}" "$PHP" "$file_path" &
            ;;
        get_all_gifts_websocket.php)
            env GIFTS_WS_PORT=58085 "$PHP" "$file_path" >> "$DIR/logs/gifts_ws.log" 2>&1 &
            ;;
        get_all_rooms_websocket.php)
            env ROOMS_WS_PORT=58084 APP_BASE_URL="${APP_BASE_URL}" "$PHP" "$file_path" &
            ;;
        User-to-User_Chat_websockets.php)
            env CHAT_WS_PORT=58088 "$PHP" "$file_path" &
            ;;
        seat_websocket.php)
            env WS_PORT=58083 "$PHP" "$file_path" >> "$DIR/logs/seat_ws.log" 2>&1 &
            ;;
        user_search_websocket.php)
            env USER_SEARCH_WS_PORT=58087 "$PHP" "$file_path" &
            ;;
        posts_websocket.php)
            env POSTS_WS_PORT=58079 "$PHP" "$file_path" &
            ;;
        game_win_websocket.php)
            env GAME_WIN_WS_PORT=58098 "$PHP" "$file_path" &
            ;;
        *)
            "$PHP" "$file_path" &
            ;;
    esac
    PIDS["$socket_file"]=$!
    raise_nofile "${PIDS[$socket_file]}"
    log_event "started $socket_file (pid ${PIDS[$socket_file]})"
}

sync_socket_pid() {
    local socket_file="$1"
    local pid
    pid=$(worker_pid "$socket_file")
    if [ -n "$pid" ]; then
        PIDS["$socket_file"]=$pid
        return 0
    fi
    unset 'PIDS[$socket_file]'
    return 1
}

restart_dead_workers() {
    local restarted=0
    local socket_file port pid
    for socket_file in "${SOCKET_FILES[@]}"; do
        port="${SOCKET_PORTS[$socket_file]}"
        if sync_socket_pid "$socket_file"; then
            pid="${PIDS[$socket_file]}"
            raise_nofile "$pid"
            if [ -n "$port" ] && ! port_up "$port"; then
                sleep 0.4
                if ! port_up "$port"; then
                    log_event "port $port down — restarting $socket_file pid=$pid"
                    kill "$pid" 2>/dev/null || true
                    sleep 0.3
                    start_socket "$socket_file"
                    restarted=1
                fi
            fi
            continue
        fi
        log_event "restarting $socket_file"
        start_socket "$socket_file"
        restarted=1
    done
    return $restarted
}

trap 'log_event shutdown; exit 0' SIGTERM SIGINT

for socket_file in "${SOCKET_FILES[@]}"; do
    start_socket "$socket_file"
done

while true; do
    restart_dead_workers

    TICK=$((TICK + 1))
    if [ $((TICK % 60)) -eq 0 ]; then
        MARKER="/var/run/swanstar-mysql-ws-sync"
        MYSQL_TS=$(systemctl show mysql -p ActiveEnterTimestamp --value 2>/dev/null || echo unknown)
        OLD_TS=$(cat "$MARKER" 2>/dev/null || echo "")
        if [ -n "$MYSQL_TS" ] && [ "$MYSQL_TS" != "$OLD_TS" ] && systemctl is-active --quiet mysql 2>/dev/null; then
            if [ -n "$OLD_TS" ]; then
                log_event "mysql restarted — workers will reconnect on next DB ping (no mass kill)"
            fi
            echo "$MYSQL_TS" > "$MARKER"
        fi
    fi

    sleep 1
done
