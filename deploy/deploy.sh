#!/usr/bin/env bash
set -euo pipefail
APP_DIR="/var/www/universal-inventory"

cd "$APP_DIR"
echo "== Pulling source =="
git pull --ff-only origin main

echo "== Installing backend dependencies =="
cd "$APP_DIR/backend"
export COMPOSER_ALLOW_SUPERUSER=1
composer install --no-dev --prefer-dist --no-interaction --optimize-autoloader

echo "== Building frontend =="
cd "$APP_DIR/frontend"
npm install
npm run build

cd "$APP_DIR/backend"
php artisan down || true
trap 'php artisan up >/dev/null 2>&1 || true' EXIT

php artisan migrate --force
php artisan storage:link || true
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache

chown -R www-data:www-data "$APP_DIR/backend/storage" "$APP_DIR/backend/bootstrap/cache" "$APP_DIR/frontend/dist"
chmod -R ug+rwX "$APP_DIR/backend/storage" "$APP_DIR/backend/bootstrap/cache"

php artisan up
trap - EXIT
systemctl reload nginx

echo "Deployment completed."
