<?php

namespace App\Http\Controllers\Api\V1;

use App\Application\Audit\AuditLogger;
use App\Application\Finance\FinanceService;
use App\Application\Platform\TenantAccess;
use App\Domain\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Models\CatalogItem;
use App\Models\CrmCustomer;
use App\Models\Currency;
use App\Models\Module;
use App\Models\Organization;
use App\Models\SalesDocument;
use App\Models\Tenant;
use App\Models\TenantModule;
use App\Models\Warehouse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class OnboardingController extends Controller
{
    public function show(Request $request, TenantContext $context)
    {
        $organization = Organization::query()->firstOrFail();
        $modules = Module::query()->whereIn('code', ['crm', 'sales', 'inventory', 'finance'])->where('is_active', true)->get();

        return response()->json(['data' => [
            'workspace' => $context->tenant()->slug,
            'profile' => [...$organization->only(['legal_name', 'display_name', 'email', 'phone', 'address', 'tax_number', 'country_id', 'currency_id']),
                'locale' => $context->tenant()->default_locale, 'timezone' => $context->tenant()->timezone],
            'modules' => $modules->map(fn ($m) => ['code' => $m->code, 'allowed' => app(TenantAccess::class)->moduleAllowed($context->tenant(), $m->code), 'enabled' => app(TenantAccess::class)->moduleAllowed($context->tenant(), $m->code) && TenantModule::query()->where('module_id', $m->id)->where('enabled', true)->exists()]),
            'can_configure' => collect(['organization.update', 'modules.manage', 'finance.manage'])->every(fn ($p) => $request->user()->hasPermission($p)),
            'checklist' => [
                'company' => filled($organization->address) && filled($organization->phone) && $organization->country_id && $organization->currency_id,
                'catalog' => CatalogItem::query()->exists(), 'warehouse' => Warehouse::query()->where('status', 'active')->exists(),
                'customer' => CrmCustomer::query()->exists(), 'sale' => SalesDocument::query()->exists(),
            ],
        ]]);
    }

    public function save(Request $request, TenantContext $context, FinanceService $finance, AuditLogger $audit)
    {
        $data = $request->validate([
            'legal_name' => ['required', 'string', 'max:255'], 'display_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'], 'phone' => ['required', 'string', 'max:50'],
            'address' => ['required', 'string', 'max:1000'], 'tax_number' => ['nullable', 'string', 'max:100'],
            'country_id' => ['required', 'integer', Rule::exists('countries', 'id')->where('is_active', true)],
            'currency_id' => ['required', 'integer', Rule::exists('currencies', 'id')->where('is_active', true)],
            'locale' => ['required', Rule::in(['ar', 'en', 'de'])], 'timezone' => ['required', 'timezone'],
            'modules' => ['present', 'array', 'max:4'], 'modules.*' => ['string', 'distinct', Rule::in(['crm', 'sales', 'inventory', 'finance'])],
        ]);
        DB::transaction(function () use ($data, $request, $context, $finance, $audit): void {
            Tenant::query()->whereKey($context->id())->lockForUpdate()->firstOrFail();
            $currency = Currency::query()->findOrFail($data['currency_id']);
            abort_unless($currency->decimal_places <= 4, 422, 'Unsupported currency precision.');
            $modules = Module::query()->whereIn('code', $data['modules'])->where('is_active', true)->get();
            abort_unless($modules->count() === count($data['modules']), 422, 'Selected module is unavailable.');
            $organization = Organization::query()->firstOrFail();
            $organization->update(collect($data)->except(['locale', 'timezone', 'modules'])->all());
            $context->tenant()->update(['default_locale' => $data['locale'], 'timezone' => $data['timezone']]);
            foreach ($modules as $module) {
                abort_unless(app(TenantAccess::class)->moduleAllowed($context->tenant(), $module->code), 403, 'Dieses Modul wurde vom Betreiber gesperrt.');
                TenantModule::query()->updateOrCreate(['module_id' => $module->id], ['enabled' => true]);
            }
            if (in_array('finance', $data['modules'], true)) {
                $finance->setup($currency->code, $request);
            }
            $audit->record('onboarding.configured', $request, Organization::class, $organization->id, ['currency' => $currency->code, 'modules' => $data['modules']]);
        }, 3);

        return $this->show($request, $context);
    }
}
