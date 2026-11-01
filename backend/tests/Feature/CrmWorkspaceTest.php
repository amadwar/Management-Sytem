<?php

use App\Models\CrmOpportunity;
use App\Models\CrmTicket;
use App\Models\Permission;
use App\Models\Tenant;
use Illuminate\Support\Str;

it('creates and updates opportunities and resolves complaints with required resolution', function () {
    $tenant = Tenant::factory()->create();
    $user = salesUser($tenant);
    $customer = salesCustomer($tenant);
    $this->withToken($user->createToken('test')->plainTextToken);
    $payload = ['customer_id' => $customer->public_id, 'title' => 'Annual contract', 'stage' => 'proposal', 'value' => '12500', 'currency_code' => 'EUR', 'probability' => 50];
    $opportunity = $this->postJson('/api/v1/crm/opportunities', $payload)->assertCreated()->assertJsonPath('data.customer_name', $customer->name)->json('data');
    $this->putJson('/api/v1/crm/opportunities/'.$opportunity['id'], [...$payload, 'stage' => 'won', 'probability' => 100])->assertOk()->assertJsonPath('data.stage', 'won');
    $ticket = ['customer_id' => $customer->public_id, 'title' => 'Delayed service', 'description' => 'Please investigate', 'type' => 'complaint', 'priority' => 'high', 'status' => 'open'];
    $record = $this->postJson('/api/v1/crm/tickets', $ticket)->assertCreated()->json('data');
    $this->putJson('/api/v1/crm/tickets/'.$record['id'], [...$ticket, 'status' => 'resolved'])->assertUnprocessable()->assertJsonValidationErrors('resolution');
    $this->putJson('/api/v1/crm/tickets/'.$record['id'], [...$ticket, 'status' => 'resolved', 'resolution' => 'Service delivered'])->assertOk()->assertJsonPath('data.status', 'resolved');
    $this->getJson('/api/v1/crm/reports')->assertOk()->assertJsonPath('data.customers', 1)->assertJsonPath('data.opportunities.0.value', '12500.00');
});

it('keeps opportunity ticket reports and customer exports tenant scoped', function () {
    $a = Tenant::factory()->create();
    $b = Tenant::factory()->create();
    $user = salesUser($a);
    $own = salesCustomer($a, 'Own customer');
    $foreign = salesCustomer($b, 'Foreign customer');
    $opportunity = CrmOpportunity::withoutGlobalScopes()->create(['tenant_id' => $b->id, 'public_id' => (string) Str::uuid(), 'customer_id' => $foreign->id, 'title' => 'Secret', 'stage' => 'new', 'value' => 100, 'currency_code' => 'EUR', 'probability' => 10]);
    $ticket = CrmTicket::withoutGlobalScopes()->create(['tenant_id' => $b->id, 'public_id' => (string) Str::uuid(), 'customer_id' => $foreign->id, 'title' => 'Secret complaint', 'description' => 'Secret', 'type' => 'complaint', 'status' => 'open', 'priority' => 'urgent']);
    $this->withToken($user->createToken('test')->plainTextToken);
    $this->getJson('/api/v1/crm/opportunities')->assertOk()->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/crm/tickets')->assertOk()->assertJsonCount(0, 'data');
    $payload = ['customer_id' => $own->public_id, 'title' => 'Test', 'stage' => 'new', 'value' => 1, 'currency_code' => 'EUR', 'probability' => 10];
    $this->putJson('/api/v1/crm/opportunities/'.$opportunity->public_id, $payload)->assertNotFound();
    $this->postJson('/api/v1/crm/opportunities', [...$payload, 'customer_id' => $foreign->public_id])->assertUnprocessable();
    $this->putJson('/api/v1/crm/tickets/'.$ticket->public_id, ['customer_id' => $own->public_id, 'title' => 'Test', 'description' => 'x', 'type' => 'ticket', 'status' => 'open', 'priority' => 'low'])->assertNotFound();
    $this->getJson('/api/v1/crm/reports')->assertOk()->assertJsonPath('data.customers', 1)->assertJsonCount(0, 'data.opportunities');
    $export = $this->get('/api/v1/crm/customers-export')->assertOk()->getContent();
    expect($export)->toContain('Own customer')->not->toContain('Foreign customer');
});

it('imports CSV atomically and exports formula-safe cells', function () {
    $tenant = Tenant::factory()->create();
    $user = salesUser($tenant);
    $this->withToken($user->createToken('test')->plainTextToken);
    $header = "type,status,name,company_name,email,phone,address,source\n";
    $this->postJson('/api/v1/crm/customers-import', ['csv' => $header."company,active,Valid,Company,a@example.test,,,website\nperson,active,Bad,,not-an-email,,,\n"])->assertUnprocessable();
    $this->assertDatabaseCount('crm_customers', 0);
    $this->postJson('/api/v1/crm/customers-import', ['csv' => $header."person,active,عميل جديد,,a@example.test,+491234,,website\n"])->assertCreated()->assertJsonPath('data.imported', 1);
    salesCustomer($tenant, '=HYPERLINK("bad")');
    $export = $this->get('/api/v1/crm/customers-export')->assertOk()->getContent();
    expect($export)->toContain("'=HYPERLINK")->toContain("'+491234")->toContain('عميل جديد');
    $user->roles()->first()->permissions()->detach(Permission::query()->whereIn('code', ['crm.customers.import', 'crm.customers.export'])->pluck('id'));
    app('auth')->forgetGuards();
    $this->getJson('/api/v1/crm/customers-export')->assertForbidden();
    $this->postJson('/api/v1/crm/customers-import', ['csv' => $header])->assertForbidden();
});
