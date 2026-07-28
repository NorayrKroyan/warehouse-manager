# API Summary

Base URL: `/api`

Authentication uses `Authorization: Bearer <token>`.

## Public

| Method | Endpoint | Purpose |
|---|---|---|
| POST | `/register` | Submit a company and its first administrator for approval |
| POST | `/login` | Login and receive a Sanctum token |

## Authenticated

| Method | Endpoint | Purpose |
|---|---|---|
| GET | `/me` | Current user, company and driver location |
| POST | `/logout` | Revoke the current token |
| GET | `/dashboard` | Counts, statuses, recent movements and upcoming deliveries |

## Platform administration

| Method | Endpoint | Purpose |
|---|---|---|
| GET | `/admin/companies` | List tenants and pending registrations |
| POST | `/admin/companies` | Create an active tenant and company administrator |
| POST | `/admin/companies/{id}/approve` | Approve a self-registered tenant |
| PATCH | `/admin/companies/{id}/status` | Activate, suspend or reject a tenant |

For tenant endpoints, a platform administrator passes `company_id`; regular users cannot override it.

## Masters

- `/products` — CRUD
- `/customers` — CRUD
- `/locations` — list/create/update warehouse locations
- `/users` — list/create/update/delete users; drivers receive vehicle locations

## Inventory

| Method | Endpoint | Purpose |
|---|---|---|
| GET | `/inventory/balances` | Current quantities by product and location |
| GET | `/inventory/movements` | Immutable stock movement history |
| POST | `/inventory/adjust` | Add/remove stock with a reason |
| POST | `/inventory/transfer` | Transfer between locations |

Adjustment example:

```json
{
  "product_id": 1,
  "location_id": 1,
  "quantity": 100,
  "direction": "in",
  "notes": "Opening stock"
}
```

## Deliveries

| Method | Endpoint | Purpose |
|---|---|---|
| GET/POST | `/deliveries` | List/create deliveries |
| GET/PATCH | `/deliveries/{id}` | Read/edit a draft delivery |
| POST | `/deliveries/{id}/load` | Warehouse → driver vehicle |
| POST | `/deliveries/{id}/start` | Mark in transit |
| POST | `/deliveries/{id}/deliver` | Driver vehicle → customer inventory |
| POST | `/deliveries/{id}/cancel` | Cancel and return loaded stock |
| POST | `/deliveries/{id}/documents` | Upload invoice/POD/other document |
| GET | `/deliveries/{id}/documents/{document}/download` | Authenticated download |

Delivery item quantities are entered manually because the paper invoice is treated as an attached supporting document, not as an OCR data source in the MVP.
