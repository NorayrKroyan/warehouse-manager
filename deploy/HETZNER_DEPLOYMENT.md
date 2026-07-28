# Hetzner Deployment Guide

Target server context:

- Ubuntu 24.04.4 LTS
- Server IP: `94.130.151.182`
- Nginx already installed
- PHP 8.5.x and MySQL already used by the existing Tradeify application
- Existing application: `/var/www/tradeify`
- New application: `/var/www/universal-inventory`

Use a separate domain such as `inventory.example.com`. Do not replace the existing Tradeify Nginx site.

## 1. Push the project to GitHub from Windows

Extract the ZIP, open PowerShell in the project folder, then run:

```powershell
git init
git add .
git commit -m "Initial universal inventory platform"
git branch -M main
git remote add origin https://github.com/NorayrKroyan/universal-inventory-platform.git
git push -u origin main
```

Create an empty GitHub repository before the final two commands. Do not add a README on GitHub because this project already contains one.

## 2. DNS

Create an `A` record:

```text
inventory.example.com -> 94.130.151.182
```

Wait until the domain resolves to the server before requesting SSL.

## 3. First server installation

Connect:

```bash
ssh root@94.130.151.182
```

Clone the repository:

```bash
cd /var/www
git clone https://github.com/NorayrKroyan/universal-inventory-platform.git universal-inventory
cd /var/www/universal-inventory
chmod +x deploy/*.sh
```

Run:

```bash
sudo bash deploy/first_install.sh inventory.example.com your-admin-email@example.com
```

The script installs missing packages only, creates the database/user, configures Laravel, builds Vue, creates an isolated Nginx site, configures the 10 MB document upload limit and enables HTTPS with Certbot.

## 4. Subsequent deployments

```bash
ssh root@94.130.151.182
cd /var/www/universal-inventory
sudo bash deploy/deploy.sh
```

## 5. Required secrets

The first-install script generates a database password. Store all values securely and verify:

```bash
sudo nano /var/www/universal-inventory/backend/.env
```

At minimum verify:

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://inventory.example.com
FRONTEND_URL=https://inventory.example.com
ADMIN_EMAIL=your-real-admin-email
ADMIN_PASSWORD=a-long-unique-password
```

After changing the file:

```bash
cd /var/www/universal-inventory/backend
sudo -u www-data php artisan config:clear
sudo -u www-data php artisan config:cache
```

## 6. Backups

Create a backup manually:

```bash
sudo bash /var/www/universal-inventory/deploy/backup.sh
```

Add a daily cron at 02:30:

```bash
sudo crontab -e
```

```cron
30 2 * * * /bin/bash /var/www/universal-inventory/deploy/backup.sh >> /var/log/universal-inventory-backup.log 2>&1
```

The script keeps 14 days of database and invoice-file backups under `/var/backups/universal-inventory`. Also enable Hetzner server backups/snapshots, but do not treat a whole-server snapshot as the only database backup.

## 7. Logs and troubleshooting

```bash
sudo tail -f /var/www/universal-inventory/backend/storage/logs/laravel.log
sudo tail -f /var/log/nginx/universal-inventory-error.log
sudo nginx -t
sudo systemctl status nginx
sudo systemctl status php8.5-fpm
```

If the exact PHP-FPM service is different:

```bash
systemctl list-units --type=service | grep php | grep fpm
ls -la /run/php/
```
