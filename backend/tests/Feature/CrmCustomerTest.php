<?php

use App\Models\CrmCustomer;
use App\Models\Tenant;
use App\Models\TenantModule;
use Illuminate\Support\Str;

it('creates and lists a tenant customer', function () {
    $tenant = Tenant::factory()->create();
    $user = crmUser($tenant);
    $token = $user->createToken('test')->plainTextToken;

    $this->withToken($token)
        ->postJson('/api/v1/crm/customers', [
            'type' => 'company',
            'status' => 'active',
            'name' => 'Acme GmbH',
            'email' => 'hello@acme.test',
        ])
        ->assertSuccessful()
        ->assertJsonPath('data.name', 'Acme GmbH');

    $this->withToken($token)
        ->getJson('/api/v1/crm/customers')
        ->assertOk()
        ->assertJsonFragment([
            'name' => 'Acme GmbH',
        ]);
});

it('does not expose another tenant crm customer', function () {
    $a = Tenant::factory()->create();
    $b = Tenant::factory()->create();

    $user = crmUser($a);
    $token = $user->createToken('test')->plainTextToken;

    $foreign = CrmCustomer::withoutGlobalScopes()->create([
        'tenant_id' => $b->id,
        'public_id' => (string) Str::uuid(),
        'type' => 'company',
        'status' => 'active',
        'name' => 'Foreign',
    ]);

    $this->withToken($token)
        ->getJson('/api/v1/crm/customers/'.$foreign->public_id)
        ->assertNotFound();

    $this->withToken($token)
        ->getJson('/api/v1/crm/customers')
        ->assertOk()
        ->assertJsonMissing([
            'name' => 'Foreign',
        ]);
});

it('requires crm module activation', function () {
    $tenant = Tenant::factory()->create();
    $user = crmUser($tenant);
    $token = $user->createToken('test')->plainTextToken;

    TenantModule::withoutGlobalScopes()
        ->where('tenant_id', $tenant->id)
        ->update([
            'enabled' => false,
        ]);

    $this->withToken($token)
        ->getJson('/api/v1/crm/customers')
        ->assertForbidden();
});
