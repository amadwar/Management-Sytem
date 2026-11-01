<?php

use App\Models\CrmCustomer;
use App\Models\Currency;
use App\Models\Module;
use App\Models\Permission;
use App\Models\Tenant;
use App\Models\TenantModule;
use Illuminate\Support\Str;

function salesUser(Tenant $tenant)
{
    $user = crmUser($tenant);
    $permissions = ['sales.view', 'sales.create', 'sales.update', 'sales.payments.create', 'crm.opportunities.view', 'crm.opportunities.manage', 'crm.tickets.view', 'crm.tickets.manage', 'crm.reports.view', 'crm.customers.import', 'crm.customers.export'];
    foreach ($permissions as $code) {
        $permission = Permission::query()->firstOrCreate(['code' => $code], ['name' => $code, 'module_code' => str_starts_with($code, 'sales') ? 'sales' : 'crm']);
        $user->roles()->first()->permissions()->syncWithoutDetaching([$permission->id]);
    }
    $module = Module::query()->firstOrCreate(['code' => 'sales'], ['name' => 'Sales', 'is_core' => false, 'is_active' => true]);
    TenantModule::withoutGlobalScopes()->create(['tenant_id' => $tenant->id, 'module_id' => $module->id, 'enabled' => true]);
    Currency::query()->firstOrCreate(['code' => 'EUR'], ['name' => 'Euro', 'symbol' => '€', 'decimal_places' => 2, 'is_active' => true]);

    return $user;
}

function salesCustomer(Tenant $tenant, string $name = 'عميل تجريبي'): CrmCustomer
{
    return CrmCustomer::withoutGlobalScopes()->create(['tenant_id' => $tenant->id, 'public_id' => (string) Str::uuid(), 'name' => $name, 'type' => 'company', 'status' => 'active']);
}

function salesPayload(CrmCustomer $customer, string $kind = 'quote'): array
{
    return ['kind' => $kind, 'customer_id' => $customer->public_id, 'currency_code' => 'EUR', 'issue_date' => now()->toDateString(),
        'lines' => [['description' => 'خدمة استشارية / Consulting', 'quantity' => '2', 'unit' => 'hour', 'unit_price' => '100.00', 'discount_percent' => '10', 'tax_percent' => '19']]];
}

it('completes quote order invoice and partial payment lifecycle with immutable issued documents', function () {
    $tenant = Tenant::factory()->create();
    $user = salesUser($tenant);
    $customer = salesCustomer($tenant);
    $this->withToken($user->createToken('test')->plainTextToken);
    $quote = $this->postJson('/api/v1/sales/documents', salesPayload($customer))->assertCreated()->assertJsonPath('data.total', '214.2000')->assertJsonPath('data.tax_total', '34.2000')->json('data');
    expect($quote['number'])->toBe('QUO-'.now()->year.'-000001');
    foreach (['sent', 'accepted'] as $status) {
        $quote = $this->postJson('/api/v1/sales/documents/'.$quote['id'].'/status', ['status' => $status, 'version' => $quote['version']])->assertOk()->json('data');
    }
    $order = $this->postJson('/api/v1/sales/documents/'.$quote['id'].'/convert')->assertSuccessful()->json('data');
    $this->postJson('/api/v1/sales/documents/'.$quote['id'].'/convert')->assertSuccessful()->assertJsonPath('data.id', $order['id']);
    $order = $this->postJson('/api/v1/sales/documents/'.$order['id'].'/status', ['status' => 'confirmed', 'version' => $order['version']])->assertOk()->json('data');
    $invoice = $this->postJson('/api/v1/sales/documents/'.$order['id'].'/convert')->assertSuccessful()->json('data');
    $invoice = $this->postJson('/api/v1/sales/documents/'.$invoice['id'].'/status', ['status' => 'issued', 'version' => $invoice['version']])->assertOk()->json('data');
    $this->putJson('/api/v1/sales/documents/'.$invoice['id'], [...salesPayload($customer, 'invoice'), 'version' => $invoice['version']])->assertUnprocessable();
    $payment = ['amount' => '100', 'paid_at' => now()->toDateString(), 'method' => 'bank_transfer', 'reference' => 'BANK-1', 'idempotency_key' => (string) Str::uuid()];
    $this->postJson('/api/v1/sales/documents/'.$invoice['id'].'/payments', $payment)->assertOk()->assertJsonPath('data.status', 'partially_paid')->assertJsonPath('data.balance', '114.2000');
    $this->postJson('/api/v1/sales/documents/'.$invoice['id'].'/payments', $payment)->assertOk()->assertJsonCount(1, 'data.payments');
    $this->postJson('/api/v1/sales/documents/'.$invoice['id'].'/payments', [...$payment, 'amount' => '200', 'idempotency_key' => (string) Str::uuid()])->assertUnprocessable();
    $this->postJson('/api/v1/sales/documents/'.$invoice['id'].'/payments', [...$payment, 'amount' => '114.20', 'idempotency_key' => (string) Str::uuid()])->assertOk()->assertJsonPath('data.status', 'paid')->assertJsonPath('data.balance', '0.0000');
    $this->assertDatabaseCount('sales_payments', 2);
    $customer->update(['name' => 'Changed customer']);
    $this->getJson('/api/v1/sales/documents/'.$invoice['id'])->assertOk()->assertJsonPath('data.customer.name', 'عميل تجريبي');
    $pdf = $this->get('/api/v1/sales/documents/'.$invoice['id'].'/pdf?locale=ar')->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect($pdf->getContent())->toStartWith('%PDF-');
    if (getenv('SALES_PDF_QA')) {
        file_put_contents(getenv('SALES_PDF_QA'), $pdf->getContent());
    }
});

