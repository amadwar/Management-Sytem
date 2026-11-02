# MDR Business Platform — Phases 1–5

Local furniture pilot: [Start here (Arabic)](START_HERE_AR.md), [walkthrough](docs/FURNITURE_PILOT_AR.md), [validation](docs/PILOT_VALIDATION_REPORT.md). Company setup is at `/setup`. Local pilot operations now include reasoned payment correction, encrypted database snapshots and isolated restore drills. Hosting remains a separate step.

Production-oriented SaaS core for a general business platform.

The local business MVP includes CRM, Sales/Orders/Invoicing, Inventory, Purchasing and Operational Finance. See [Phase 5 finance](docs/PHASE5_FINANCE.md), [current validation](docs/PHASE5_VALIDATION_REPORT.md), [commercial release work](docs/COMMERCIAL_READINESS.md), [Phase 4 scope and API](docs/PHASE4_INVENTORY.md), and [Phase 3 scope and API](docs/PHASE3_SALES.md).

## Added business capabilities
- CRM customers, contacts, tags, notes, activities and leads
- Opportunities, tickets and complaints
- Customer CSV import/export and initial CRM reports
- Quotations → sales orders → invoices
- Taxes, discounts, basic payments, document numbering and change history
- Arabic/English PDF documents and new business screens
- Warehouses, stock balances, movements, stocktakes, transfers and minimum-stock filters
- Suppliers, purchase requests, purchase orders and partial goods receipts
- Product categories, structured stock units and barcode/QR identifiers
- Currency-separated accounts, balanced journals, income/expense/commission drafts, sales ledger posting, trial balance and account statements
- Audited statement matching, corrective reversals and irreversible period closing
- Arabic, English and German UI labels and invoice PDFs; Arabic RTL

Enable **CRM**, **Sales** and **Inventory** under Modules and grant the relevant permissions. Existing company owners receive the new permissions when `AuthorizationSeeder` is rerun. The inventory workspace is at `/inventory`.

Enable **Finance** and grant its permissions to use `/finance`. Initialize accounts separately for each currency. This is an operational ledger, not a country-certified tax product or a payment provider.

## Stack
- Laravel 13 / PHP 8.3+
- Angular 22
- PostgreSQL 18
- Redis 7.4
- Docker Compose for local infrastructure

## Phase 1 capabilities
- Multi-tenant SaaS core
- Platform Super Admin
- Tenant / Organization management
- Company users
- Branches
- Custom RBAC (roles + permissions)
- Modules + tenant module activation
- Audit log
- API v1
- Angular web shell
- Arabic / English UI direction support
- Automated backend tests

## Architecture rules
1. Tenant isolation is enforced server-side.
2. Controllers are thin. Use-cases live in Application Actions.
3. DTOs and Enums remove magic arrays/strings.
4. API Resources own serialization.
5. Platform users have `tenant_id = null`; tenant users always belong to one tenant.
6. The SaaS core is industry-neutral. Delivery/logistics is a later optional module.

## Quick start

### 1. Infrastructure
```bash
docker compose up -d
```

Creates:
- PostgreSQL dev DB: `business_saas`
- PostgreSQL test DB: `business_saas_testing`
- Redis

### 2. Backend
```bash
cd backend
cp .env.example .env
composer install
php artisan key:generate
php artisan migrate --seed
php artisan serve
```

### 3. Backend tests
```bash
cd backend
cp .env.testing.example .env.testing
php artisan test
```

### 4. Frontend
```bash
cd frontend
npm install
npm start
```

Open `http://localhost:4200`.

For frontend development, serve the API on port **8001** (`php artisan serve --port=8001`). Angular proxies `/api` to `127.0.0.1:8001`. Production builds use the same-origin `/api/v1`; configure the web server to route `/api` to Laravel and other frontend routes to Angular. API URLs are no longer tied to the developer's computer. The local demo shortcut is `./scripts/start-preview.ps1`; it refuses ports owned by another project.

## Initial platform admin
Configure before seeding:
- `PLATFORM_ADMIN_NAME`
- `PLATFORM_ADMIN_EMAIL`
- `PLATFORM_ADMIN_PASSWORD`

Never commit real secrets.

## Tenant login
Tenant users sign in with:
- workspace slug
- email
- password

This avoids ambiguity when the same email exists in multiple tenants.

## Plattformverwaltung

Die Betreiberoberfläche unter `/platform/overview` verwaltet Firmenzugänge, Module, einzelne Funktionen, Tarife, 14–30-tägige kostenlose Testphasen und zeitlich begrenzte Abonnements. Bedienung und Laufzeitregeln: [Plattformverwaltung](docs/PLATFORM_ADMIN.md).

## Vorschau und Katalog

- [Arabischer Möbel-Katalog (PDF)](output/pdf/MDR-Furniture-Catalog-AR.pdf)
- [Vorschau der Plattformverwaltung](output/platform/platform-overview-de.png)
- [Prüfbericht der Plattformverwaltung](docs/PLATFORM_VALIDATION_REPORT.md)
