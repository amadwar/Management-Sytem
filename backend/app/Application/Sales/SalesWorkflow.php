<?php

namespace App\Application\Sales;

use App\Application\Audit\AuditLogger;
use App\Application\Finance\FinanceService;
use App\Domain\Sales\DocumentKind;
use App\Domain\Sales\DocumentTotals;
use App\Domain\Tenancy\TenantContext;
use App\Models\CrmCustomer;
use App\Models\Currency;
use App\Models\FinancePeriod;
use App\Models\JournalEntry;
use App\Models\Organization;
use App\Models\SalesDocument;
use App\Models\SalesPayment;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class SalesWorkflow
{
    public function __construct(private DocumentTotals $calculator, private AuditLogger $audit) {}

    public function save(array $data, Request $request, ?string $id = null): SalesDocument
    {
        return DB::transaction(function () use ($data, $request, $id) {
            $doc = $id ? $this->locked($id) : null;
            if ($doc) {
                $this->version($doc, $data['version']);
                $this->require($doc->status === 'draft', 'Only drafts can be edited.');
                $this->require($doc->kind === $data['kind'], 'Document kind cannot change.');
            }
            $customer = CrmCustomer::query()->where('public_id', $data['customer_id'])->firstOrFail();
            $currency = Currency::query()->where('code', $data['currency_code'])->firstOrFail();
            $this->require($currency->decimal_places <= 4, 'Unsupported currency precision.');
            $totals = $this->calculator->calculate($data['lines'], $currency->decimal_places);
            $this->require(BigDecimal::of($totals['total'])->isLessThan('100000000000000'), 'Document total is too large.');
            $attributes = [
                'kind' => $data['kind'], 'customer_id' => $customer->id,
                'customer_snapshot' => $customer->only(['name', 'company_name', 'email', 'phone', 'address', 'postal_code', 'tax_number']),
                'seller_snapshot' => Organization::query()->first()?->only(['legal_name', 'display_name', 'email', 'phone', 'address', 'tax_number']) ?? ['display_name' => app(TenantContext::class)->tenant()->slug],
                'currency_code' => $currency->code, 'currency_precision' => $currency->decimal_places,
                'issue_date' => $data['issue_date'], 'due_date' => $data['due_date'] ?? null,
                'notes' => $data['notes'] ?? null, ...$totals,
            ];
            if ($doc) {
                $before = $doc->only(array_keys($attributes));
                $doc->update([...$attributes, 'version' => $doc->version + 1]);
                $this->event($doc, 'updated', $request, ['before' => $before, 'after' => $attributes]);
            } else {
                $doc = SalesDocument::query()->create([...$attributes, 'public_id' => (string) Str::uuid(), 'status' => 'draft',
                    'number' => $this->number(DocumentKind::from($data['kind'])), 'version' => 1]);
                $this->event($doc, 'created', $request, ['after' => $attributes]);
            }

            return $doc;
        }, 3);
    }

    public function transition(string $id, array $data, Request $request): SalesDocument
    {
        return DB::transaction(function () use ($id, $data, $request) {
            $doc = $this->locked($id);
            $this->version($doc, $data['version']);
            $this->require(in_array($data['status'], DocumentKind::from($doc->kind)->transitions($doc->status), true), 'Invalid status transition.');
            if ($data['status'] === 'cancelled') {
                $this->require(! JournalEntry::query()->where('sales_document_id', $doc->id)->whereDoesntHave('reversal')->exists(), 'Reverse the finance entry before cancelling this invoice.');
                $this->require(! $doc->payments()->whereNull('voided_at')->exists(), 'A paid invoice cannot be cancelled.');
                $this->require(! SalesDocument::query()->where('source_id', $doc->id)->where('status', '!=', 'cancelled')->exists(), 'Cancel the linked document first.');
            }
            $from = $doc->status;
            $status = $doc->kind === 'invoice' && $data['status'] === 'issued' && BigDecimal::of($doc->total)->isZero() ? 'paid' : $data['status'];
            $doc->update(['status' => $status, 'version' => $doc->version + 1]);
            $this->event($doc, 'status_changed', $request, ['from' => $from, 'to' => $doc->status]);

            return $doc;
        }, 3);
    }

    public function convert(string $id, Request $request): SalesDocument
    {
        return DB::transaction(function () use ($id, $request) {
            $source = $this->locked($id);
            $kind = match ($source->kind) {
                'quote' => DocumentKind::Order, 'order' => DocumentKind::Invoice, default => null
            };
            $this->require($kind !== null, 'Invoices cannot be converted.');
            $this->require(($source->kind === 'quote' && $source->status === 'accepted') || ($source->kind === 'order' && in_array($source->status, ['confirmed', 'fulfilled'], true)), 'Accept the quote or confirm the order first.');
            if ($existing = SalesDocument::query()->where('source_id', $source->id)->where('kind', $kind->value)->first()) {
                return $existing;
            }
            $doc = $source->replicate(['number', 'public_id', 'status', 'version', 'source_id', 'due_date']);
            $doc->forceFill(['public_id' => (string) Str::uuid(), 'number' => $this->number($kind), 'kind' => $kind->value,
                'status' => 'draft', 'version' => 1, 'source_id' => $source->id, 'issue_date' => now()->toDateString()])->save();
            $this->event($source, 'converted', $request, ['target' => $doc->public_id, 'number' => $doc->number]);
            $this->event($doc, 'created_from', $request, ['source' => $source->public_id, 'number' => $source->number]);

            return $doc;
        }, 3);
    }

    public function pay(string $id, array $data, Request $request): SalesDocument
    {
        return DB::transaction(function () use ($id, $data, $request) {
            $doc = $this->locked($id);
            if ($existing = SalesPayment::query()->where('idempotency_key', $data['idempotency_key'])->first()) {
                $this->require($existing->document_id === $doc->id && BigDecimal::of($existing->amount)->isEqualTo((string) $data['amount']) && $existing->paid_at === $data['paid_at'] && $existing->method === $data['method'] && $existing->reference === ($data['reference'] ?? null), 'Payment key already used with different details.');

                return $doc;
            }
            $this->require($doc->kind === 'invoice' && in_array($doc->status, ['issued', 'partially_paid'], true), 'Only issued invoices accept payments.');
            $amount = BigDecimal::of((string) $data['amount']);
            $this->require($amount->isGreaterThan(0), 'Payment must be positive.');
            $this->require($amount->isEqualTo($amount->toScale($doc->currency_precision, RoundingMode::Down)), 'Payment has too many decimal places.');
            $paid = $this->paid($doc);
            $this->require($amount->isLessThanOrEqualTo(BigDecimal::of($doc->total)->minus($paid)), 'Payment exceeds the outstanding balance.');
            $payment = $doc->payments()->create([...$data, 'public_id' => (string) Str::uuid()]);
            $doc->update(['status' => $paid->plus($amount)->isEqualTo($doc->total) ? 'paid' : 'partially_paid', 'version' => $doc->version + 1]);
            $this->event($doc, 'payment_recorded', $request, ['payment' => $payment->public_id, 'amount' => (string) $amount, 'method' => $payment->method]);

            return $doc;
        }, 3);
    }

    public function voidPayment(string $document, string $paymentId, array $data, Request $request): SalesDocument
    {
        return DB::transaction(function () use ($document, $paymentId, $data, $request) {
            // Same lock order as finance: tenant first, sales document second.
            app(FinanceService::class)->lock();
            $doc = $this->locked($document);
            $payment = $doc->payments()->where('public_id', $paymentId)->lockForUpdate()->firstOrFail();
            if ($payment->voided_at) {
                abort_unless($payment->void_date === $data['void_date'] && $payment->void_reason === $data['reason'], 409, 'Payment was already voided with different details.');

                return $doc;
            }
            $this->require($doc->kind === 'invoice' && $doc->status !== 'cancelled', 'Only an active invoice payment may be corrected.');
            $this->require($data['void_date'] >= $payment->paid_at, 'Correction cannot predate payment.');
            $closed = FinancePeriod::query()->value('closed_through');
            $this->require(! $closed || $data['void_date'] > $closed, 'Correction date is in a closed period.');
            $entry = JournalEntry::query()->where('sales_payment_id', $payment->id)->first();
            if ($entry) {
                abort_unless($request->user()->hasPermission('finance.post'), 403, 'Finance posting permission is required to correct a booked payment.');
                if ($reversal = $entry->reversal()->first()) {
                    $this->require($data['void_date'] >= $reversal->entry_date, 'Correction cannot predate the existing finance reversal.');
                } else {
                    app(FinanceService::class)->reverse($entry->public_id, ['entry_date' => $data['void_date'], 'description' => $data['reason']], $request);
                }
            }
            $payment->update(['voided_at' => now(), 'void_date' => $data['void_date'], 'void_reason' => $data['reason'], 'voided_by' => $request->user()->id]);
            $paid = $this->paid($doc);
            $doc->update(['status' => $paid->isZero() ? 'issued' : ($paid->isEqualTo($doc->total) ? 'paid' : 'partially_paid'), 'version' => $doc->version + 1]);
            $this->event($doc, 'payment_voided', $request, ['payment' => $payment->public_id, 'amount' => $payment->amount, 'reason' => $data['reason'], 'void_date' => $data['void_date']]);

            return $doc;
        }, 3);
    }

    private function paid(SalesDocument $doc): BigDecimal
    {
        $paid = BigDecimal::zero();
        foreach ($doc->payments()->whereNull('voided_at')->get() as $payment) {
            $paid = $paid->plus($payment->amount);
        }

        return $paid;
    }

    private function number(DocumentKind $kind): string
    {
        $key = ['tenant_id' => app(TenantContext::class)->id(), 'kind' => $kind->value, 'year' => (int) now()->format('Y')];
        DB::table('sales_sequences')->insertOrIgnore([...$key, 'last_number' => 0]);
        $row = DB::table('sales_sequences')->where($key)->lockForUpdate()->first();
        $next = $row->last_number + 1;
        DB::table('sales_sequences')->where('id', $row->id)->update(['last_number' => $next]);

        return sprintf('%s-%d-%06d', $kind->prefix(), $key['year'], $next);
    }

    private function locked(string $id): SalesDocument
    {
        return SalesDocument::query()->where('public_id', $id)->lockForUpdate()->firstOrFail();
    }

    private function version(SalesDocument $doc, int $version): void
    {
        abort_unless($doc->version === $version, 409, 'Document changed. Reload before saving.');
    }

    private function require(bool $condition, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages(['document' => $message]);
        }
    }

    private function event(SalesDocument $doc, string $action, Request $request, array $details): void
    {
        $doc->events()->create(['user_id' => $request->user()->id, 'action' => $action, 'details' => $details]);
        $this->audit->record('sales.document.'.$action, $request, SalesDocument::class, $doc->id, ['number' => $doc->number]);
    }
}
