#!/bin/sh
# Builds a new demo database, dated today, next to the old one and swaps it in when it is complete.
set -e
new=/data/new.sqlite
mkdir -p /data
rm -f "$new" "$new-wal" "$new-shm"
touch "$new"
# APP_CONFIG_CACHE: ignore the cached settings, which point at the live database.
APP_CONFIG_CACHE=/tmp/no-config-cache.php DB_DATABASE="$new" DB_JOURNAL_MODE=DELETE php artisan migrate --force --seed --no-interaction
rm -f "$DB_DATABASE-wal" "$DB_DATABASE-shm"
mv "$new" "$DB_DATABASE"
TZ=Asia/Damascus date +%F > /data/day
echo "Demo data is ready."
