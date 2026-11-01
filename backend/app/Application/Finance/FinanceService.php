<?php

namespace App\Application\Finance;

use App\Application\Audit\AuditLogger;
use App\Domain\Tenancy\TenantContext;
use App\Models\Currency;
use App\Models\FinanceAccount;
use App\Models\FinancePeriod;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\SalesDocument;
use App\Models\SalesPayment;
use App\Models\Tenant;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class FinanceService
{
    public const DEFAULTS = [
        ['1000', 'Cash / الصندوق / Kasse', 'asset', true],
        ['1010', 'Bank / البنك / Bank', 'asset', true],
        ['1100', 'Receivables / ذمم العملاء / Forderungen', 'asset', false],
        ['1500', 'Input tax / ضريبة المدخلات / Vorsteuer', 'asset', false],
        ['2000', 'Payables / الذمم الدائنة / Verbindlichkeiten', 'liability', false],
        ['2100', 'Output tax / ضريبة المخرجات / Umsatzsteuer', 'liability', false],
        ['3000', 'Opening equity / رأس المال الافتتاحي / Anfangskapital', 'equity', false],
        ['4000', 'Revenue / الإيرادات / Erlöse', 'revenue', false],
        ['5000', 'Operating expenses / المصروفات / Betriebsausgaben', 'expense', false],
        ['5100', 'Commissions / العمولات / Provisionen', 'expense', false],
    ];

    public function __construct(private AuditLogger $audit) {}

    public function lock(): FinancePeriod
    {
        Tenant::query()->whereKey(app(TenantContext::class)->id())->lockForUpdate()->firstOrFail();

        return FinancePeriod::query()->firstOrCreate([], ['last_number' => 0]);
    }

    public function setup(string $currencyCode, Request $request): void
    {
        DB::transaction(function () use ($currencyCode, $request): void {
            $this->lock();
            $currency = $this->currency($currencyCode);
            foreach (self::DEFAULTS as [$code, $name, $type, $cash]) {
                FinanceAccount::query()->firstOrCreate(['code' => $code, 'currency_code' => $currencyCode], [
                    'public_id' => (string) Str::uuid(), 'name' => $name, 'type' => $type,
                    'currency_precision' => $currency->decimal_places, 'is_cash' => $cash, 'is_active' => true,
                ]);
            }
            $this->audit->record('finance.accounts.initialized', $request, metadata: ['currency' => $currencyCode]);
        }, 3);
    }

    public function saveAccount(array $data, Request $request, ?string $id): FinanceAccount
    {
        return DB::transaction(function () use ($data, $request, $id) {
            $this->lock();
            $currency = $this->currency($data['currency_code']);
            $account = $id ? FinanceAccount::query()->where('public_id', $id)->firstOrFail() : new FinanceAccount;
            $used = $id && JournalLine::query()->where('account_id', $account->id)->exists();
            $this->require(! $data['is_cash'] || $data['type'] === 'asset', 'Cash and bank accounts must be assets.');
            if ($used) {
                foreach (['code', 'currency_code', 'type', 'is_cash'] as $field) {
                    $this->require($data[$field] === $account->$field, 'Used account classification and currency cannot change.');
                }
            }
            $this->require(! FinanceAccount::query()->where('currency_code', $data['currency_code'])->where('code', $data['code'])->when($id, fn ($q) => $q->whereKeyNot($account->id))->exists(), 'Account code already exists in this currency.');
            $account->fill([...$data, 'currency_precision' => $currency->decimal_places]);
            if (! $id) {
                $account->public_id = (string) Str::uuid();
            }
            $account->save();
            $this->audit->record('finance.account.saved', $request, FinanceAccount::class, $account->id);

            return $account;
        }, 3);
    }

    public function create(array $data, Request $request): JournalEntry
    {
        return DB::transaction(function () use ($data, $request) {
            $this->lock();
            if ($existing = JournalEntry::query()->where('idempotency_key', $data['idempotency_key'])->first()) {
                abort_unless($existing->request_hash === $this->hash($data), 409, 'Request key already used with different details.');

                return $existing;
            }

            return $this->draft($data, $request);
        }, 3);
    }

    private function draft(array $data, Request $request, array $source = []): JournalEntry
    {
        $currency = $this->currency($data['currency_code']);
        $this->openDate($data['entry_date']);
        $lines = $this->validatedLines($data['lines'], $currency, isset($source['reversal_of_id']));
        $period = FinancePeriod::query()->firstOrFail();
        $period->increment('last_number');
        $entry = JournalEntry::query()->create([
            ...$source, 'public_id' => (string) Str::uuid(), 'number' => sprintf('JRN-%06d', $period->last_number),
            'kind' => $data['kind'], 'status' => 'draft', 'entry_date' => $data['entry_date'],
            'currency_code' => $currency->code, 'currency_precision' => $currency->decimal_places,
            'description' => $data['description'], 'reference' => $data['reference'] ?? null,
            'idempotency_key' => $data['idempotency_key'], 'request_hash' => $this->hash($data), 'created_by' => $request->user()->id,
        ]);
        foreach ($lines as $line) {
            $entry->lines()->create(['public_id' => (string) Str::uuid(), ...$line]);
        }
        $this->audit->record('finance.entry.created', $request, JournalEntry::class, $entry->id, ['number' => $entry->number]);

        return $entry;
    }

    public function transition(string $id, string $status, Request $request): JournalEntry
    {
        return DB::transaction(function () use ($id, $status, $request) {
            $this->lock();
            $entry = JournalEntry::query()->where('public_id', $id)->lockForUpdate()->firstOrFail();
            if ($entry->status === $status) {
                return $entry;
            }
            $this->require($entry->status === 'draft', 'Only drafts may be posted or cancelled.');
            $this->openDate($entry->entry_date);
            if ($status === 'posted') {
                $lines = $entry->lines()->with('account')->get()->map(fn ($l) => ['account_id' => $l->account->public_id, 'debit' => $l->debit, 'credit' => $l->credit])->all();
                $this->validatedLines($lines, $this->currency($entry->currency_code));
                $entry->posted_by = $request->user()->id;
                $entry->posted_at = now();
            }
            $entry->status = $status;
            $entry->save();
            $this->audit->record('finance.entry.'.$status, $request, JournalEntry::class, $entry->id);

            return $entry;
        }, 3);
    }

    public function reverse(string $id, array $data, Request $request): JournalEntry
    {
        return DB::transaction(function () use ($id, $data, $request) {
            $this->lock();
            $entry = JournalEntry::query()->where('public_id', $id)->lockForUpdate()->firstOrFail();
            if ($existing = $entry->reversal()->first()) {
                abort_unless($existing->entry_date === $data['entry_date'] && $existing->description === $data['description'], 409, 'Entry already reversed with different details.');

                return $existing;
            }
            $this->require($entry->status === 'posted' && ! $entry->reversal_of_id, 'Only original posted entries may be reversed.');
            $this->require($data['entry_date'] >= $entry->entry_date, 'Reversal cannot predate the original entry.');
            $this->require(! $entry->lines()->whereNotNull('reconciled_at')->exists(), 'Remove statement matching before reversing.');
            if ($entry->sales_document_id) {
                $this->require(! JournalEntry::query()->whereIn('sales_payment_id', SalesPayment::query()->where('document_id', $entry->sales_document_id)->select('id'))->whereDoesntHave('reversal')->exists(), 'Reverse the linked collections first.');
            }
            $lines = $entry->lines()->with('account')->get()->map(fn ($l) => ['account_id' => $l->account->public_id, 'debit' => $l->credit, 'credit' => $l->debit])->all();
            // Historical accounts can be inactive; only reversals may reuse them.
            $reverse = $this->draft([
                'kind' => 'reversal', 'currency_code' => $entry->currency_code, 'entry_date' => $data['entry_date'],
                'description' => $data['description'], 'reference' => $entry->number,
                'idempotency_key' => (string) Str::uuid(), 'lines' => $lines,
            ], $request, ['reversal_of_id' => $entry->id]);
            $reverse->update(['status' => 'posted', 'posted_by' => $request->user()->id, 'posted_at' => now()]);
            $this->audit->record('finance.entry.reversed', $request, JournalEntry::class, $entry->id, ['reversal' => $reverse->public_id]);

            return $reverse;
        }, 3);
    }

    public function bookSales(string $kind, string $id, array $data, Request $request): JournalEntry
    {
        return DB::transaction(function () use ($kind, $id, $data, $request) {
            $this->lock();
            $payment = $kind === 'payment' ? SalesPayment::query()->where('public_id', $id)->firstOrFail() : null;
            $doc = SalesDocument::query()->when($payment, fn ($q) => $q->whereKey($payment->document_id), fn ($q) => $q->where('public_id', $id))->lockForUpdate()->firstOrFail();
            if ($payment) {
                $payment->refresh();
                $this->require(! $payment->voided_at, 'Voided payments cannot be booked.');
            }
            $field = $payment ? 'sales_payment_id' : 'sales_document_id';
            $sourceId = $payment?->id ?? $doc->id;
            if ($existing = JournalEntry::query()->where($field, $sourceId)->first()) {
                abort_if($existing->reversal()->exists(), 409, 'Source already reversed. Use a documented manual correction.');
                if ($payment) {
                    $this->require($existing->lines()->whereHas('account', fn ($q) => $q->where('public_id', $data['cash_account_id']))->exists(), 'Payment already booked to another cash account.');
                }

                return $existing;
            }
            $this->require($doc->kind === 'invoice' && in_array($doc->status, ['issued', 'partially_paid', 'paid'], true), 'Only issued invoices can be booked.');
            $account = fn ($code) => FinanceAccount::query()->where('currency_code', $doc->currency_code)->where('code', $code)->firstOrFail();
            $receivable = $account('1100');
            $this->require($receivable->type === 'asset' && ! $receivable->is_cash, 'Account 1100 must be a receivables asset.');
            $lines = [];
            if ($payment) {
                $this->require(JournalEntry::query()->where('sales_document_id', $doc->id)->whereDoesntHave('reversal')->exists(), 'Book the invoice before its collection.');
                $cash = FinanceAccount::query()->where('public_id', $data['cash_account_id'])->firstOrFail();
                $this->require($cash->is_cash && $cash->type === 'asset', 'Choose a cash or bank account.');
                $lines = [
                    ['account_id' => $cash->public_id, 'debit' => $payment->amount, 'credit' => '0'],
                    ['account_id' => $receivable->public_id, 'debit' => '0', 'credit' => $payment->amount],
                ];
            } else {
                $this->require(BigDecimal::of($doc->total)->isGreaterThan(0), 'Zero-value invoices do not require a ledger entry.');
                $net = BigDecimal::of($doc->total)->minus($doc->tax_total);
                $lines[] = ['account_id' => $receivable->public_id, 'debit' => $doc->total, 'credit' => '0'];
                if ($net->isGreaterThan(0)) {
                    $revenue = $account('4000');
                    $this->require($revenue->type === 'revenue', 'Account 4000 must be revenue.');
                    $lines[] = ['account_id' => $revenue->public_id, 'debit' => '0', 'credit' => (string) $net];
                }
                if (BigDecimal::of($doc->tax_total)->isGreaterThan(0)) {
                    $tax = $account('2100');
                    $this->require($tax->type === 'liability', 'Account 2100 must be a tax liability.');
                    $lines[] = ['account_id' => $tax->public_id, 'debit' => '0', 'credit' => $doc->tax_total];
                }
            }
            $entry = $this->draft([
                'kind' => $payment ? 'collection' : 'invoice', 'currency_code' => $doc->currency_code,
                'entry_date' => $payment?->paid_at ?? $doc->issue_date,
                'description' => ($payment ? 'Collection · ' : 'Invoice · ').$doc->number,
                'reference' => $payment?->reference ?? $doc->number,
                'idempotency_key' => (string) Str::uuid(), 'lines' => $lines,
            ], $request, [$field => $sourceId]);
            $entry->update(['status' => 'posted', 'posted_by' => $request->user()->id, 'posted_at' => now()]);
            $this->audit->record('finance.sales.booked', $request, JournalEntry::class, $entry->id, ['source' => $id]);

            return $entry;
        }, 3);
    }

    public function reconcile(string $id, array $data, Request $request): JournalLine
    {
        return DB::transaction(function () use ($id, $data, $request) {
            $this->lock();
            $line = JournalLine::query()->with(['entry', 'account'])->where('public_id', $id)->lockForUpdate()->firstOrFail();
            $this->require($line->entry->status === 'posted' && ! $line->entry->reversal_of_id && ! $line->entry->reversal()->exists() && $line->account->is_cash, 'Only unreversed posted cash or bank lines may be matched.');
            $this->require(! $data['reconciled_at'] || $data['reconciled_at'] >= $line->entry->entry_date, 'Statement date cannot predate the entry.');
            $line->update([...$data, 'reconciled_by' => $data['reconciled_at'] ? $request->user()->id : null]);
            $this->audit->record('finance.line.reconciled', $request, JournalLine::class, $line->id, $data);

            return $line;
        }, 3);
    }

    public function close(array $data, Request $request): FinancePeriod
    {
        return DB::transaction(function () use ($data, $request) {
            $period = $this->lock();
            $this->require(! $period->closed_through || $data['closed_through'] >= $period->closed_through, 'Closed periods cannot be reopened.');
            $this->require(! JournalEntry::query()->where('status', 'draft')->where('entry_date', '<=', $data['closed_through'])->exists(), 'Post or cancel the drafts in this period first.');
            $period->update(['closed_through' => $data['closed_through']]);
            $this->audit->record('finance.period.closed', $request, metadata: $data);

            return $period;
        }, 3);
    }

    private function currency(string $code): Currency
    {
        $currency = Currency::query()->where('code', $code)->where('is_active', true)->firstOrFail();
        $this->require($currency->decimal_places <= 4, 'Supported precision is zero to four decimal places.');

        return $currency;
    }

    private function openDate(string $date): void
    {
        $closed = FinancePeriod::query()->value('closed_through');
        $this->require(! $closed || $date > $closed, 'This accounting period is closed.');
        $this->require($date <= now()->toDateString(), 'Future posting is not allowed.');
    }

    private function validatedLines(array $lines, Currency $currency, bool $allowInactive = false): array
    {
        $debits = BigDecimal::zero();
        $credits = BigDecimal::zero();
        $result = [];
        $this->require(count($lines) >= 2, 'At least two lines are required.');
        foreach ($lines as $line) {
            $account = FinanceAccount::query()->where('public_id', $line['account_id'])->firstOrFail();
            $this->require(($allowInactive || $account->is_active) && $account->currency_code === $currency->code && $account->currency_precision === $currency->decimal_places, 'Every account must be active and use the entry currency and precision.');
            $debit = BigDecimal::of((string) $line['debit']);
            $credit = BigDecimal::of((string) $line['credit']);
            $this->require($debit->isGreaterThanOrEqualTo(0) && $credit->isGreaterThanOrEqualTo(0) && ($debit->isPositive() xor $credit->isPositive()), 'Each line must have exactly one positive debit or credit.');
            foreach ([$debit, $credit] as $amount) {
                $this->require($amount->isLessThanOrEqualTo('9999999999999') && $amount->isEqualTo($amount->toScale($currency->decimal_places, RoundingMode::Down)), 'Amount exceeds currency precision or limit.');
            }
            $debits = $debits->plus($debit);
            $credits = $credits->plus($credit);
            $result[] = ['account_id' => $account->id, 'debit' => (string) $debit, 'credit' => (string) $credit];
        }
        $this->require($debits->isPositive() && $debits->isEqualTo($credits), 'Total debits must equal total credits.');

        return $result;
    }

    private function hash(array $data): string
    {
        $sort = function (array $value) use (&$sort): array {
            if (! array_is_list($value)) {
                ksort($value);
            }

            return array_map(fn ($item) => is_array($item) ? $sort($item) : $item, $value);
        };

        return hash('sha256', json_encode($sort($data), JSON_THROW_ON_ERROR));
    }

    private function require(bool $condition, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages(['finance' => $message]);
        }
    }
}
