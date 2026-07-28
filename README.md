# Universal Inventory Platform

A multi-tenant Laravel 13 + Vue 3 application for customer companies, warehouses, drivers, deliveries, customer inventory and scanned paper invoices.

## Included MVP

- Platform administrator creates or approves customer companies.
- Companies may self-register and remain pending until approved.
- Isolated company data for products, users, warehouses, customers and deliveries.
- Roles: `super_admin`, `company_admin`, `warehouse_manager`, `driver`, `customer_user`.
- Main warehouse, additional warehouses, driver vehicle inventory and customer inventory locations.
- Immutable stock movement ledger with transactional balance updates.
- Opening stock, positive/negative adjustments and internal transfers.
- Delivery lifecycle: draft → loaded → in transit → delivered.
- Load moves stock from warehouse to the driver's vehicle.
- Delivery moves stock from the driver's vehicle to customer inventory.
- Cancellation returns loaded stock to the source warehouse.
- PDF/photo invoice and proof-of-delivery upload, protected by authentication.
- Dashboard, current balances, movement history and delivery status summary.
- API tests for the main warehouse-to-driver-to-customer stock flow.

## Repository structure

```text
backend/   Laravel API
frontend/  Vue 3 SPA
 deploy/   Nginx, installation, deployment and backup scripts
```

## Technology baseline

- PHP 8.3 or newer
- Laravel 13
- MySQL 8 / MariaDB 10.6+
- Node.js 22+
- Vue 3, Vite 8, Pinia, Vue Router, Axios
- Laravel Sanctum bearer-token authentication

## Local installation

### 1. Backend

```bash
cd backend
cp .env.example .env
composer install
php artisan key:generate
```

Create a MySQL database and update these values in `backend/.env`:

```dotenv
DB_DATABASE=universal_inventory
DB_USERNAME=inventory_user
DB_PASSWORD=your_secure_password
ADMIN_EMAIL=admin@example.com
ADMIN_PASSWORD=your_secure_admin_password
```

Then run:

```bash
php artisan migrate --seed
php artisan storage:link
php artisan serve
```

### 2. Frontend

```bash
cd frontend
cp .env.example .env
npm install
npm run dev
```

Open `http://localhost:5173`.

## First production login

The super administrator is created by `DatabaseSeeder` from:

```dotenv
ADMIN_NAME="Platform Administrator"
ADMIN_EMAIL=admin@example.com
ADMIN_PASSWORD=ChangeMe123!
```

Change these values before `php artisan migrate --seed`. If the seeder has already run, change the password immediately in the database or with Laravel Tinker.

## Main API workflow

1. Add a product.
2. Post an `adjustment in` to the main warehouse as opening inventory.
3. Add a customer.
4. Add a driver; the system creates a driver vehicle location automatically.
5. Create a delivery with product quantities.
6. Select **Load vehicle**. Stock moves from warehouse to vehicle.
7. Driver selects **Start delivery**.
8. Driver uploads the paper invoice or proof image/PDF.
9. Driver selects **Confirm delivered**. Stock moves from vehicle to the customer's online inventory.

## Deployment

See [`deploy/HETZNER_DEPLOYMENT.md`](deploy/HETZNER_DEPLOYMENT.md). The scripts use a separate `/var/www/universal-inventory` folder and do not modify the existing `/var/www/tradeify` project.

## Tests

```bash
cd backend
php artisan test
```

## Important production improvements after MVP validation

- Replace localStorage bearer tokens with HttpOnly same-site Sanctum SPA cookies.
- Add email verification, password reset and invitation emails.
- Add return orders, rejected quantities, damaged quantities and customer signatures.
- Add delivery routes, GPS pings and offline driver synchronization.
- Add barcode/QR scanning and CSV/Excel imports.
- Add invoice OCR only if invoice text must be extracted; the MVP deliberately stores the file and uses manually entered quantities.
- Add queued virus scanning for uploaded documents.
- Add subscription/billing if this becomes a SaaS product.
