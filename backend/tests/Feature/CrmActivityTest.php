<?php

use App\Models\CrmActivity;
use App\Models\CrmCustomer;
use App\Models\Tenant;
use Illuminate\Support\Str;

it('creates an activity for a tenant crm customer', function () {
    $tenant = Tenant::factory()->create();
    $user = crmUser($tenant);
    $token = $user->createToken('test')->plainTextToken;

    $customer = CrmCustomer::withoutGlobalScopes()->create([
        'tenant_id' => $tenant->id,
        'public_id' => (string) Str::uuid(),
        'type' => 'company',
        'status' => 'active',
        'name' => 'Acme GmbH',
    ]);

    $this->withToken($token)
        ->postJson(
            '/api/v1/crm/customers/'.$customer->public_id.'/activities',
            [
                'type' => 'call',
                'subject' => 'Initial call',
                'description' => 'Discussed project requirements.',
                'occurred_at' => now()->toISOString(),
            ]
        )
        ->assertCreated()
        ->assertJsonStructure([
            'data' => ['id'],
        ]);

    $this->assertDatabaseHas('crm_activities', [
        'tenant_id' => $tenant->id,
        'customer_id' => $customer->id,
        'user_id' => $user->id,
        'type' => 'call',
        'subject' => 'Initial call',
    ]);
});

it('lists only activities belonging to the selected customer', function () {
    $tenant = Tenant::factory()->create();
    $user = crmUser($tenant);
    $token = $user->createToken('test')->plainTextToken;

    $customerA = CrmCustomer::withoutGlobalScopes()->create([
        'tenant_id' => $tenant->id,
        'public_id' => (string) Str::uuid(),
        'type' => 'company',
        'status' => 'active',
        'name' => 'Customer A',
    ]);

    $customerB = CrmCustomer::withoutGlobalScopes()->create([
        'tenant_id' => $tenant->id,
        'public_id' => (string) Str::uuid(),
        'type' => 'company',
        'status' => 'active',
        'name' => 'Customer B',
    ]);

    CrmActivity::query()->create([
        'tenant_id' => $tenant->id,
        'customer_id' => $customerA->id,
        'user_id' => $user->id,
        'public_id' => (string) Str::uuid(),
        'type' => 'meeting',
        'subject' => 'Visible Activity',
        'description' => null,
        'occurred_at' => now(),
    ]);

    CrmActivity::query()->create([
        'tenant_id' => $tenant->id,
        'customer_id' => $customerB->id,
        'user_id' => $user->id,
        'public_id' => (string) Str::uuid(),
        'type' => 'email',
        'subject' => 'Hidden Activity',
        'description' => null,
        'occurred_at' => now(),
    ]);

    $this->withToken($token)
        ->getJson(
            '/api/v1/crm/customers/'.$customerA->public_id.'/activities'
        )
        ->assertOk()
        ->assertJsonFragment([
            'subject' => 'Visible Activity',
        ])
        ->assertJsonMissing([
            'subject' => 'Hidden Activity',
        ]);
});

it('does not create an activity for another tenant customer', function () {
    $a = Tenant::factory()->create();
    $b = Tenant::factory()->create();

    $user = crmUser($a);
    $token = $user->createToken('test')->plainTextToken;

    $foreignCustomer = CrmCustomer::withoutGlobalScopes()->create([
        'tenant_id' => $b->id,
        'public_id' => (string) Str::uuid(),
        'type' => 'company',
        'status' => 'active',
        'name' => 'Foreign Customer',
    ]);

    $this->withToken($token)
        ->postJson(
            '/api/v1/crm/customers/'.$foreignCustomer->public_id.'/activities',
            [
                'type' => 'call',
                'subject' => 'Forbidden Activity',
                'occurred_at' => now()->toISOString(),
            ]
        )
        ->assertNotFound();

    $this->assertDatabaseMissing('crm_activities', [
        'subject' => 'Forbidden Activity',
    ]);
});

it('validates required activity fields', function () {
    $tenant = Tenant::factory()->create();
    $user = crmUser($tenant);
    $token = $user->createToken('test')->plainTextToken;

    $customer = CrmCustomer::withoutGlobalScopes()->create([
        'tenant_id' => $tenant->id,
        'public_id' => (string) Str::uuid(),
        'type' => 'company',
        'status' => 'active',
        'name' => 'Acme GmbH',
    ]);

    $this->withToken($token)
        ->postJson(
            '/api/v1/crm/customers/'.$customer->public_id.'/activities',
            []
        )
        ->assertUnprocessable()
        ->assertJsonValidationErrors([
            'type',
            'subject',
            'occurred_at',
        ]);
});

it('rejects an invalid activity type', function () {
    $tenant = Tenant::factory()->create();
    $user = crmUser($tenant);
    $token = $user->createToken('test')->plainTextToken;

    $customer = CrmCustomer::withoutGlobalScopes()->create([
        'tenant_id' => $tenant->id,
        'public_id' => (string) Str::uuid(),
        'type' => 'company',
        'status' => 'active',
        'name' => 'Acme GmbH',
    ]);

    $this->withToken($token)
        ->postJson(
            '/api/v1/crm/customers/'.$customer->public_id.'/activities',
            [
                'type' => 'whatsapp',
                'subject' => 'Invalid type',
                'occurred_at' => now()->toISOString(),
            ]
        )
        ->assertUnprocessable()
        ->assertJsonValidationErrors([
            'type',
        ]);
});
