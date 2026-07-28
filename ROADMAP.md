# Product Roadmap

## Phase 1 — Foundation and validated MVP

**Goal:** replace manual stock checking with traceable stock movements.

- Multi-company data isolation.
- Administrator approval and company registration.
- Role-based access.
- Product, customer, warehouse and driver masters.
- Opening inventory and stock adjustment.
- Warehouse → driver → customer delivery workflow.
- Paper invoice/POD file upload.
- Current stock and historical movement reports.
- Deployment to the existing Hetzner server under a separate domain/subdomain.

**Acceptance test:** for every delivery, warehouse quantity decreases at loading, driver quantity increases, then driver quantity decreases and customer quantity increases at completion.

## Phase 2 — Operational hardening

- Email verification, password reset and user invitations.
- Return delivery and partial delivery workflows.
- Damaged, rejected and missing quantity recording.
- Delivery confirmation signature and photos.
- Low-stock notifications.
- CSV import/export and printable delivery documents.
- Per-user permissions beyond broad roles.
- Document antivirus scanning and retention policies.
- Automated database and uploaded-file restore testing.

## Phase 3 — Driver mobile/PWA

- Installable progressive web application.
- Offline delivery list and stock cache.
- Barcode/QR scanning through the phone camera.
- GPS delivery checkpoints with explicit user consent.
- Push notifications for assigned deliveries.
- Customer signature and delivery photo capture.

## Phase 4 — Commercial SaaS

- Subscription plans and limits.
- Company branding, language and unit settings.
- API keys and integrations with accounting/ERP systems.
- Audit exports and regulatory retention settings.
- Object storage for documents.
- Queue workers, Redis and horizontal scaling.
- Usage analytics, support tools and tenant lifecycle management.