it('isolates every sales operation and related customer from other tenants', function () {
    $a = Tenant::factory()->create();
    $b = Tenant::factory()->create();
    $ua = salesUser($a);
    $ub = salesUser($b);
    $ca = salesCustomer($a);
    $cb = salesCustomer($b, 'Foreign customer');
    $this->withToken($ub->createToken('b')->plainTextToken);
    $foreign = $this->postJson('/api/v1/sales/documents', salesPayload($cb))->assertCreated()->json('data');
    app('auth')->forgetGuards();
    $this->withToken($ua->createToken('a')->plainTextToken);
    $this->getJson('/api/v1/sales/documents')->assertOk()->assertJsonCount(0, 'data');
    $this->postJson('/api/v1/sales/documents', salesPayload($cb))->assertUnprocessable()->assertJsonValidationErrors('customer_id');
    $path = '/api/v1/sales/documents/'.$foreign['id'];
    $this->getJson($path)->assertNotFound();
    $this->getJson($path.'/pdf')->assertNotFound();
    $this->putJson($path, [...salesPayload($ca), 'version' => 1])->assertNotFound();
    $this->postJson($path.'/status', ['version' => 1, 'status' => 'sent'])->assertNotFound();
    $this->postJson($path.'/convert')->assertNotFound();
    $this->postJson($path.'/payments', ['amount' => 1, 'paid_at' => now()->toDateString(), 'method' => 'cash', 'idempotency_key' => (string) Str::uuid()])->assertNotFound();
    $this->postJson('/api/v1/sales/documents', salesPayload($ca))->assertCreated()->assertJsonPath('data.number', $foreign['number']);
});

it('rejects stale edits invalid states forged totals and invalid payment precision', function () {
    $tenant = Tenant::factory()->create();
    $user = salesUser($tenant);
    $customer = salesCustomer($tenant);
    $this->withToken($user->createToken('test')->plainTextToken);
    $payload = salesPayload($customer, 'invoice');
    $doc = $this->postJson('/api/v1/sales/documents', [...$payload, 'total' => 1, 'status' => 'paid', 'tenant_id' => 987])->assertCreated()->assertJsonPath('data.total', '214.2000')->assertJsonPath('data.status', 'draft')->json('data');
    $this->putJson('/api/v1/sales/documents/'.$doc['id'], [...$payload, 'version' => 99])->assertConflict();
    $this->postJson('/api/v1/sales/documents/'.$doc['id'].'/status', ['version' => 1, 'status' => 'paid'])->assertUnprocessable();
    $payment = ['amount' => '0.001', 'paid_at' => now()->toDateString(), 'method' => 'cash', 'idempotency_key' => (string) Str::uuid()];
    $this->postJson('/api/v1/sales/documents/'.$doc['id'].'/payments', $payment)->assertUnprocessable();
    $this->postJson('/api/v1/sales/documents/'.$doc['id'].'/status', ['version' => 1, 'status' => 'issued'])->assertOk();
    $this->postJson('/api/v1/sales/documents/'.$doc['id'].'/payments', $payment)->assertUnprocessable();
    $payload['lines'][0]['discount_percent'] = 101;
    $this->postJson('/api/v1/sales/documents', $payload)->assertUnprocessable();
});

it('enforces sales module activation and operation permissions', function () {
    $tenant = Tenant::factory()->create();
    $user = salesUser($tenant);
    $customer = salesCustomer($tenant);
    $this->withToken($user->createToken('test')->plainTextToken);
    $user->roles()->first()->permissions()->detach(Permission::query()->where('code', 'sales.create')->value('id'));
    $this->postJson('/api/v1/sales/documents', salesPayload($customer))->assertForbidden();
    $this->getJson('/api/v1/sales/documents')->assertOk();
    TenantModule::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('module_id', Module::query()->where('code', 'sales')->value('id'))->update(['enabled' => false]);
    $this->getJson('/api/v1/sales/documents')->assertForbidden();
});
