<?php

use App\Models\CatalogItem;
use App\Models\Currency;
use App\Models\Tenant;
use Illuminate\Support\Str;

it('rejects catalog currency mismatches on create and draft edits', function () {
    $tenant = Tenant::factory()->create();
    $user = salesUser($tenant);
    Currency::query()->firstOrCreate(['code' => 'USD'], ['name' => 'US Dollar', 'symbol' => '$', 'decimal_places' => 2, 'is_active' => true]);
    $item = CatalogItem::withoutGlobalScopes()->create(['tenant_id' => $tenant->id, 'public_id' => (string) Str::uuid(), 'type' => 'service', 'name' => 'Consulting', 'sku' => 'CONSULT', 'price' => 100, 'currency_code' => 'USD', 'unit' => 'hour', 'status' => 'active', 'taxable' => true]);
    $payload = salesPayload(salesCustomer($tenant));
    $payload['lines'][0]['catalog_item_id'] = $item->public_id;
    $this->withToken($user->createToken('test')->plainTextToken);
    $this->postJson('/api/v1/sales/documents', $payload)->assertUnprocessable()->assertJsonValidationErrors('lines.0.catalog_item_id');
    $this->assertDatabaseCount('sales_documents', 0);
    $payload['currency_code'] = 'USD';
    $doc = $this->postJson('/api/v1/sales/documents', $payload)->assertCreated()->json('data');
    $this->putJson('/api/v1/sales/documents/'.$doc['id'], [...$payload, 'currency_code' => 'EUR', 'version' => $doc['version']])->assertUnprocessable()->assertJsonValidationErrors('lines.0.catalog_item_id');
    $this->getJson('/api/v1/sales/documents/'.$doc['id'])->assertOk()->assertJsonPath('data.currency_code', 'USD')->assertJsonPath('data.version', 1);
});

it('settles zero total invoices without creating a payment', function () {
    $tenant = Tenant::factory()->create();
    $user = salesUser($tenant);
    $payload = salesPayload(salesCustomer($tenant), 'invoice');
    $payload['lines'][0]['discount_percent'] = 100;
    $this->withToken($user->createToken('test')->plainTextToken);
    $doc = $this->postJson('/api/v1/sales/documents', $payload)->assertCreated()->assertJsonPath('data.total', '0.0000')->json('data');
    $this->postJson('/api/v1/sales/documents/'.$doc['id'].'/status', ['status' => 'issued', 'version' => 1])->assertOk()->assertJsonPath('data.status', 'paid');
    $this->assertDatabaseCount('sales_payments', 0);
});

it('rejects payment key reuse with changed data and cancellation after payment', function () {
    $tenant = Tenant::factory()->create();
    $user = salesUser($tenant);
    $this->withToken($user->createToken('test')->plainTextToken);
    $doc = $this->postJson('/api/v1/sales/documents', salesPayload(salesCustomer($tenant), 'invoice'))->assertCreated()->json('data');
    $this->postJson('/api/v1/sales/documents/'.$doc['id'].'/status', ['status' => 'issued', 'version' => 1])->assertOk();
    $payment = ['amount' => '100', 'paid_at' => now()->toDateString(), 'method' => 'cash', 'idempotency_key' => (string) Str::uuid()];
    $doc = $this->postJson('/api/v1/sales/documents/'.$doc['id'].'/payments', $payment)->assertOk()->json('data');
    $this->postJson('/api/v1/sales/documents/'.$doc['id'].'/payments', [...$payment, 'amount' => '101'])->assertUnprocessable();
    $this->postJson('/api/v1/sales/documents/'.$doc['id'].'/status', ['status' => 'cancelled', 'version' => $doc['version']])->assertUnprocessable();
    $this->assertDatabaseCount('sales_payments', 1);
});

it('keeps cancelled document numbers reserved', function () {
    $tenant = Tenant::factory()->create();
    $user = salesUser($tenant);
    $payload = salesPayload(salesCustomer($tenant));
    $this->withToken($user->createToken('test')->plainTextToken);
    $doc = $this->postJson('/api/v1/sales/documents', $payload)->assertCreated()->json('data');
    $this->postJson('/api/v1/sales/documents/'.$doc['id'].'/status', ['status' => 'cancelled', 'version' => 1])->assertOk();
    $this->postJson('/api/v1/sales/documents', $payload)->assertCreated()->assertJsonPath('data.number', 'QUO-'.now()->year.'-000002');
    $this->getJson('/api/v1/sales/documents/'.$doc['id'])->assertOk()->assertJsonPath('data.status', 'cancelled');
});

it('returns validation errors for duplicate tenant catalog SKUs', function () {
    $tenant = Tenant::factory()->create();
    $user = catalogUser($tenant);
    catalogCurrency();
    $this->withToken($user->createToken('test')->plainTextToken);
    $payload = ['type' => 'product', 'name' => 'Product', 'sku' => 'SAME-001', 'price' => 10, 'currency_code' => 'EUR', 'unit' => 'piece', 'status' => 'active', 'taxable' => false];
    $doc = $this->postJson('/api/v1/catalog-items', $payload)->assertCreated()->json('data');
    $this->postJson('/api/v1/catalog-items', $payload)->assertUnprocessable()->assertJsonValidationErrors('sku');
    $this->putJson('/api/v1/catalog-items/'.$doc['id'], $payload)->assertOk();
});
