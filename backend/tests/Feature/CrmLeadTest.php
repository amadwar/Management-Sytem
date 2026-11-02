<?php

use App\Models\CrmLead;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Str;

it('creates a crm lead', function () {
    $tenant = Tenant::factory()->create();
    $user = crmUser($tenant);
    $token = $user->createToken('test')->plainTextToken;

    $this->withToken($token)
        ->postJson('/api/v1/crm/leads', [
            'name' => 'Max Mustermann',
            'company_name' => 'Mustermann GmbH',
            'email' => 'max@example.test',
            'phone' => '+49123456789',
            'stage' => 'new',
            'source' => 'website',
            'estimated_value' => 15000,
            'currency_code' => 'EUR',
            'notes' => 'Interested in SaaS platform.',
        ])
        ->assertSuccessful()
        ->assertJsonPath('data.name', 'Max Mustermann')
        ->assertJsonPath('data.stage', 'new');

    $this->assertDatabaseHas('crm_leads', [
        'tenant_id' => $tenant->id,
        'name' => 'Max Mustermann',
        'company_name' => 'Mustermann GmbH',
        'stage' => 'new',
    ]);
});

it('lists only leads of the authenticated tenant', function () {
    $a = Tenant::factory()->create();
    $b = Tenant::factory()->create();

    $user = crmUser($a);
    $token = $user->createToken('test')->plainTextToken;

    CrmLead::withoutGlobalScopes()->create([
        'tenant_id' => $a->id,
        'public_id' => (string) Str::uuid(),
        'name' => 'Own Lead',
        'stage' => 'new',
    ]);

    CrmLead::withoutGlobalScopes()->create([
        'tenant_id' => $b->id,
        'public_id' => (string) Str::uuid(),
        'name' => 'Foreign Lead',
        'stage' => 'new',
    ]);

    $this->withToken($token)
        ->getJson('/api/v1/crm/leads')
        ->assertOk()
        ->assertJsonFragment([
            'name' => 'Own Lead',
        ])
        ->assertJsonMissing([
            'name' => 'Foreign Lead',
        ]);
});

it('updates a crm lead', function () {
    $tenant = Tenant::factory()->create();
    $user = crmUser($tenant);
    $token = $user->createToken('test')->plainTextToken;

    $lead = CrmLead::withoutGlobalScopes()->create([
        'tenant_id' => $tenant->id,
        'public_id' => (string) Str::uuid(),
        'name' => 'Lead',
        'stage' => 'new',
    ]);

    $this->withToken($token)
        ->putJson('/api/v1/crm/leads/'.$lead->public_id, [
            'name' => 'Lead',
            'stage' => 'qualified',
            'estimated_value' => 25000,
            'currency_code' => 'EUR',
        ])
        ->assertOk()
        ->assertJsonPath('data.stage', 'qualified');

    $this->assertDatabaseHas('crm_leads', [
        'id' => $lead->id,
        'stage' => 'qualified',
    ]);
});

it('filters leads by stage', function () {
    $tenant = Tenant::factory()->create();
    $user = crmUser($tenant);
    $token = $user->createToken('test')->plainTextToken;

    CrmLead::withoutGlobalScopes()->create([
        'tenant_id' => $tenant->id,
        'public_id' => (string) Str::uuid(),
        'name' => 'Qualified Lead',
        'stage' => 'qualified',
    ]);

    CrmLead::withoutGlobalScopes()->create([
        'tenant_id' => $tenant->id,
        'public_id' => (string) Str::uuid(),
        'name' => 'New Lead',
        'stage' => 'new',
    ]);

    $this->withToken($token)
        ->getJson('/api/v1/crm/leads?stage=qualified')
        ->assertOk()
        ->assertJsonFragment([
            'name' => 'Qualified Lead',
        ])
        ->assertJsonMissing([
            'name' => 'New Lead',
        ]);
});

it('searches crm leads', function () {
    $tenant = Tenant::factory()->create();
    $user = crmUser($tenant);
    $token = $user->createToken('test')->plainTextToken;

    CrmLead::withoutGlobalScopes()->create([
        'tenant_id' => $tenant->id,
        'public_id' => (string) Str::uuid(),
        'name' => 'John Example',
        'company_name' => 'Alpha GmbH',
        'email' => 'john@alpha.test',
        'stage' => 'new',
    ]);

    CrmLead::withoutGlobalScopes()->create([
        'tenant_id' => $tenant->id,
        'public_id' => (string) Str::uuid(),
        'name' => 'Other Lead',
        'company_name' => 'Beta GmbH',
        'stage' => 'new',
    ]);

    $this->withToken($token)
        ->getJson('/api/v1/crm/leads?search=Alpha')
        ->assertOk()
        ->assertJsonFragment([
            'company_name' => 'Alpha GmbH',
        ])
        ->assertJsonMissing([
            'company_name' => 'Beta GmbH',
        ]);
});

it('validates crm lead fields', function () {
    $tenant = Tenant::factory()->create();
    $user = crmUser($tenant);
    $token = $user->createToken('test')->plainTextToken;

    $this->withToken($token)
        ->postJson('/api/v1/crm/leads', [
            'email' => 'invalid',
            'stage' => 'invalid-stage',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors([
            'name',
            'email',
            'stage',
        ]);
});

it('does not allow assigning a lead to a user of another tenant', function () {
    $a = Tenant::factory()->create();
    $b = Tenant::factory()->create();

    $user = crmUser($a);
    $token = $user->createToken('test')->plainTextToken;

    $foreignUser = User::factory()->create([
        'tenant_id' => $b->id,
    ]);

    $this->withToken($token)
        ->postJson('/api/v1/crm/leads', [
            'name' => 'Lead',
            'stage' => 'new',
            'assigned_to' => $foreignUser->id,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors([
            'assigned_to',
        ]);
});
