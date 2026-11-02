<?php

declare(strict_types=1);

use App\Application\Platform\TenantAccess;
use App\Domain\Identity\Enums\UserStatus;
use App\Http\Controllers\Api\V1\AuditController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BranchController;
use App\Http\Controllers\Api\V1\CatalogItemController;
use App\Http\Controllers\Api\V1\Crm\ActivityController as CrmActivityController;
use App\Http\Controllers\Api\V1\Crm\ContactController as CrmContactController;
use App\Http\Controllers\Api\V1\Crm\CustomerController as CrmCustomerController;
use App\Http\Controllers\Api\V1\Crm\LeadController as CrmLeadController;
use App\Http\Controllers\Api\V1\Crm\NoteController as CrmNoteController;
use App\Http\Controllers\Api\V1\Crm\TagController as CrmTagController;
use App\Http\Controllers\Api\V1\Crm\WorkspaceController;
use App\Http\Controllers\Api\V1\FinanceController;
use App\Http\Controllers\Api\V1\InventoryController;
use App\Http\Controllers\Api\V1\ModuleController;
use App\Http\Controllers\Api\V1\OnboardingController;
use App\Http\Controllers\Api\V1\OrganizationController;
use App\Http\Controllers\Api\V1\PermissionController;
use App\Http\Controllers\Api\V1\Platform\AccessController;
use App\Http\Controllers\Api\V1\Platform\PlanController as PlatformPlanController;
use App\Http\Controllers\Api\V1\Platform\TenantController as PlatformTenantController;
use App\Http\Controllers\Api\V1\PlatformAuthController;
use App\Http\Controllers\Api\V1\ReferenceDataController;
use App\Http\Controllers\Api\V1\RoleController;
use App\Http\Controllers\Api\V1\SalesDocumentController;
use App\Http\Controllers\Api\V1\SettingsController;
use App\Http\Controllers\Api\V1\UserController;
use App\Models\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('health', fn () => [
        'data' => [
            'status' => 'ok',
        ],
    ]);

    Route::prefix('auth')->group(function (): void {
        Route::post('login', [AuthController::class, 'login'])
            ->middleware('throttle:10,1');

        Route::middleware('auth:sanctum')->group(function (): void {
            Route::get('access', function (Request $request) {
                abort_unless($request->user()->tenant_id && $request->user()->status === UserStatus::Active, 403);

                return ['data' => app(TenantAccess::class)->capabilities(Tenant::query()->findOrFail($request->user()->tenant_id))];
            });
            Route::get('me', [AuthController::class, 'me']);
            Route::post('logout', [AuthController::class, 'logout']);
        });
    });

    Route::prefix('platform')->group(function (): void {
        Route::post('auth/login', [PlatformAuthController::class, 'login'])
            ->middleware('throttle:10,1');

        Route::middleware([
            'auth:sanctum',
            'platform.admin',
        ])->group(function (): void {
            Route::get('overview', [AccessController::class, 'overview']);
            Route::get('catalog', [AccessController::class, 'catalog']);
            Route::get('activity', [AccessController::class, 'activity']);
            Route::get('tenants/{tenant}/access', [AccessController::class, 'details']);
            Route::post('tenants/{tenant}/access', [AccessController::class, 'change']);
            Route::get('auth/me', [PlatformAuthController::class, 'me']);
            Route::post('auth/logout', [PlatformAuthController::class, 'logout']);

            Route::apiResource('tenants', PlatformTenantController::class)
                ->only([
                    'index',
                    'store',
                    'show',
                    'update',
                ]);

            Route::apiResource('plans', PlatformPlanController::class)
                ->only([
                    'index',
                    'store',
                    'update',
                ]);
        });
    });

    Route::middleware([
        'auth:sanctum',
        'tenant.user',
        'tenant.resolve',
    ])->group(function (): void {
        Route::get('onboarding', [OnboardingController::class, 'show']);
        Route::put('onboarding', [OnboardingController::class, 'save'])->middleware(['permission:organization.update', 'permission:modules.manage', 'permission:finance.manage']);
        Route::prefix('finance')->middleware(['module:finance', 'permission:finance.view'])->group(function (): void {
            $controller = FinanceController::class;
            Route::get('accounts', [$controller, 'accounts']);
            Route::post('setup', [$controller, 'setup'])->middleware('permission:finance.manage');
            Route::post('accounts', [$controller, 'saveAccount'])->middleware('permission:finance.manage');
            Route::put('accounts/{account}', [$controller, 'saveAccount'])->middleware('permission:finance.manage');
            Route::get('entries', [$controller, 'entries']);
            Route::get('entries/{entry}', [$controller, 'show']);
            Route::post('entries', [$controller, 'store'])->middleware('permission:finance.manage');
            Route::post('entries/{entry}/status', [$controller, 'transition'])->middleware('permission:finance.post');
            Route::post('entries/{entry}/reverse', [$controller, 'reverse'])->middleware('permission:finance.post');
            Route::get('sources', [$controller, 'sources']);
            Route::post('sources/{kind}/{source}', [$controller, 'book'])->whereIn('kind', ['invoice', 'payment'])->middleware('permission:finance.post');
            Route::get('report', [$controller, 'report']);
            Route::get('accounts/{account}/ledger', [$controller, 'ledger']);
            Route::put('lines/{line}/reconciliation', [$controller, 'reconcile'])->middleware('permission:finance.reconcile');
            Route::post('period/close', [$controller, 'close'])->middleware('permission:finance.close');
        });
        Route::prefix('inventory')->middleware(['module:inventory', 'permission:inventory.view'])->group(function (): void {
            $controller = InventoryController::class;
            Route::get('products', [$controller, 'products']);
            Route::put('products/{product}', [$controller, 'saveProduct'])->middleware('permission:inventory.manage');
            Route::get('balances', [$controller, 'balances']);
            Route::get('movements', [$controller, 'movements']);
            Route::get('documents', [$controller, 'documents']);
            Route::post('documents', [$controller, 'store']);
            Route::get('documents/{document}', [$controller, 'show']);
            Route::post('documents/{document}/status', [$controller, 'transition']);
            Route::post('documents/{document}/convert', [$controller, 'convert']);
            Route::get('{resource}', [$controller, 'masters'])->whereIn('resource', ['warehouses', 'suppliers', 'categories', 'units']);
            Route::post('{resource}', [$controller, 'saveMaster'])->whereIn('resource', ['warehouses', 'suppliers', 'categories', 'units'])->middleware('permission:inventory.manage');
            Route::put('{resource}/{record}', [$controller, 'saveMaster'])->whereIn('resource', ['warehouses', 'suppliers', 'categories', 'units'])->middleware('permission:inventory.manage');
        });
        Route::prefix('sales')->middleware(['module:sales', 'permission:sales.view'])->group(function (): void {
            $controller = SalesDocumentController::class;
            Route::get('documents', [$controller, 'index']);
            Route::get('documents/{document}', [$controller, 'show']);
            Route::post('documents', [$controller, 'store'])->middleware('permission:sales.create');
            Route::put('documents/{document}', [$controller, 'update'])->middleware('permission:sales.update');
            Route::post('documents/{document}/status', [$controller, 'transition'])->middleware('permission:sales.update');
            Route::post('documents/{document}/convert', [$controller, 'convert'])->middleware('permission:sales.create');
            Route::post('documents/{document}/payments', [$controller, 'pay'])->middleware('permission:sales.payments.create');
            Route::post('documents/{document}/payments/{payment}/void', [$controller, 'voidPayment'])->middleware('permission:sales.payments.void');
            Route::get('documents/{document}/pdf', [$controller, 'pdf']);
        });

        Route::prefix('crm')->middleware('module:crm')->group(function (): void {
            $controller = WorkspaceController::class;
            Route::get('reports', [$controller, 'report'])->middleware('permission:crm.reports.view');
            Route::get('customers-export', [$controller, 'export'])->middleware('permission:crm.customers.export');
            Route::post('customers-import', [$controller, 'import'])->middleware('permission:crm.customers.import');
            foreach (['opportunities', 'tickets'] as $resource) {
                Route::get($resource, [$controller, 'index'])->defaults('resource', $resource)->middleware('permission:crm.'.$resource.'.view');
                Route::post($resource, [$controller, 'save'])->defaults('resource', $resource)->middleware('permission:crm.'.$resource.'.manage');
                Route::put($resource.'/{record}', [$controller, 'save'])->defaults('resource', $resource)->middleware('permission:crm.'.$resource.'.manage');
            }
        });

        /*
        |--------------------------------------------------------------------------
        | Reference Data
        |--------------------------------------------------------------------------
        */

        Route::get(
            'reference-data',
            [ReferenceDataController::class, 'index']
        );

        Route::get(
            'reference-data/cities',
            [ReferenceDataController::class, 'cities']
        );

        /*
        |--------------------------------------------------------------------------
        | Organization
        |--------------------------------------------------------------------------
        */

        Route::get(
            'organization',
            [OrganizationController::class, 'show']
        )->middleware('permission:organization.view');

        Route::put(
            'organization',
            [OrganizationController::class, 'update']
        )->middleware('permission:organization.update');

        /*
        |--------------------------------------------------------------------------
        | Branches
        |--------------------------------------------------------------------------
        */

        Route::apiResource(
            'branches',
            BranchController::class
        )->middleware('permission:branches.view');

        /*
        |--------------------------------------------------------------------------
        | Users
        |--------------------------------------------------------------------------
        */

        Route::apiResource(
            'users',
            UserController::class
        )->middleware('permission:users.view');

        /*
        |--------------------------------------------------------------------------
        | Roles & Permissions
        |--------------------------------------------------------------------------
        */

        Route::apiResource(
            'roles',
            RoleController::class
        )->middleware('permission:roles.view');

        Route::get(
            'permissions',
            [PermissionController::class, 'index']
        )->middleware('permission:roles.view');

        /*
        |--------------------------------------------------------------------------
        | Audit Logs
        |--------------------------------------------------------------------------
        */

        Route::get(
            'audit-logs',
            [AuditController::class, 'index']
        )->middleware('permission:audit.view');

        /*
        |--------------------------------------------------------------------------
        | Settings
        |--------------------------------------------------------------------------
        */

        Route::get(
            'settings',
            [SettingsController::class, 'index']
        );

        Route::put(
            'settings',
            [SettingsController::class, 'update']
        )->middleware('permission:organization.update');

        /*
        |--------------------------------------------------------------------------
        | Modules
        |--------------------------------------------------------------------------
        */

        Route::get(
            'modules',
            [ModuleController::class, 'index']
        )->middleware('permission:modules.view');

        Route::put(
            'modules/{module}/activation',
            [ModuleController::class, 'updateActivation']
        )->middleware('permission:modules.manage');

        /*
|--------------------------------------------------------------------------
| Products & Services Catalog
|--------------------------------------------------------------------------
*/

        Route::apiResource(
            'catalog-items',
            CatalogItemController::class
        )->middleware('permission:catalog.view');

        /*
        |--------------------------------------------------------------------------
        | CRM
        |--------------------------------------------------------------------------
        */

        Route::prefix('crm')
            ->middleware('module:crm')
            ->group(function (): void {
                Route::apiResource(
                    'customers',
                    CrmCustomerController::class
                )->middleware('permission:crm.customers.view');

                Route::get(
                    'tags',
                    [CrmTagController::class, 'index']
                )->middleware('permission:crm.customers.view');

                Route::post(
                    'tags',
                    [CrmTagController::class, 'store']
                )->middleware('permission:crm.tags.manage');

                Route::post(
                    'customers/{customer}/contacts',
                    [CrmContactController::class, 'store']
                )->middleware('permission:crm.customers.update');

                Route::delete(
                    'customers/{customer}/contacts/{contact}',
                    [CrmContactController::class, 'destroy']
                )->middleware('permission:crm.customers.update');

                Route::get(
                    'customers/{customer}/notes',
                    [CrmNoteController::class, 'index']
                )->middleware('permission:crm.customers.view');

                Route::post(
                    'customers/{customer}/notes',
                    [CrmNoteController::class, 'store']
                )->middleware('permission:crm.notes.create');

                Route::get(
                    'customers/{customer}/activities',
                    [CrmActivityController::class, 'index']
                )->middleware('permission:crm.customers.view');

                Route::post(
                    'customers/{customer}/activities',
                    [CrmActivityController::class, 'store']
                )->middleware('permission:crm.activities.create');

                Route::apiResource(
                    'leads',
                    CrmLeadController::class
                )->only([
                    'index',
                    'store',
                    'update',
                ])->middleware('permission:crm.leads.view');

                Route::post(
                    'leads/{lead}/convert',
                    [CrmLeadController::class, 'convert']
                )->middleware('permission:crm.leads.convert');
            });
    });
});
