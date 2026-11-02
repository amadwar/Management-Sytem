<?php

namespace App\Http\Controllers\Api\V1\Platform;

use App\Application\Audit\AuditLogger;
use App\Application\Platform\SubscriptionManager;
use App\Application\Platform\TenantAccess;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Module;
use App\Models\Permission;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\TenantModule;
use App\Models\TenantModuleOverride;
use App\Models\TenantPermissionBlock;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class AccessController extends Controller
{
    public function overview(Request $request)
    {
        $access = app(TenantAccess::class);
        $companies = Tenant::query()->with(['organization', 'subscriptions'])->get();
        $states = $companies->map(fn ($t) => $access->publicState($t));

        return response()->json(['data' => [
            'total' => $companies->count(), 'active' => $states->where('allowed', true)->count(),
            'trials' => $states->where('state', 'trial')->count(), 'suspended' => $states->where('state', 'suspended')->count(),
            'legacy' => $states->where('state', 'legacy')->count(),
            'ending_soon' => $companies->filter(fn ($t) => ($s = $access->state($t))['allowed'] && $s['days_remaining'] !== null && $s['days_remaining'] <= 7)->map(fn ($t) => ['id' => $t->public_id, 'name' => $t->organization?->display_name ?? $t->slug, 'access' => $access->publicState($t)])->values(),
        ]]);
    }

    public function catalog()
    {
        return response()->json(['data' => [
            'modules' => Module::query()->whereIn('code', TenantAccess::MODULES)->get(['code', 'name', 'description', 'is_active']),
            'permissions' => Permission::query()->orderBy('module_code')->orderBy('code')->get(['id', 'code', 'name', 'module_code']),
            'currencies' => DB::table('currencies')->where('is_active', true)->where('decimal_places', '<=', 2)->orderBy('code')->get(['code', 'name']),
        ]]);
    }

    public function activity(Request $request)
    {
        $query = AuditLog::query()->where('action', 'like', 'platform.%')->leftJoin('users', 'users.id', '=', 'audit_logs.user_id')->select('audit_logs.*', 'users.name as actor_name');
        if ($request->filled('tenant')) {
            $tenant = Tenant::query()->where('public_id', $request->input('tenant'))->firstOrFail();
            $query->where('auditable_type', Tenant::class)->where('auditable_id', (string) $tenant->id);
        }

        return response()->json($query->orderByDesc('audit_logs.id')->paginate(30));
    }

    public function details(Tenant $tenant)
    {
        return response()->json(['data' => $this->detail($tenant)]);
    }

    public function detail(Tenant $tenant): array
    {
        $tenant->load(['organization', 'subscriptions']);
        $access = app(TenantAccess::class);

        return [
            'id' => $tenant->public_id, 'slug' => $tenant->slug, 'status' => $tenant->status->value,
            'version' => $tenant->platform_version, 'default_locale' => $tenant->default_locale, 'timezone' => $tenant->timezone,
            'organization' => $tenant->organization?->only(['legal_name', 'display_name', 'email', 'phone', 'address']),
            'access' => $access->capabilities($tenant), 'subscriptions' => $tenant->subscriptions,
            'module_overrides' => DB::table('tenant_module_overrides')->join('modules', 'modules.id', '=', 'tenant_module_overrides.module_id')->where('tenant_module_overrides.tenant_id', $tenant->id)->pluck('enabled', 'code'),
            'usage' => ['users' => DB::table('users')->where('tenant_id', $tenant->id)->count(), 'branches' => DB::table('branches')->where('tenant_id', $tenant->id)->count()],
        ];
    }

    public function change(Request $request, Tenant $tenant)
    {
        $data = $request->validate(['version' => ['required', 'integer', 'min:1'], 'action' => ['required', 'in:access,module,permission,subscription,subscription_status'], 'reason' => ['required', 'string', 'max:1000'], 'request_key' => ['required_if:action,subscription', 'nullable', 'uuid']]);
        DB::transaction(function () use ($request, $tenant, $data) {
            $tenant = Tenant::query()->lockForUpdate()->findOrFail($tenant->id);
            // A successful assignment may be retried after a lost response, using the same request key.
            if ($data['action'] === 'subscription' && Subscription::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('request_key', $request->input('request_key'))->exists()) {
                app(SubscriptionManager::class)->assign($tenant, $request);

                return;
            }
            abort_unless($tenant->platform_version === $data['version'], 409, 'Die Firma wurde inzwischen geändert. Aktuelle Daten laden und die Änderung erneut prüfen.');
            $before = app(TenantAccess::class)->publicState($tenant);
            switch ($data['action']) {
                case 'access':
                    $values = $request->validate(['status' => ['required', 'in:active,suspended,pending']]);
                    $tenant->update($values);
                    break;
                case 'module':
                    $values = $request->validate(['code' => ['required', 'in:crm,sales,inventory,finance'], 'mode' => ['required', 'in:inherit,on,off']]);
                    $module = Module::query()->where('code', $values['code'])->firstOrFail();
                    $query = TenantModuleOverride::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('module_id', $module->id);
                    if ($values['mode'] === 'inherit') {
                        $query->delete();
                    } else {
                        TenantModuleOverride::withoutGlobalScopes()->updateOrCreate(['tenant_id' => $tenant->id, 'module_id' => $module->id], ['enabled' => $values['mode'] === 'on']);
                        if ($values['mode'] === 'on') {
                            TenantModule::withoutGlobalScopes()->updateOrCreate(['tenant_id' => $tenant->id, 'module_id' => $module->id], ['enabled' => true]);
                        }
                    }
                    break;
                case 'permission':
                    $values = $request->validate(['code' => ['required', 'exists:permissions,code'], 'enabled' => ['required', 'boolean']]);
                    $permission = Permission::query()->where('code', $values['code'])->firstOrFail();
                    $query = TenantPermissionBlock::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('permission_id', $permission->id);
                    if ($values['enabled']) {
                        $query->delete();
                    } else {
                        TenantPermissionBlock::withoutGlobalScopes()->firstOrCreate(['tenant_id' => $tenant->id, 'permission_id' => $permission->id]);
                    }
                    break;
                case 'subscription':
                    $subscription = app(SubscriptionManager::class)->assign($tenant, $request);
                    $values = ['subscription' => $subscription->public_id, 'kind' => $subscription->kind, 'starts_at' => $subscription->starts_at, 'ends_at' => $subscription->ends_at, 'plan' => $subscription->plan_snapshot];
                    break;
                case 'subscription_status':
                    $values = $request->validate(['subscription_id' => ['required', 'uuid'], 'status' => ['required', 'in:paused,resumed,cancelled']]);
                    $subscription = Subscription::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('public_id', $values['subscription_id'])->firstOrFail();
                    abort_if($subscription->status === 'cancelled' || ! $subscription->plan_snapshot || $subscription->ends_at <= now(), 422, 'Dieses Abonnement ist bereits beendet. Bitte einen neuen Zeitraum zuweisen.');
                    abort_if($values['status'] === 'resumed' && $subscription->status !== 'paused', 422, 'Nur pausierte Abonnements können fortgesetzt werden.');
                    $subscription->update(['status' => match ($values['status']) {
                        'resumed' => $subscription->kind === 'trial' ? 'trialing' : 'active', default => $values['status']
                    }, 'cancelled_at' => $values['status'] === 'cancelled' ? now() : null, 'version' => $subscription->version + 1]);
                    break;
            }
            $tenant->forceFill(['platform_version' => $tenant->platform_version + 1])->save();
            app(AuditLogger::class)->record('platform.'.$data['action'].'.changed', $request, Tenant::class, $tenant->id, ['reason' => $data['reason'], 'before' => $before, 'values' => $values, 'after' => app(TenantAccess::class)->publicState($tenant)]);
        }, 3);

        return $this->details($tenant->fresh());
    }
}
