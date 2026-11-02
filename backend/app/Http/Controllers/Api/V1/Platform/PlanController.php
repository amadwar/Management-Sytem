<?php

namespace App\Http\Controllers\Api\V1\Platform;

use App\Application\Audit\AuditLogger;
use App\Application\Platform\TenantAccess;
use App\Http\Controllers\Controller;
use App\Models\Plan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class PlanController extends Controller
{
    public function index()
    {
        return response()->json(['data' => Plan::query()->orderByDesc('is_active')->orderBy('monthly_price')->get()]);
    }

    private function validatePlan(Request $request, bool $create): array
    {
        $required = $create ? 'required' : 'sometimes';

        return $request->validate([
            'name' => [$required, 'string', 'max:150'],
            'code' => [$create ? 'required' : 'prohibited', 'alpha_dash', 'max:100', 'unique:plans,code'],
            'description' => ['nullable', 'string', 'max:2000'],
            'monthly_price' => [$required, 'numeric', 'min:0', 'max:999999999999.99', 'decimal:0,2'],
            'annual_price' => [$required, 'numeric', 'min:0', 'max:999999999999.99', 'decimal:0,2'],
            'currency_code' => [$required, Rule::exists('currencies', 'code')->where(fn ($query) => $query->where('is_active', true)->where('decimal_places', '<=', 2))],
            'modules' => [$required, 'array', 'max:4'], 'modules.*' => ['distinct', Rule::in(TenantAccess::MODULES)],
            'trial_days' => [$required, 'integer', 'between:14,30'],
            'users_limit' => ['nullable', 'integer', 'min:1', 'max:1000000'], 'branches_limit' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'is_active' => ['sometimes', 'boolean'], 'version' => [$create ? 'prohibited' : 'required', 'integer', 'min:1'],
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validatePlan($request, true);
        $plan = DB::transaction(function () use ($request, $data) {
            $plan = Plan::query()->create([...$data, 'public_id' => (string) Str::uuid()]);
            app(AuditLogger::class)->record('platform.plan.created', $request, Plan::class, $plan->id, ['values' => $data]);

            return $plan;
        });

        return response()->json(['data' => $plan], 201);
    }

    public function update(Request $request, string $plan)
    {
        $data = $this->validatePlan($request, false);
        $model = DB::transaction(function () use ($request, $plan, $data) {
            $model = Plan::query()->where('public_id', $plan)->lockForUpdate()->firstOrFail();
            abort_unless($model->version === $data['version'], 409, 'Dieser Tarif wurde inzwischen geändert. Bitte neu laden.');
            $before = $model->toArray();
            $model->update([...$data, 'version' => $model->version + 1]);
            app(AuditLogger::class)->record('platform.plan.updated', $request, Plan::class, $model->id, ['before' => $before, 'after' => $model->toArray()]);

            return $model;
        });

        return response()->json(['data' => $model]);
    }
}
