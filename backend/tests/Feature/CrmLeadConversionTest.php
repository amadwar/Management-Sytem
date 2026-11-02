<?php

use App\Models\CrmCustomer;
use App\Models\CrmLead;
use App\Models\Tenant;
use Illuminate\Support\Str;

it('converts a lead into a customer', function () {
    $tenant = Tenant::factory()->create();
    $user = crmUser($tenant);
    $token = $user->createToken('test')->plainTextToken;

    $lead = CrmLead::withoutGlobalScopes()->create([
        'tenant_id' => $tenant->id,
        'public_id' => (string) Str::uuid(),
        'name' => 'Max Mustermann',
        'company_name' => 'Mustermann GmbH',
        'email' => 'max@example.test',
        'phone' => '+49123456789',
        'stage' => 'qualified',
        'source' => 'website',
        'estimated_value' => 10000,
        'currency_code' => 'EUR',
    ]);

    $response = $this->withToken($token)
        ->postJson('/api/v1/crm/leads/'.$lead->public_id.'/convert')
        ->assertOk()
        ->assertJsonStructure([
            'data' => [
                'customer_id',
            ],
        ]);

    $lead->refresh();

    expect($lead->stage->value)->toBe('won');
    expect($lead->converted_at)->not->toBeNull();
    expect($lead->converted_customer_id)->not->toBeNull();

    $customer = CrmCustomer::query()
        ->where('id', $lead->converted_customer_id)
        ->firstOrFail();

    expect($customer->tenant_id)->toBe($tenant->id);
    expect($customer->name)->toBe('Max Mustermann');
    expect($customer->company_name)->toBe('Mustermann GmbH');
    expect($customer->email)->toBe('max@example.test');

    expect($response->json('data.customer_id'))
        ->toBe($customer->public_id);
});

it('does not allow converting the same lead twice', function () {
    $tenant = Tenant::factory()->create();
    $user = crmUser($tenant);
    $token = $user->createToken('test')->plainTextToken;

    $lead = CrmLead::withoutGlobalScopes()->create([
        'tenant_id' => $tenant->id,
        'public_id' => (string) Str::uuid(),
        'name' => 'Duplicate Conversion Lead',
        'stage' => 'qualified',
    ]);

    $this->withToken($token)
        ->postJson('/api/v1/crm/leads/'.$lead->public_id.'/convert')
        ->assertOk();

    $this->withToken($token)
        ->postJson('/api/v1/crm/leads/'.$lead->public_id.'/convert')
        ->assertUnprocessable();

    $this->assertDatabaseCount(
        'crm_customers',
        1
    );
});

it('does not convert a lead from another tenant', function () {
    $a = Tenant::factory()->create();
    $b = Tenant::factory()->create();

    $user = crmUser($a);
    $token = $user->createToken('test')->plainTextToken;

    $foreignLead = CrmLead::withoutGlobalScopes()->create([
        'tenant_id' => $b->id,
        'public_id' => (string) Str::uuid(),
        'name' => 'Foreign Lead',
        'stage' => 'qualified',
    ]);

    $this->withToken($token)
        ->postJson(
            '/api/v1/crm/leads/'.$foreignLead->public_id.'/convert'
        )
        ->assertNotFound();

    $foreignLead->refresh();

    expect($foreignLead->converted_at)->toBeNull();
    expect($foreignLead->converted_customer_id)->toBeNull();

    $this->assertDatabaseMissing('crm_customers', [
        'tenant_id' => $a->id,
        'name' => 'Foreign Lead',
    ]);
});

it('creates the converted customer inside the same tenant', function () {
    $tenant = Tenant::factory()->create();
    $user = crmUser($tenant);
    $token = $user->createToken('test')->plainTextToken;

    $lead = CrmLead::withoutGlobalScopes()->create([
        'tenant_id' => $tenant->id,
        'public_id' => (string) Str::uuid(),
        'name' => 'Tenant Conversion Lead',
        'stage' => 'proposal',
    ]);

    $this->withToken($token)
        ->postJson('/api/v1/crm/leads/'.$lead->public_id.'/convert')
        ->assertOk();

    $lead->refresh();

    $customer = CrmCustomer::withoutGlobalScopes()
        ->findOrFail($lead->converted_customer_id);

    expect($customer->tenant_id)
        ->toBe($tenant->id);
});
