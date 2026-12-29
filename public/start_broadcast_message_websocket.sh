#!/bin/bash
set -euo pipefail

APP_DIR="/var/www/swanstar/public"
LOG_DIR="${APP_DIR}/logs"
LOG_FILE="${LOG_DIR}/broadcast_message_websocket_18197.log"
PORT="${BROADCAST_MESSAGE_WS_PORT:-18197}"
TOKEN="${BROADCAST_MESSAGE_WS_INTERNAL_TOKEN:-<CHANGE_ME>}"

mkdir -p "${LOG_DIR}"

nohup env \
  BROADCAST_MESSAGE_WS_PORT="${PORT}" \
  BROADCAST_MESSAGE_WS_INTERNAL_TOKEN="${TOKEN}" \
  DB_HOST="${DB_HOST:-127.0.0.1}" DB_USER="${DB_USER:-swanstar}" DB_PASS="${DB_PASS:-}" DB_NAME="${DB_NAME:-swanstar_api}" DB_SOCKET="" DB_PORT=3306 \
  /usr/bin/php8.3 "${APP_DIR}/broadcast_message_websocket.php" \
  >> "${LOG_FILE}" 2>&1 &

echo "Started broadcast message websocket on port ${PORT}"
