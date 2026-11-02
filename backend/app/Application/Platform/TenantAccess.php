<?php

namespace App\Application\Platform;

use App\Domain\Tenancy\Enums\TenantStatus;
use App\Models\Module;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\TenantModule;
use App\Models\TenantModuleOverride;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;

final class TenantAccess
{
    public const MODULES = ['crm', 'sales', 'inventory', 'finance'];

    public function state(Tenant $tenant): array
    {
        $now = now()->utc();
        $subscriptions = $tenant->relationLoaded('subscriptions') ? $tenant->subscriptions : Subscription::withoutGlobalScopes()->where('tenant_id', $tenant->id)->orderByDesc('starts_at')->get();
        $managed = $subscriptions->filter(fn ($s) => $s->plan_snapshot !== null);
        $current = $managed->first(fn ($s) => in_array($s->status, ['active', 'trialing', 'paused'], true) && $s->starts_at <= $now && $s->ends_at && $now < $s->ends_at);
        $future = $managed->filter(fn ($s) => in_array($s->status, ['active', 'trialing', 'paused'], true) && $s->starts_at > $now)->sortBy('starts_at')->first();
        $last = $managed->sortByDesc('ends_at')->first();
        $state = ! $tenant->billing_enforced ? 'legacy' : ($current ? ($current->status === 'paused' ? 'paused' : ($current->kind === 'trial' ? 'trial' : 'active')) : ($future ? 'scheduled' : ($last ? ($last->status === 'cancelled' ? 'cancelled' : 'expired') : 'unassigned')));
        if ($tenant->status !== TenantStatus::Active) {
            $state = $tenant->status->value;
        }
        $allowed = $tenant->status === TenantStatus::Active && (! $tenant->billing_enforced || ($current && $current->status !== 'paused'));
        $display = $current ?? $future ?? $last;

        return ['allowed' => (bool) $allowed, 'state' => $state, 'billing_enforced' => $tenant->billing_enforced,
            'subscription_id' => $display?->public_id, 'plan_name' => $display?->plan_snapshot['name'] ?? null,
            'starts_at' => $display?->starts_at?->toISOString(), 'ends_at' => $display?->ends_at?->toISOString(),
            'days_remaining' => $current?->ends_at ? max(0, (int) ceil($now->diffInSeconds($current->ends_at) / 86400)) : null,
            'snapshot' => $current?->plan_snapshot];
    }

    public function assertAllowed(Tenant $tenant): void
    {
        if (! $this->state($tenant)['allowed']) {
            throw new HttpResponseException(response()->json([
                'message' => 'Der Unternehmenszugang ist derzeit nicht freigeschaltet. Bitte wenden Sie sich an den Betreiber.',
                'code' => 'company_access_unavailable', 'access' => $this->publicState($tenant),
            ], 403));
        }
    }

    public function publicState(Tenant $tenant): array
    {
        $state = $this->state($tenant);
        unset($state['snapshot']);

        return $state;
    }

    public function moduleAllowed(Tenant $tenant, string $code): bool
    {
        $module = Module::query()->where('code', $code)->where('is_active', true)->first();
        if (! $module) {
            return false;
        }
        $state = $this->state($tenant);
        if (! $state['allowed']) {
            return false;
        }
        if ($module->is_core) {
            return true;
        }
        $override = TenantModuleOverride::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('module_id', $module->id)->first();

        return $override ? $override->enabled : (! $tenant->billing_enforced || in_array($code, $state['snapshot']['modules'] ?? [], true));
    }

    public function capabilities(Tenant $tenant): array
    {
        $modules = [];
        foreach (self::MODULES as $code) {
            $modules[$code] = $this->moduleAllowed($tenant, $code) && TenantModule::withoutGlobalScopes()->where('tenant_id', $tenant->id)->whereHas('module', fn ($q) => $q->where('code', $code))->where('enabled', true)->exists();
        }
        $blocked = DB::table('tenant_permission_blocks')->join('permissions', 'permissions.id', '=', 'tenant_permission_blocks.permission_id')->where('tenant_permission_blocks.tenant_id', $tenant->id)->pluck('permissions.code');

        return [...$this->publicState($tenant), 'modules' => $modules, 'blocked_permissions' => $blocked];
    }

    public function assertCapacity(Tenant $tenant, string $kind): void
    {
        $this->assertAllowed($tenant);
        $limit = $this->state($tenant)['snapshot'][$kind.'_limit'] ?? null;
        if ($tenant->billing_enforced && $limit !== null) {
            abort_if(DB::table($kind)->where('tenant_id', $tenant->id)->count() >= $limit, 422, 'Das im Tarif enthaltene Limit ist erreicht. Bitte kontaktieren Sie den Betreiber.');
        }
    }
}
