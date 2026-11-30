#!/bin/sh
set -eu

script_dir=$(CDPATH= cd -- "$(dirname -- "$0")" && pwd)
project_root=$(CDPATH= cd -- "$script_dir/../.." && pwd)

set -a
. "$project_root/infrastructure/.env"
APP_URL="http://127.0.0.1:$BACKEND_PORT"
FRONTEND_URL="http://127.0.0.1:$FRONTEND_PORT"
SANCTUM_STATEFUL_DOMAINS="127.0.0.1:$FRONTEND_PORT"
export APP_URL FRONTEND_URL SANCTUM_STATEFUL_DOMAINS
set +a

cd "$project_root/backend"
php artisan config:clear --no-interaction >/dev/null
php artisan queue:work --queue=documents --sleep=1 --timeout=300 &
documents_worker=$!
php artisan queue:work database --queue=automations --sleep=2 --timeout=300 &
automation_worker=$!
php artisan schedule:work &
scheduler=$!
php artisan serve --no-reload --host 127.0.0.1 --port "$BACKEND_PORT" &
backend_server=$!

cleanup() {
    kill "$backend_server" "$documents_worker" "$automation_worker" "$scheduler" 2>/dev/null || true
    wait "$backend_server" "$documents_worker" "$automation_worker" "$scheduler" 2>/dev/null || true
}

trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM
wait "$backend_server"
