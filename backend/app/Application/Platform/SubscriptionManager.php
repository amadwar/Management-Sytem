<?php

namespace App\Application\Platform;

use App\Models\Module;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\TenantModule;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class SubscriptionManager
{
    // Caller holds the tenant row lock. All timestamps are stored in UTC.
    public function assign(Tenant $tenant, Request $request): Subscription
    {
        $data = $request->validate([
            'plan_id' => ['required', 'uuid'], 'kind' => ['required', 'in:trial,paid'],
            'starts_at' => ['required', 'date_format:Y-m-d\TH:i:sP'],
            'ends_at' => ['required_if:kind,paid', 'nullable', 'date_format:Y-m-d\TH:i:sP'],
            'trial_days' => ['required_if:kind,trial', 'nullable', 'integer', 'between:14,30'],
            'request_key' => ['required', 'uuid'], 'reason' => ['required', 'string', 'max:1000'],
        ]);
        $hash = hash('sha256', json_encode($data));
        $existing = Subscription::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('request_key', $data['request_key'])->first();
        if ($existing) {
            abort_unless(hash_equals($existing->request_hash, $hash), 409, 'Diese Anfrage wurde bereits mit anderen Angaben verwendet.');

            return $existing;
        }
        $plan = Plan::query()->where('public_id', $data['plan_id'])->where('is_active', true)->lockForUpdate()->first();
        abort_unless($plan, 422, 'Der ausgewählte Tarif ist nicht mehr verfügbar.');
        $start = CarbonImmutable::parse($data['starts_at'])->utc();
        $end = $data['kind'] === 'trial' ? $start->addDays($data['trial_days']) : CarbonImmutable::parse($data['ends_at'])->utc();
        if ($end <= $start || $end <= now()) {
            throw ValidationException::withMessages(['ends_at' => ['Das Ende muss nach dem Beginn und in der Zukunft liegen.']]);
        }
        $overlap = Subscription::withoutGlobalScopes()->where('tenant_id', $tenant->id)->whereIn('status', ['active', 'trialing', 'paused'])->where('starts_at', '<', $end)->where('ends_at', '>', $start)->exists();
        abort_if($overlap, 422, 'Der Zeitraum überschneidet sich mit einem bestehenden Abonnement. Dieses zuerst beenden oder einen späteren Beginn wählen.');
        $subscription = Subscription::withoutGlobalScopes()->create([
            'public_id' => (string) Str::uuid(), 'tenant_id' => $tenant->id, 'plan_id' => $plan->id,
            'kind' => $data['kind'], 'status' => $data['kind'] === 'trial' ? 'trialing' : 'active',
            'starts_at' => $start, 'ends_at' => $end, 'trial_ends_at' => $data['kind'] === 'trial' ? $end : null,
            'auto_renew' => false, 'assigned_by' => $request->user()->id, 'request_key' => $data['request_key'],
            'request_hash' => $hash, 'reason' => $data['reason'],
            'plan_snapshot' => $plan->only(['name', 'code', 'modules', 'users_limit', 'branches_limit', 'monthly_price', 'annual_price', 'currency_code', 'version']),
        ]);
        $tenant->forceFill(['billing_enforced' => true])->save();
        foreach (Module::query()->whereIn('code', $plan->modules ?? [])->get() as $module) {
            TenantModule::withoutGlobalScopes()->firstOrCreate(['tenant_id' => $tenant->id, 'module_id' => $module->id], ['enabled' => true]);
        }

        return $subscription;
    }
}
