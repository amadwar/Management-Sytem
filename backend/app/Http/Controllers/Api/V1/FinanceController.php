<?php

namespace App\Http\Controllers\Api\V1;

use App\Application\Finance\FinanceService;
use App\Application\Finance\FinancialReports;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\JournalEntryRequest;
use App\Http\Resources\Api\V1\JournalEntryResource;
use App\Models\FinanceAccount;
use App\Models\FinancePeriod;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\SalesDocument;
use Brick\Math\BigDecimal;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class FinanceController extends Controller
{
    public function __construct(private FinanceService $service, private FinancialReports $reports) {}

    public function accounts(Request $request)
    {
        return response()->json(['data' => FinanceAccount::query()->orderBy('currency_code')->orderBy('code')->get()->map(fn ($a) => [
            'id' => $a->public_id, ...$a->only(['code', 'name', 'type', 'currency_code', 'currency_precision', 'is_cash', 'is_active']),
        ]), 'closed_through' => FinancePeriod::query()->value('closed_through'),
            'capabilities' => collect(['manage', 'post', 'reconcile', 'close'])->mapWithKeys(fn ($code) => [$code => $request->user()->hasPermission('finance.'.$code)])]);
    }

    public function setup(Request $request)
    {
        $data = $request->validate(['currency_code' => ['required', Rule::exists('currencies', 'code')->where('is_active', true)]]);
        $this->service->setup($data['currency_code'], $request);

        return $this->accounts($request);
    }

    public function saveAccount(Request $request, ?string $account = null)
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:30', 'regex:/^[A-Za-z0-9_-]+$/'],
            'name' => ['required', 'string', 'max:255'], 'type' => ['required', Rule::in(['asset', 'liability', 'equity', 'revenue', 'expense'])],
            'currency_code' => ['required', 'string', 'size:3'], 'is_cash' => ['required', 'boolean'], 'is_active' => ['required', 'boolean'],
        ]);
        $this->service->saveAccount($data, $request, $account);

        return $this->accounts($request);
    }

    public function entries(Request $request)
    {
        $data = $request->validate([
            'currency_code' => ['nullable', 'string', 'size:3'], 'status' => ['nullable', Rule::in(['draft', 'posted', 'cancelled'])],
            'search' => ['nullable', 'string', 'max:100'], 'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $query = JournalEntry::query()->with(['lines.account', 'reversal'])->orderByDesc('id');
        foreach (['currency_code', 'status'] as $filter) {
            $query->when($data[$filter] ?? null, fn ($q, $v) => $q->where($filter, $v));
        }
        $query->when($data['search'] ?? null, fn ($q, $v) => $q->where(fn ($q) => $q->whereLike('number', '%'.$v.'%')->orWhereLike('description', '%'.$v.'%')));

        return JournalEntryResource::collection($query->paginate(20));
    }

    public function show(string $entry)
    {
        return new JournalEntryResource(JournalEntry::query()->with(['lines.account', 'reversal'])->where('public_id', $entry)->firstOrFail());
    }

    public function store(JournalEntryRequest $request)
    {
        return new JournalEntryResource($this->service->create($request->validated(), $request)->load(['lines.account', 'reversal']));
    }

    public function transition(Request $request, string $entry)
    {
        $data = $request->validate(['status' => ['required', Rule::in(['posted', 'cancelled'])]]);

        return new JournalEntryResource($this->service->transition($entry, $data['status'], $request)->load(['lines.account', 'reversal']));
    }

    public function reverse(Request $request, string $entry)
    {
        $data = $request->validate(['entry_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'], 'description' => ['required', 'string', 'max:500']]);

        return new JournalEntryResource($this->service->reverse($entry, $data, $request)->load(['lines.account', 'reversal']));
    }

    public function sources(Request $request)
    {
        $data = $request->validate(['currency_code' => ['required', 'string', 'size:3'], 'search' => ['nullable', 'string', 'max:100']]);
        $page = SalesDocument::query()->where('currency_code', $data['currency_code'])->where('kind', 'invoice')->whereIn('status', ['issued', 'partially_paid', 'paid'])
            ->when($data['search'] ?? null, fn ($q, $v) => $q->whereLike('number', '%'.$v.'%'))
            ->with('payments')->orderByDesc('id')->paginate(20);
        $entries = JournalEntry::query()->with('reversal')->where(fn ($q) => $q->whereIn('sales_document_id', $page->pluck('id'))->orWhereIn('sales_payment_id', $page->getCollection()->flatMap(fn ($d) => $d->payments->pluck('id'))))->get();
        $state = fn ($entry) => $entry ? ($entry->reversal ? 'reversed' : 'posted') : 'unbooked';
        $page->setCollection($page->getCollection()->map(function ($doc) use ($entries, $state) {
            $paid = BigDecimal::zero();
            foreach ($doc->payments as $p) {
                if (! $p->voided_at) {
                    $paid = $paid->plus($p->amount);
                }
            }
            $outstanding = BigDecimal::of($doc->total)->minus($paid);

            return ['id' => $doc->public_id, 'number' => $doc->number, 'customer' => $doc->customer_snapshot['name'] ?? '',
                'issue_date' => $doc->issue_date, 'due_date' => $doc->due_date, 'total' => $doc->total, 'balance' => (string) $outstanding,
                'overdue' => $outstanding->isPositive() && $doc->due_date && $doc->due_date < now()->toDateString(),
                'booking_status' => $state($entries->firstWhere('sales_document_id', $doc->id)),
                'payments' => $doc->payments->map(fn ($p) => ['id' => $p->public_id, ...$p->only(['amount', 'paid_at', 'method', 'reference']), 'booking_status' => $p->voided_at ? 'voided' : $state($entries->firstWhere('sales_payment_id', $p->id))])];
        }));

        return response()->json(['data' => $page->items(), 'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()]]);
    }

    public function book(Request $request, string $kind, string $source)
    {
        $data = $request->validate(['cash_account_id' => [Rule::requiredIf($kind === 'payment'), 'nullable', 'uuid']]);

        return new JournalEntryResource($this->service->bookSales($kind, $source, $data, $request)->load(['lines.account', 'reversal']));
    }

    private function dates(Request $request): array
    {
        return $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
    }

    public function report(Request $request)
    {
        $dates = $this->dates($request);
        $data = $request->validate(['currency_code' => ['required', Rule::exists('currencies', 'code')]]);
        $report = $this->reports->trialBalance($data['currency_code'], $dates['from'], $dates['to']);
        if ($request->query('format') === 'csv') {
            return response()->streamDownload(function () use ($report): void {
                $out = fopen('php://output', 'w');
                fwrite($out, "\xEF\xBB\xBF");
                fputcsv($out, ['Currency', 'From', 'To', 'Code', 'Account', 'Type', 'Opening (debit-credit)', 'Debits', 'Credits', 'Closing (debit-credit)'], escape: '');
                foreach ($report['accounts'] as $row) {
                    $safe = fn ($v) => preg_match('/^[\s]*[=+\-@\t\r]/u', $v) ? "'".$v : $v;
                    fputcsv($out, [$report['currency_code'], $report['from'], $report['to'], $safe($row['code']), $safe($row['name']), $row['type'], $row['opening'], $row['debit'], $row['credit'], $row['closing']], escape: '');
                }
                fclose($out);
            }, 'finance-trial-balance.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        return response()->json(['data' => $report]);
    }

    public function ledger(Request $request, string $account)
    {
        return $this->reports->snapshot(fn () => $this->ledgerSnapshot($request, $account));
    }

    private function ledgerSnapshot(Request $request, string $account)
    {
        $dates = $this->dates($request);
        $record = FinanceAccount::query()->where('public_id', $account)->firstOrFail();
        $query = JournalLine::query()->where('account_id', $record->id)->whereHas('entry', fn ($q) => $q->where('status', 'posted')->whereBetween('entry_date', [$dates['from'], $dates['to']]))
            ->with('entry')->orderBy('id');
        if ($request->boolean('unmatched')) {
            $query->whereNull('reconciled_at')->whereHas('entry', fn ($q) => $q->whereNull('reversal_of_id')->whereDoesntHave('reversal'));
        }
        $page = $query->paginate(30);

        return response()->json(['data' => $page->getCollection()->map(fn ($l) => [
            'id' => $l->public_id, 'entry_id' => $l->entry->public_id, 'number' => $l->entry->number,
            'entry_date' => $l->entry->entry_date, 'description' => $l->entry->description,
            'can_reconcile' => $record->is_cash && ! $l->entry->reversal_of_id && ! $l->entry->reversal()->exists(),
            ...$l->only(['debit', 'credit', 'reconciled_at', 'statement_reference']),
        ]), 'opening' => $this->reports->opening($record, $dates['from']), 'currency_code' => $record->currency_code,
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()]]);
    }

    public function reconcile(Request $request, string $line)
    {
        $data = $request->validate([
            'reconciled_at' => ['present', 'nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'statement_reference' => ['nullable', 'required_with:reconciled_at', 'string', 'max:255'],
        ]);
        if (! $data['reconciled_at']) {
            $data['statement_reference'] = null;
        }
        $this->service->reconcile($line, $data, $request);

        return response()->json(['data' => ['saved' => true]]);
    }

    public function close(Request $request)
    {
        $data = $request->validate(['closed_through' => ['required', 'date_format:Y-m-d', 'before_or_equal:today']]);
        $period = $this->service->close($data, $request);

        return response()->json(['data' => ['closed_through' => $period->closed_through]]);
    }
}
