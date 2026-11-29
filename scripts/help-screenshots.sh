#!/usr/bin/env bash
#
# Takes the screenshots of the in-app manual (public/help/*.webp) anew.
#
# Runs a throwaway instance – its own database and storage in a temp
# directory, filled by Database\Seeders\ShowcaseSeeder – and lets
# scripts/help-screenshots.mjs drive it in Chromium. Your own data is never
# touched.
#
# Usage:  npm run help:screenshots            (all images)
#         npm run help:screenshots -- editor  (only the named ones)
# Needs:  a frontend build (npm run build) and `npx playwright install chromium`.
set -euo pipefail
cd "$(dirname "$0")/.."

PORT="${HELP_SCREENSHOTS_PORT:-8135}"
WORK="$(mktemp -d)"
SERVER_PID=""
cleanup() {
  if [ -n "$SERVER_PID" ]; then
    # The server forks workers – stop them along with it.
    pkill -P "$SERVER_PID" 2>/dev/null || true
    kill "$SERVER_PID" 2>/dev/null || true
  fi
  rm -rf "$WORK"
}
trap cleanup EXIT

test -f public/build/manifest.json || { echo "No frontend build – run npm run build first." >&2; exit 1; }

mkdir -p "$WORK"/storage/{app/private,framework/{cache/data,sessions,views},logs}
touch "$WORK/showcase.sqlite"
export LARAVEL_STORAGE_PATH="$WORK/storage" DB_CONNECTION=sqlite DB_DATABASE="$WORK/showcase.sqlite"
export APP_ENV=local APP_DEBUG=false SESSION_DRIVER=file CACHE_STORE=file QUEUE_CONNECTION=sync NOTES_FILES_DISK=local
# Without E in variables_order PHP hides the variables above from Laravel.
PHP=(php -d variables_order=EGPCS)

echo "→ Showcase data"
"${PHP[@]}" artisan migrate --force --quiet
"${PHP[@]}" artisan db:seed --class=ShowcaseSeeder --force --quiet

echo "→ Server on port $PORT"
(cd public && PHP_CLI_SERVER_WORKERS=4 exec "${PHP[@]}" -S "127.0.0.1:$PORT" \
  ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php >"$WORK/server.log" 2>&1) &
SERVER_PID=$!
disown "$SERVER_PID"
for _ in $(seq 50); do
  curl -sf -o /dev/null "http://127.0.0.1:$PORT/anmelden" && break
  sleep 0.2
done

echo "→ Screenshots"
node scripts/help-screenshots.mjs "http://127.0.0.1:$PORT" "$DB_DATABASE" public/help "$@"
