#!/usr/bin/env bash
set -euo pipefail
SRC="$(cd "$(dirname "$0")/../.." && pwd)"
OUT="${1:-/tmp/pp-shots}"
PORT="${PORT:-8123}"
WORK="$(mktemp -d)"
mkdir -p "$OUT"
PID=""
trap '[ -n "$PID" ] && { kill "$PID" 2>/dev/null || true; pkill -P "$PID" 2>/dev/null || true; }; rm -rf "$WORK"' EXIT

mkdir -p "$WORK/app" && cd "$SRC"
tar --exclude=./.env --exclude=./storage/data --exclude=./storage/logs --exclude=./storage/backup --exclude=./storage/framework --exclude=./node_modules --exclude=./vendor -cf - . | tar -xf - -C "$WORK/app"
ln -s "$SRC/vendor" "$WORK/app/vendor"
cd "$WORK/app"
mkdir -p storage/framework/{cache,sessions,views,testing} storage/logs bootstrap/cache
CREDS="$(php artisan perpustakaan:setup --db=sqlite --mode=local --url="http://127.0.0.1:$PORT" --no-interaction </dev/null)"
php tests/browser/seed.php
ADMIN_PASS="$(echo "$CREDS" | awk '/^ +Admin /{print $3}')"
STAFF_PASS="$(echo "$CREDS" | awk '/^ +Petugas /{print $3}')"
PHP_CLI_SERVER_WORKERS=4 php artisan serve --host=127.0.0.1 --port="$PORT" --no-reload >"$WORK/server.log" 2>&1 &
PID=$!
for _ in $(seq 1 40); do curl -fs "http://127.0.0.1:$PORT/up" >/dev/null && break; sleep 0.25; done

BASE="http://127.0.0.1:$PORT"
node "$SRC/tests/browser/tour.mjs" "$BASE" admin@perpustakaan.local "$ADMIN_PASS" "$OUT"
node "$SRC/tests/browser/flows.mjs" "$BASE" admin@perpustakaan.local "$ADMIN_PASS" petugas@perpustakaan.local "$STAFF_PASS" "$OUT"
echo "--- galat aplikasi di log (kosong = baik):"; grep -h "ERROR" storage/logs/*.log 2>/dev/null | cut -c1-300 || true
