# Phase 5 — Operational finance / المالية التشغيلية / Betriebliche Finanzen

Implemented 1 November 2026. Target users: small businesses in Syria and Germany, with Arabic, English and German interfaces in one maintained application. This phase is a usable operational ledger. Commercial release conditions are tracked separately in [COMMERCIAL_READINESS.md](COMMERCIAL_READINESS.md).

## User workflow

1. Enable Finance in Modules. Rerun `AuthorizationSeeder` to add permissions to company owners; assign other roles explicitly.
2. Open `/finance`, choose the currency and initialize its starter accounts. EUR, SYP and USD are existing reference currencies. Initialization is repeatable and never overwrites renamed or deactivated accounts.
3. Create additional accounts or rename starter accounts. Classification, cash flag, currency and code cannot change after an account has been used. Deactivation prevents new ordinary postings; corrections may reverse historical inactive accounts.
4. Record income, an expense or a commission through the simplified form, or use the detailed journal for opening balances, tax splits and other balanced entries. Simplified forms record a gross amount without automatic tax calculation. Commission amounts are entered explicitly; no employee payout or percentage engine is implied.
5. Save a draft, review its lines, then post it. Drafts do not change reports. Discard erroneous drafts and replace them; posted entries cannot be edited or deleted through the API.
6. Under Invoices & collections, book an issued invoice, then each existing sales payment to the selected cash/bank account. Booking records existing business events; it neither creates another sales payment nor transfers money.
7. Review trial balance, revenue, expenses, operating result and cash/bank closing balance for a date range. Open an account statement, or download the report as UTF-8 CSV. Different currencies are never added together.
8. Match cash/bank lines to dated statement references. Unmatch before correcting a matched entry. Matching is a manual verification marker; bank feeds and partial/split statement matching are not included.
9. Correct posted entries with a dated, reasoned reversal. Original and reversing entries remain visible. Reverse collections before their invoice. A reversed sales source cannot be booked again automatically; use an explicitly documented manual correction. Financial reversal alone does not refund or change the original sales payment.
10. Close a period after resolving its drafts and booking applicable source documents. Closing prevents new postings, including backdated sources, through the chosen date. It cannot be reopened in the application. There is no annual profit-transfer or tax-return closing engine.

## Financial rules

- Double entry, one currency per entry and per account, active currencies with 0–4 decimal places. Amounts use server-side `BigDecimal`, never binary floating point.
- Exactly one positive side per line, at least two distinct accounts, equal positive debit and credit totals. Maximum individual line amount: 9,999,999,999,999 currency units, within currency precision.
- Shared journal model for opening, income, expense and commission entries; these kinds label the business purpose. Account types, rather than labels, determine report classification.
- Trial balance opening and closing are signed **debit minus credit**, including for liability/equity/revenue accounts. Period profit uses only period movements in revenue and expense accounts. Reversals count on their actual reversal date, not retroactively.
- Invoice: debit receivables 1100; credit revenue 4000 for net total and output tax 2100 for the stored invoice tax amount. These account classifications are checked. No country-specific tax rates or exemptions are inferred.
- Collection: debit the selected cash/bank asset; credit receivables 1100. Invoice must be booked first. Imported zero-total invoices need no ledger entry.
- Sales source amounts and dates come from the server, not the client. Unique source constraints prevent double booking. Cancelling an invoice with an unreversed finance entry is blocked even if Finance is later disabled.
- Manual draft creation requires a UUID key and a canonical request hash. Identical retries return the existing draft; changed content returns 409. Posting is idempotent. Reversal has a unique link to the original entry.
- Every finance write serializes on its tenant row inside a transaction; sequence numbers, source posting, matching and closing follow this lock order. Reports hold a shared tenant lock so a report cannot mix parts of concurrent postings. This simple strategy favors integrity over high write throughput.
- Tenant resolution, module activation and permissions are enforced on the server. Finance access includes invoice/collection data needed for finance; a separate Sales permission is not required to read the finance source view.
- Ledger lines retain stable UUIDs, account references, posting user/time and audit records. Reconciliation is the only mutable metadata on a posted line. There are no business-record deletion endpoints.

Starter chart (a neutral example, not SKR03/SKR04 or a prescribed Syrian chart): cash 1000, bank 1010, receivables 1100, input tax 1500, payables 2000, output tax 2100, opening equity 3000, revenue 4000, operating expense 5000, commission expense 5100. Customize names and add accounts with an accountant before real use.

## API and permissions

All endpoints: `/api/v1/finance`, requiring enabled `finance` module and `finance.view`.

| Method | Path | Additional permission |
|---|---|---|
| GET | `/accounts`, `/entries`, `/entries/{id}`, `/sources?currency_code=EUR` | — |
| POST | `/setup` (`currency_code`) | `finance.manage` |
| POST / PUT | `/accounts`, `/accounts/{id}` | `finance.manage` |
| POST | `/entries` (UUID key, kind, currency, date, description, reference, lines) | `finance.manage` |
| POST | `/entries/{id}/status` (`posted` / `cancelled`) | `finance.post` |
| POST | `/entries/{id}/reverse` (date, description/reason) | `finance.post` |
| POST | `/sources/invoice/{id}`, `/sources/payment/{id}` (cash account for payment) | `finance.post` |
| GET | `/report?currency_code=EUR&from=2026-01-01&to=2026-11-01[&format=csv]` | — |
| GET | `/accounts/{id}/ledger?from=...&to=...[&unmatched=1]` | — |
| PUT | `/lines/{id}/reconciliation` (date + statement reference; null date unmatches) | `finance.reconcile` |
| POST | `/period/close` (`closed_through`) | `finance.close` |

Entries and sources paginate 20 rows; statements 30. Dates use `YYYY-MM-DD`. JSON money values are decimal strings. No exchange-rate conversion or cross-currency totals are supplied.

## Upgrade

Back up any real database and test the restore before a production migration. The additive migration creates four tables and does not rewrite existing sales or inventory records.

```powershell
cd backend
php artisan migrate
php artisan db:seed --class=AuthorizationSeeder
php artisan optimize:clear
cd ../frontend
npm run build
```

Existing invoices are not bulk-posted during migration. Choose an opening date and process historical sources deliberately before closing a period. Local demonstration commands use `--env=preview`, guarded to `business_saas_preview` when preparing test data. Never seed demonstration records into a customer database.

## Languages and deployment

Language selection is available before login and in the workspace; it persists in the browser. Arabic sets RTL. Shared UI label dictionaries cover existing administrative forms; new finance screens have explicit three-language text. Free-text customer data is preserved. Server validation messages and some internal permission codes remain English. Invoice PDF supports `locale=ar|en|de` with German number separators.

Development: Angular at 4200 proxies API requests to this project's backend at 8001. Port 8000 may belong to another project and is untouched. Production: same-origin `/api/v1` behind a configured web server; no public deployment is performed by this phase.

## Later extensions

Bank API ingestion, wallets, commissions calculated from agreements, supplier invoice/credit-note workflows, FX, inventory valuation/COGS, automated stock deduction on sales, payroll, tax returns, statutory account exports and country-specific electronic invoicing remain separate work. Phase-5 diagram classes such as Wallet and TaxRule were conceptual proposals, not mandatory implementations or claims of legal compliance.
