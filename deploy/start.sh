#!/bin/sh
set -e
cd /app

# Free hosting starts with an empty disk, so a new key for each start is fine. Set APP_KEY to keep one.
if [ -z "$APP_KEY" ]; then
    APP_KEY=$(php artisan key:generate --show --no-ansi)
    export APP_KEY
fi
export APP_URL="${APP_URL:-${RENDER_EXTERNAL_URL:-http://localhost:$PORT}}"

php artisan config:cache
[ -f "$DB_DATABASE" ] || fresh-data.sh

# Every minute: reminders. Every night at 4 in Damascus: fresh demo data.
(
    while sleep 60; do
        if [ "$(TZ=Asia/Damascus date +%F)" != "$(cat /data/day)" ] && [ "$(TZ=Asia/Damascus date +%H)" -ge 4 ]; then
            fresh-data.sh || true
        fi
        php artisan schedule:run --quiet || true
    done
) &

export SERVER_NAME=":$PORT"
exec frankenphp run --config /etc/frankenphp/Caddyfile --adapter caddyfile
