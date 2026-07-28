#!/usr/bin/env bash
set -euo pipefail

DOMAIN="${1:-}"
ADMIN_EMAIL="${2:-}"

if [[ -z "$DOMAIN" || -z "$ADMIN_EMAIL" ]]; then
  echo "Usage: sudo bash deploy/first_install.sh inventory.example.com admin@example.com"
  exit 1
fi

APP_DIR="/var/www/universal-inventory"
DB_NAME="universal_inventory"
DB_USER="inventory_user"
DB_PASSWORD="$(openssl rand -base64 30 | tr -d '/+=' | cut -c1-28)"
ADMIN_PASSWORD="$(openssl rand -base64 30 | tr -d '/+=' | cut -c1-20)Aa1!"

apt-get update
apt-get install -y git unzip curl ca-certificates nginx mysql-client certbot python3-certbot-nginx \
  php-cli php-fpm php-mysql php-curl php-mbstring php-xml php-zip php-bcmath php-intl

if ! command -v composer >/dev/null 2>&1; then
  EXPECTED_CHECKSUM="$(php -r 'copy("https://composer.github.io/installer.sig", "php://stdout");')"
  php -r "copy('https://getcomposer.org/installer', 'composer-setup.php');"
  ACTUAL_CHECKSUM="$(php -r "echo hash_file('sha384', 'composer-setup.php');")"
  [[ "$EXPECTED_CHECKSUM" == "$ACTUAL_CHECKSUM" ]] || { echo 'Invalid Composer installer checksum'; rm composer-setup.php; exit 1; }
  php composer-setup.php --quiet --install-dir=/usr/local/bin --filename=composer
  rm composer-setup.php
fi

if ! command -v node >/dev/null 2>&1 || [[ "$(node -p 'Number(process.versions.node.split(`.`)[0])')" -lt 22 ]]; then
  curl -fsSL https://deb.nodesource.com/setup_22.x | bash -
  apt-get install -y nodejs
fi

mysql -uroot <<SQL
CREATE DATABASE IF NOT EXISTS ${DB_NAME} CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '${DB_USER}'@'localhost' IDENTIFIED BY '${DB_PASSWORD}';
ALTER USER '${DB_USER}'@'localhost' IDENTIFIED BY '${DB_PASSWORD}';
GRANT ALL PRIVILEGES ON ${DB_NAME}.* TO '${DB_USER}'@'localhost';
FLUSH PRIVILEGES;
SQL

cd "$APP_DIR/backend"
cp -n .env.example .env || true
sed -i "s|^APP_ENV=.*|APP_ENV=production|" .env
sed -i "s|^APP_DEBUG=.*|APP_DEBUG=false|" .env
sed -i "s|^APP_URL=.*|APP_URL=https://${DOMAIN}|" .env
sed -i "s|^FRONTEND_URL=.*|FRONTEND_URL=https://${DOMAIN}|" .env
sed -i "s|^DB_DATABASE=.*|DB_DATABASE=${DB_NAME}|" .env
sed -i "s|^DB_USERNAME=.*|DB_USERNAME=${DB_USER}|" .env
sed -i "s|^DB_PASSWORD=.*|DB_PASSWORD=${DB_PASSWORD}|" .env
sed -i "s|^ADMIN_EMAIL=.*|ADMIN_EMAIL=${ADMIN_EMAIL}|" .env
sed -i "s|^ADMIN_PASSWORD=.*|ADMIN_PASSWORD=${ADMIN_PASSWORD}|" .env

composer install --no-dev --prefer-dist --no-interaction --optimize-autoloader
php artisan key:generate --force
php artisan migrate --seed --force
php artisan storage:link || true
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache

cd "$APP_DIR/frontend"
printf 'VITE_API_BASE_URL=/api\n' > .env
npm install
npm run build

PHP_SOCKET="$(find /run/php -maxdepth 1 -name 'php*-fpm.sock' -print | sort -V | tail -1)"
if [[ -z "$PHP_SOCKET" ]]; then echo "PHP-FPM socket not found in /run/php"; exit 1; fi
PHP_FPM_SERVICE="$(basename "$PHP_SOCKET" .sock)"
PHP_VERSION="$(basename "$PHP_SOCKET" | sed -E 's/^php([0-9]+\.[0-9]+)-fpm\.sock$/\1/')"

for INI_DIR in "/etc/php/${PHP_VERSION}/fpm/conf.d" "/etc/php/${PHP_VERSION}/cli/conf.d"; do
  if [[ -d "$INI_DIR" ]]; then
    cat > "${INI_DIR}/99-universal-inventory.ini" <<EOF
upload_max_filesize=25M
post_max_size=26M
memory_limit=256M
max_execution_time=120
EOF
  fi
done
systemctl restart "$PHP_FPM_SERVICE"

sed -e "s|__DOMAIN__|${DOMAIN}|g" -e "s|__PHP_FPM_SOCKET__|${PHP_SOCKET}|g" "$APP_DIR/deploy/nginx.conf.template" > "/etc/nginx/sites-available/universal-inventory"
ln -sf /etc/nginx/sites-available/universal-inventory /etc/nginx/sites-enabled/universal-inventory
nginx -t
systemctl reload nginx

chown -R www-data:www-data "$APP_DIR/backend/storage" "$APP_DIR/backend/bootstrap/cache" "$APP_DIR/frontend/dist"
chmod -R ug+rwX "$APP_DIR/backend/storage" "$APP_DIR/backend/bootstrap/cache"

certbot --nginx -d "$DOMAIN" --non-interactive --agree-tos --redirect --email "$ADMIN_EMAIL" || true

cat > /root/universal-inventory-credentials.txt <<EOF
URL: https://${DOMAIN}
Database: ${DB_NAME}
Database user: ${DB_USER}
Database password: ${DB_PASSWORD}
Initial admin email: ${ADMIN_EMAIL}
Initial admin password: ${ADMIN_PASSWORD}
Change the initial password immediately after the first successful login.
EOF
chmod 600 /root/universal-inventory-credentials.txt

echo "Installation complete. Credentials: /root/universal-inventory-credentials.txt"
