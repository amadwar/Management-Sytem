<?php

use App\Domain\Identity\Enums\UserStatus;
use App\Models\Module;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\TenantModule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

pest()
    ->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

function crmUser(Tenant $tenant): User
{
    $codes = [
        'crm.customers.view',
        'crm.customers.create',
        'crm.customers.update',
        'crm.customers.delete',

        'crm.notes.create',
        'crm.activities.create',

        'crm.tags.manage',

        'crm.leads.view',
        'crm.leads.create',
        'crm.leads.update',
        'crm.leads.convert',
    ];

    foreach ($codes as $code) {
        Permission::query()->firstOrCreate(
            ['code' => $code],
            [
                'name' => $code,
                'module_code' => 'crm',
            ]
        );
    }

    $role = Role::withoutGlobalScopes()->create([
        'tenant_id' => $tenant->id,
        'public_id' => (string) Str::uuid(),
        'name' => 'CRM Manager',
        'code' => 'crm_manager',
        'is_system' => false,
    ]);

    $role->permissions()->sync(
        Permission::query()
            ->whereIn('code', $codes)
            ->pluck('id')
    );

    $user = User::factory()->create([
        'tenant_id' => $tenant->id,
        'status' => UserStatus::Active,
    ]);

    $user->roles()->attach($role->id);

    $module = Module::query()->firstOrCreate(
        ['code' => 'crm'],
        [
            'name' => 'CRM',
            'description' => 'CRM',
            'is_core' => false,
            'is_active' => true,
        ]
    );

    TenantModule::withoutGlobalScopes()->updateOrCreate(
        [
            'tenant_id' => $tenant->id,
            'module_id' => $module->id,
        ],
        [
            'enabled' => true,
            'configuration' => [],
        ]
    );

    return $user;
}
