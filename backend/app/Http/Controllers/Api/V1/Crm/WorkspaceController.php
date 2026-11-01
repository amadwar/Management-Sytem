<?php

namespace App\Http\Controllers\Api\V1\Crm;

use App\Application\Audit\AuditLogger;
use App\Http\Controllers\Controller;
use App\Models\CrmCustomer;
use App\Models\CrmLead;
use App\Models\CrmOpportunity;
use App\Models\CrmTicket;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class WorkspaceController extends Controller
{
    private function model(Request $request): string
    {
        return $request->route('resource') === 'opportunities' ? CrmOpportunity::class : CrmTicket::class;
    }

    private function serialize($record): array
    {
        return [...$record->only(['title', 'stage', 'value', 'currency_code', 'probability', 'expected_close_date', 'description', 'type', 'status', 'priority', 'resolution']),
            'id' => $record->public_id, 'customer_id' => $record->customer?->public_id,
            'customer_name' => $record->customer?->name, 'updated_at' => $record->updated_at?->toISOString()];
    }

    public function index(Request $request)
    {
        $query = $this->model($request)::query()->with('customer')->latest('id');
        if ($search = trim((string) $request->query('search'))) {
            $query->where('title', 'like', '%'.$search.'%');
        }
        if ($status = $request->query('status')) {
            $query->where($request->route('resource') === 'opportunities' ? 'stage' : 'status', $status);
        }
        $page = $query->paginate(20);

        return response()->json(['data' => $page->getCollection()->map(fn ($r) => $this->serialize($r)), 'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()]]);
    }

    public function save(Request $request, AuditLogger $audit)
    {
        $opportunity = $request->route('resource') === 'opportunities';
        $rules = [
            'title' => ['required', 'string', 'max:255'],
            'customer_id' => ['required', 'uuid', Rule::exists('crm_customers', 'public_id')->where('tenant_id', $request->user()->tenant_id)],
            'description' => [$opportunity ? 'nullable' : 'required', 'string', 'max:5000'],
        ];
        $rules += $opportunity ? [
            'stage' => ['required', Rule::in(['new', 'qualified', 'proposal', 'negotiation', 'won', 'lost'])],
            'value' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999999'],
            'currency_code' => ['required', Rule::exists('currencies', 'code')],
            'probability' => ['required', 'integer', 'between:0,100'],
            'expected_close_date' => ['nullable', 'date_format:Y-m-d'],
        ] : [
            'type' => ['required', Rule::in(['ticket', 'complaint'])],
            'status' => ['required', Rule::in(['open', 'in_progress', 'resolved', 'closed'])],
            'priority' => ['required', Rule::in(['low', 'normal', 'high', 'urgent'])],
            'resolution' => ['required_if:status,resolved,closed', 'nullable', 'string', 'max:5000'],
        ];
        $data = $request->validate($rules);
        $data['customer_id'] = CrmCustomer::query()->where('public_id', $data['customer_id'])->firstOrFail()->id;

        return DB::transaction(function () use ($request, $data, $audit) {
            $model = $this->model($request);
            $id = $request->route('record');
            $record = $id ? $model::query()->where('public_id', $id)->lockForUpdate()->firstOrFail() : new $model;
            $before = $id ? $record->getAttributes() : [];
            $record->fill($data);
            if (! $id) {
                $record->public_id = (string) Str::uuid();
            }
            $record->save();
            $audit->record('crm.'.$request->route('resource').($id ? '.updated' : '.created'), $request, $model, $record->id, ['before' => $before, 'after' => $record->getAttributes()]);

            return response()->json(['data' => $this->serialize($record->load('customer'))], $id ? 200 : 201);
        });
    }

    public function report()
    {
        return response()->json(['data' => [
            'customers' => CrmCustomer::query()->count(),
            'customers_by_status' => CrmCustomer::query()->selectRaw('status, count(*) as count')->groupBy('status')->get()->toArray(),
            'leads_by_stage' => CrmLead::query()->selectRaw('stage, count(*) as count')->groupBy('stage')->get()->toArray(),
            'opportunities' => CrmOpportunity::query()->selectRaw('currency_code, stage, count(*) as count, sum(value) as value')->groupBy('currency_code', 'stage')->get()->toArray(),
            'tickets_by_status' => CrmTicket::query()->selectRaw('status, count(*) as count')->groupBy('status')->get()->toArray(),
        ]]);
    }

    public function export(Request $request, AuditLogger $audit)
    {
        // Materialize within tenant middleware; streamed callbacks run after TenantContext is cleared.
        $rows = CrmCustomer::query()->orderBy('id')->limit(10001)->get(['type', 'status', 'name', 'company_name', 'email', 'phone', 'address', 'source']);
        abort_if($rows->count() > 10000, 422, 'Export is limited to 10,000 customers.');
        $file = fopen('php://temp', 'r+');
        fwrite($file, "\xEF\xBB\xBF");
        fputcsv($file, ['type', 'status', 'name', 'company_name', 'email', 'phone', 'address', 'source'], ',', '"', '');
        foreach ($rows as $row) {
            $values = array_map(function ($value) {
                $value = (string) $value;

                return preg_match('/^[\s]*[=+@\-]/u', $value) ? "'".$value : $value;
            }, array_values($row->getAttributes()));
            fputcsv($file, $values, ',', '"', '');
        }
        rewind($file);
        $csv = stream_get_contents($file);
        fclose($file);
        $audit->record('crm.customers.exported', $request, metadata: ['count' => $rows->count()]);

        return response($csv, 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="customers.csv"', 'Cache-Control' => 'private, no-store']);
    }

    public function import(Request $request, AuditLogger $audit)
    {
        $request->validate(['csv' => ['required', 'string', 'max:2000000']]);
        if (strlen($request->input('csv')) > 2000000) {
            throw ValidationException::withMessages(['csv' => 'CSV must be no larger than 2 MB.']);
        }
        $file = fopen('php://temp', 'r+');
        fwrite($file, preg_replace('/^\xEF\xBB\xBF/', '', $request->string('csv')->toString()));
        rewind($file);
        $headers = fgetcsv($file, null, ',', '"', '');
        $expected = ['type', 'status', 'name', 'company_name', 'email', 'phone', 'address', 'source'];
        if ($headers !== $expected) {
            fclose($file);
            throw ValidationException::withMessages(['csv' => 'Use the template headers: '.implode(',', $expected)]);
        }
        $rows = [];
        $line = 1;
        $errors = [];
        while (($values = fgetcsv($file, null, ',', '"', '')) !== false) {
            $line++;
            if ($values === [null]) {
                continue;
            }
            if ($line > 501) {
                $errors['csv'][] = 'Maximum 500 rows per import.';
                break;
            }
            if (count($values) !== count($expected)) {
                $errors['csv'][] = "Row {$line}: incorrect column count.";

                continue;
            }
            $row = array_combine($expected, array_map(fn ($v) => $v === '' ? null : $v, $values));
            $validator = Validator::make($row, [
                'type' => ['required', Rule::in(['person', 'company'])], 'status' => ['required', Rule::in(['active', 'inactive', 'prospect', 'blocked'])],
                'name' => ['required', 'string', 'max:255'], 'company_name' => ['nullable', 'string', 'max:255'], 'email' => ['nullable', 'email', 'max:255'],
                'phone' => ['nullable', 'string', 'max:50'], 'address' => ['nullable', 'string', 'max:255'], 'source' => ['nullable', 'string', 'max:80'],
            ]);
            if ($validator->fails()) {
                $errors['csv'][] = "Row {$line}: ".implode(' ', $validator->errors()->all());
            }
            $rows[] = $row;
        }
        fclose($file);
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
        if (! $rows) {
            throw ValidationException::withMessages(['csv' => 'No customer rows found.']);
        }
        DB::transaction(function () use ($rows, $request, $audit) {
            foreach ($rows as $row) {
                CrmCustomer::query()->create(['public_id' => (string) Str::uuid(), ...$row]);
            }
            $audit->record('crm.customers.imported', $request, metadata: ['count' => count($rows)]);
        });

        return response()->json(['data' => ['imported' => count($rows)]], 201);
    }
}
