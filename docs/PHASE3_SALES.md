# Phase 3 — Sales, Orders & Invoicing

Historical Phase 3 scope. Inventory and purchasing have since been implemented in [Phase 4](PHASE4_INVENTORY.md).

## Scope and workflow

The general-purpose business MVP now includes the SaaS core, CRM, opportunities, tickets/complaints, customer CSV import/export, initial CRM reports, quotations, sales orders, invoices, basic payment recording and Arabic/English PDF export.

- Quote: draft → sent → accepted or rejected. An accepted quote converts to one draft order.
- Order: draft → confirmed → fulfilled. A confirmed or fulfilled order converts to one draft invoice.
- Invoice: draft → issued → partially_paid → paid. A zero-total invoice becomes paid when issued.
- Cancellation is supported in eligible states. Documents with payments or active downstream documents cannot be cancelled.
- Only drafts can be edited. There is no hard-delete API for sales documents.
- Conversion is repeat-safe: repeating the request returns the existing downstream document.

Each tenant has independent annual sequences: `QUO-YYYY-000001`, `ORD-YYYY-000001`, `INV-YYYY-000001`. Allocation occurs inside a transaction with a row lock and unique constraints. Numbers are assigned when a draft is created and are never reused after cancellation.

## Amounts and history

Server-side decimal arithmetic is authoritative. Quantity and unit price support four decimal places. Each line's subtotal is rounded to the currency precision; the percentage discount is calculated before percentage tax. Rounded line amounts are summed. Currency precision from zero to four decimal places is supported. There is no exchange-rate conversion or automatic tax jurisdiction lookup.

Customer and seller details are snapshotted on the document. Later changes to the CRM customer do not alter the issued document. Each document records creation, draft edits with before/after values, status changes, conversion links and payments. Audit-log entries are also created.

Payments are records of money received, not a payment gateway charge. Supported methods: cash, bank transfer, card and other. The server locks the invoice before checking the balance, rejects overpayments and excess decimal precision, and uses a tenant-scoped UUID idempotency key. Reusing a key with different details is rejected. Draft updates and status changes require the current `version`; stale updates return HTTP 409.

## API

All paths below are relative to `/api/v1` and require tenant authentication. Sales routes require the enabled Sales module and `sales.view`.

| Method | Path | Additional permission |
|---|---|---|
| GET | `/sales/documents` | — |
| GET | `/sales/documents/{id}` | — |
| POST | `/sales/documents` | `sales.create` |
| PUT | `/sales/documents/{id}` | `sales.update` |
| POST | `/sales/documents/{id}/status` | `sales.update` |
| POST | `/sales/documents/{id}/convert` | `sales.create` |
| POST | `/sales/documents/{id}/payments` | `sales.payments.create` |
| GET | `/sales/documents/{id}/pdf?locale=ar` | — |

List filters: `kind`, `status`, `search` (document number), `page`, `per_page` (1–100).

Draft payload:

```json
{
  "kind": "quote",
  "customer_id": "customer-public-uuid",
  "currency_code": "EUR",
  "issue_date": "2026-09-11",
  "due_date": "2026-10-11",
  "notes": "Payment terms",
  "lines": [{
    "description": "Consulting",
    "quantity": "2",
    "unit": "hour",
    "unit_price": "100.00",
    "discount_percent": "10",
    "tax_percent": "19"
  }]
}
```

Add `version` for updates. A line may optionally include a tenant-owned active `catalog_item_id` UUID. The example totals 214.20 EUR. Client-supplied totals, tenant IDs and status are ignored on creation.

## CRM completion

- `/crm/opportunities`: GET, POST; `/{id}`: PUT. Stages: new, qualified, proposal, negotiation, won, lost. Value, currency, probability, expected close date, customer and description.
- `/crm/tickets`: GET, POST; `/{id}`: PUT. Ticket or complaint; open, in_progress, resolved, closed; low, normal, high, urgent priority. Resolution is required when resolving or closing.
- `/crm/reports`: customer counts, lead stages, opportunity values grouped by currency/stage, ticket statuses. Different currencies are never summed together.
- `/crm/customers-import`: POST JSON `{ "csv": "..." }`. UTF-8 CSV, up to 500 rows / 2 MB. All rows validate before any insert. Imports create new customers; they do not match or overwrite existing customers.
- `/crm/customers-export`: GET CSV, up to 10,000 rows. Formula-like cells are prefixed with an apostrophe for safe spreadsheet opening. The apostrophe is preserved if re-imported.

CSV header: `type,status,name,company_name,email,phone,address,source`.

Permissions: `crm.opportunities.view/manage`, `crm.tickets.view/manage`, `crm.reports.view`, `crm.customers.import/export`. All require the enabled CRM module. Company owners receive new permissions when AuthorizationSeeder is rerun; custom roles must be granted explicitly.

Frontend routes: `/sales`, `/crm/opportunities`, `/crm/tickets`, `/crm/reports`, plus the existing customer, lead and catalog screens. Enable both CRM and Sales to select CRM customers in sales forms. The new screens and navigation support Arabic and English; some pre-existing forms retain English labels.

## Upgrade an existing database

Back up the target database as part of the normal release process. Use the intended environment; never use `migrate:fresh` for an existing company database.

```powershell
cd backend
composer install
php artisan migrate
php artisan db:seed --class=ModuleSeeder
php artisan db:seed --class=AuthorizationSeeder
php artisan optimize:clear
cd ../frontend
npm ci
npm run build
```

The new PDF dependency is mPDF. Its writable temporary directory is `backend/storage/app/mpdf`. The new sales migration is additive. A rollback removes sales/CRM extension tables and their data.

Phase 4 inventory, purchasing and stock movements, advanced accounting/refunds/credit notes, payment gateways, country-specific fiscal certification, public deployment and external integrations remain outside this implementation.
