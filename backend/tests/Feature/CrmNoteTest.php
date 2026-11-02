<?php

use App\Models\CrmCustomer;
use App\Models\CrmNote;
use App\Models\Tenant;
use Illuminate\Support\Str;

it('creates a note for a tenant crm customer', function () {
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
            '/api/v1/crm/customers/'.$customer->public_id.'/notes',
            [
                'body' => 'Customer requested a new quotation.',
            ]
        )
        ->assertCreated()
        ->assertJsonPath(
            'data.body',
            'Customer requested a new quotation.'
        );

    $this->assertDatabaseHas('crm_notes', [
        'tenant_id' => $tenant->id,
        'customer_id' => $customer->id,
        'user_id' => $user->id,
        'body' => 'Customer requested a new quotation.',
    ]);
});

it('lists only notes belonging to the customer', function () {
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

    CrmNote::query()->create([
        'tenant_id' => $tenant->id,
        'customer_id' => $customerA->id,
        'user_id' => $user->id,
        'public_id' => (string) Str::uuid(),
        'body' => 'Visible note',
    ]);

    CrmNote::query()->create([
        'tenant_id' => $tenant->id,
        'customer_id' => $customerB->id,
        'user_id' => $user->id,
        'public_id' => (string) Str::uuid(),
        'body' => 'Hidden note',
    ]);

    $this->withToken($token)
        ->getJson(
            '/api/v1/crm/customers/'.$customerA->public_id.'/notes'
        )
        ->assertOk()
        ->assertJsonFragment([
            'body' => 'Visible note',
        ])
        ->assertJsonMissing([
            'body' => 'Hidden note',
        ]);
});

it('does not create a note for another tenant customer', function () {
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
            '/api/v1/crm/customers/'.$foreignCustomer->public_id.'/notes',
            [
                'body' => 'Should not be created',
            ]
        )
        ->assertNotFound();

    $this->assertDatabaseMissing('crm_notes', [
        'body' => 'Should not be created',
    ]);
});

it('validates note body', function () {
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
            '/api/v1/crm/customers/'.$customer->public_id.'/notes',
            []
        )
        ->assertUnprocessable()
        ->assertJsonValidationErrors([
            'body',
        ]);
});
