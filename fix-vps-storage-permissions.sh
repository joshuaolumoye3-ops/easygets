#!/usr/bin/env bash
set -euo pipefail

APP_DIR="${1:-/var/www/html}"
WEB_USER="${2:-www-data}"

cd "$APP_DIR"

mkdir -p storage/logs bootstrap/cache
chown -R "$WEB_USER":"$WEB_USER" storage bootstrap/cache
find storage bootstrap/cache -type d -exec chmod 775 {} \;
find storage bootstrap/cache -type f -exec chmod 664 {} \;

if command -v runuser >/dev/null 2>&1; then
    runuser -u "$WEB_USER" -- php artisan optimize:clear
else
    sudo -u "$WEB_USER" php artisan optimize:clear
fi

echo "Laravel storage permissions repaired for $APP_DIR using $WEB_USER."
