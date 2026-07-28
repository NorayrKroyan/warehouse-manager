# Architecture

```mermaid
flowchart LR
    A[Platform administrator] -->|creates / approves| C[Customer company tenant]
    C --> U[Company users]
    U --> W[Warehouse manager]
    U --> D[Driver]
    C --> P[Products]
    C --> B[Business customers]
    C --> L[Stock locations]
    L --> MW[Main / additional warehouse]
    L --> DV[Driver vehicle]
    L --> CL[Customer inventory]

    MW -->|Load movement| DV
    DV -->|Delivery movement| CL

    X[Paper invoice / POD] --> Y[Delivery documents]
    Y --> Z[Protected Laravel storage]

    M[Stock movement ledger] --> S[Current stock balances]
    MW --> M
    DV --> M
    CL --> M
```

## Tenancy

Every operational record contains `company_id`. Non-platform users receive the company only from their authenticated account; they cannot choose a different tenant. A platform administrator must explicitly select `company_id` before accessing tenant data.

## Inventory integrity

`stock_movements` is the audit ledger. `stock_balances` is the fast current-state table. `InventoryService` changes both inside a database transaction and locks source balances before subtraction. A source cannot become negative.

## Delivery state machine

```text
draft -> loaded -> in_transit -> delivered
   \        \          \
    +--------+----------+-> cancelled (except after delivered)
```

- **Load:** source warehouse → assigned driver's vehicle location.
- **Deliver:** driver's vehicle → customer's inventory location.
- **Cancel after load:** driver's vehicle → original source warehouse.
- **Delivered records:** cannot be cancelled; a future return workflow should create reversing movements instead.

## Document handling

Files are validated as PDF/JPG/JPEG/PNG/WebP with a 10 MB application limit. Metadata is stored in `delivery_documents`; file bytes are stored under Laravel's public disk but are downloaded only through an authenticated API endpoint in the supplied Nginx design.
