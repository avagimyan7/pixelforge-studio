#!/bin/sh
set -e

# Render's generated secrets are plain base64; Laravel expects the "base64:" prefix.
case "$APP_KEY" in
    base64:*) ;;
    *) export APP_KEY="base64:$APP_KEY" ;;
esac

php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan migrate --force

# Background processes are restarted if they ever exit.
(while true; do php artisan queue:work --sleep=1 --max-time=3600 || true; sleep 1; done) &
(while true; do php artisan schedule:work || true; sleep 1; done) &

exec frankenphp php-server --root public/ --listen ":${PORT:-8080}"
