<?php

use App\Models\CrmContact;
use App\Models\CrmCustomer;
use App\Models\Tenant;
use Illuminate\Support\Str;

it('creates a contact for a tenant crm customer', function () {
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
            '/api/v1/crm/customers/'.$customer->public_id.'/contacts',
            [
                'name' => 'Max Mustermann',
                'job_title' => 'CEO',
                'email' => 'max@acme.test',
                'phone' => '+49123456789',
                'is_primary' => true,
            ]
        )
        ->assertCreated()
        ->assertJsonPath('data.name', 'Max Mustermann')
        ->assertJsonPath('data.job_title', 'CEO')
        ->assertJsonPath('data.is_primary', true);

    $this->assertDatabaseHas('crm_contacts', [
        'tenant_id' => $tenant->id,
        'customer_id' => $customer->id,
        'name' => 'Max Mustermann',
        'email' => 'max@acme.test',
        'is_primary' => true,
    ]);
});

it('allows only one primary contact per customer', function () {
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

    CrmContact::query()->create([
        'tenant_id' => $tenant->id,
        'customer_id' => $customer->id,
        'public_id' => (string) Str::uuid(),
        'name' => 'Old Primary',
        'is_primary' => true,
    ]);

    $this->withToken($token)
        ->postJson(
            '/api/v1/crm/customers/'.$customer->public_id.'/contacts',
            [
                'name' => 'New Primary',
                'is_primary' => true,
            ]
        )
        ->assertCreated();

    expect(
        CrmContact::query()
            ->where('customer_id', $customer->id)
            ->where('name', 'Old Primary')
            ->value('is_primary')
    )->toBeFalse();

    expect(
        CrmContact::query()
            ->where('customer_id', $customer->id)
            ->where('name', 'New Primary')
            ->value('is_primary')
    )->toBeTrue();
});

it('does not create a contact for another tenant customer', function () {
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
            '/api/v1/crm/customers/'.$foreignCustomer->public_id.'/contacts',
            [
                'name' => 'Foreign Contact',
            ]
        )
        ->assertNotFound();

    $this->assertDatabaseMissing('crm_contacts', [
        'name' => 'Foreign Contact',
    ]);
});

it('validates required contact data', function () {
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
            '/api/v1/crm/customers/'.$customer->public_id.'/contacts',
            [
                'email' => 'invalid-email',
            ]
        )
        ->assertUnprocessable()
        ->assertJsonValidationErrors([
            'name',
            'email',
        ]);
});

it('deletes a customer contact', function () {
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

    $contact = CrmContact::query()->create([
        'tenant_id' => $tenant->id,
        'customer_id' => $customer->id,
        'public_id' => (string) Str::uuid(),
        'name' => 'Delete Me',
        'is_primary' => false,
    ]);

    $this->withToken($token)
        ->deleteJson(
            '/api/v1/crm/customers/'
            .$customer->public_id
            .'/contacts/'
            .$contact->public_id
        )
        ->assertNoContent();

    $this->assertDatabaseMissing('crm_contacts', [
        'id' => $contact->id,
    ]);
});
