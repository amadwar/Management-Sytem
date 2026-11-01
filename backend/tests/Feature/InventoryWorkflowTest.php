<?php

use App\Models\CatalogItem;
use App\Models\Currency;
use App\Models\Module;
use App\Models\Permission;
use App\Models\StockBalance;
use App\Models\Tenant;
use App\Models\TenantModule;
use Illuminate\Support\Str;

function inventoryFixture($test): array
{
    $tenant = Tenant::factory()->create();
    $user = crmUser($tenant);
    foreach (['inventory.view', 'inventory.manage', 'purchasing.manage', 'purchasing.approve', 'catalog.view', 'catalog.update', 'catalog.delete'] as $code) {
        $permission = Permission::query()->firstOrCreate(['code' => $code], ['name' => $code, 'module_code' => 'inventory']);
        $user->roles()->first()->permissions()->syncWithoutDetaching([$permission->id]);
    }
    $module = Module::query()->firstOrCreate(['code' => 'inventory'], ['name' => 'Inventory', 'is_core' => false, 'is_active' => true]);
    TenantModule::withoutGlobalScopes()->create(['tenant_id' => $tenant->id, 'module_id' => $module->id, 'enabled' => true]);
    Currency::query()->firstOrCreate(['code' => 'EUR'], ['name' => 'Euro', 'symbol' => '€', 'decimal_places' => 2, 'is_active' => true]);
    app('auth')->forgetGuards();
    $token = $user->createToken('inventory-test')->plainTextToken;
    $test->withToken($token);
    $master = fn ($path, $code) => $test->postJson('/api/v1/inventory/'.$path, ['code' => $code, 'name' => $code, 'status' => 'active'])->assertCreated()->json('data');
    $warehouse = $master('warehouses', 'MAIN');
    $destination = $master('warehouses', 'BRANCH');
    $unit = $master('units', 'pcs');
    $supplier = $master('suppliers', 'SUP-1');
    $category = $master('categories', 'PARTS');
    $item = CatalogItem::withoutGlobalScopes()->create(['tenant_id' => $tenant->id, 'public_id' => (string) Str::uuid(), 'type' => 'product', 'sku' => 'P-1', 'name' => 'Test product', 'price' => '10', 'currency_code' => 'EUR', 'unit' => 'pcs', 'status' => 'active', 'taxable' => true]);
    $test->putJson('/api/v1/inventory/products/'.$item->public_id, ['unit_id' => $unit['id'], 'category_id' => $category['id'], 'minimum_quantity' => '3', 'identifiers' => [['type' => 'barcode', 'value' => '123456789']]])->assertOk();

    return compact('tenant', 'user', 'token', 'warehouse', 'destination', 'supplier', 'unit', 'category', 'item');
}

function inventoryPayload(array $f, string $kind = 'adjustment', string $quantity = '10'): array
{
    return ['kind' => $kind, 'warehouse_id' => $f['warehouse']['id'], 'destination_id' => $f['destination']['id'],
        'supplier_id' => $f['supplier']['id'], 'currency_code' => 'EUR', 'document_date' => now()->toDateString(),
        'idempotency_key' => (string) Str::uuid(), 'notes' => 'Opening / test stock',
        'lines' => [['catalog_item_id' => $f['item']->public_id, 'quantity' => $quantity, 'unit_price' => '10', 'discount_percent' => '10', 'tax_percent' => '19']]];
}

function inventoryCreate($test, array $payload): array
{
    return $test->postJson('/api/v1/inventory/documents', $payload)->assertCreated()->json('data');
}

function inventoryStatus($test, array $doc, string $status): array
{
    return $test->postJson('/api/v1/inventory/documents/'.$doc['id'].'/status', ['status' => $status, 'version' => $doc['version']])->assertOk()->json('data');
}

it('posts opening balances transfers issues and stocktakes with immutable movement history', function () {
    $f = inventoryFixture($this);
    $this->getJson('/api/v1/inventory/balances?low_stock=1')->assertOk()->assertJsonCount(2, 'data');
    $opening = inventoryCreate($this, inventoryPayload($f));
    $this->assertDatabaseCount('stock_movements', 0);
    inventoryStatus($this, $opening, 'posted');
    inventoryStatus($this, $opening, 'posted');
    $this->assertDatabaseCount('stock_movements', 1);
    $transfer = inventoryCreate($this, inventoryPayload($f, 'transfer', '4'));
    inventoryStatus($this, $transfer, 'posted');
    $this->assertDatabaseCount('stock_movements', 3);
    $this->getJson('/api/v1/inventory/balances?warehouse_id='.$f['warehouse']['id'])->assertOk()->assertJsonPath('data.0.quantity', '6.0000');
    inventoryStatus($this, inventoryCreate($this, inventoryPayload($f, 'adjustment', '-1.2500')), 'posted');
    inventoryStatus($this, inventoryCreate($this, inventoryPayload($f, 'stocktake', '3.1250')), 'posted');
    $this->getJson('/api/v1/inventory/balances?warehouse_id='.$f['warehouse']['id'])->assertOk()->assertJsonPath('data.0.quantity', '3.1250');
    $this->getJson('/api/v1/inventory/movements')->assertOk()->assertJsonCount(5, 'data');
    $this->postJson('/api/v1/inventory/documents/'.$opening['id'].'/status', ['status' => 'cancelled', 'version' => 2])->assertUnprocessable();
    $this->assertDatabaseHas('audit_logs', ['action' => 'inventory.document.posted', 'tenant_id' => $f['tenant']->id]);
});

it('runs request approval conversion and partial receipts without overreceiving', function () {
    $f = inventoryFixture($this);
    $request = inventoryCreate($this, inventoryPayload($f, 'request', '10'));
    $orderPayload = inventoryPayload($f, 'order', '10');
    $this->postJson('/api/v1/inventory/documents/'.$request['id'].'/convert', $orderPayload)->assertUnprocessable();
    $request = inventoryStatus($this, $request, 'submitted');
    $request = inventoryStatus($this, $request, 'approved');
    $order = $this->postJson('/api/v1/inventory/documents/'.$request['id'].'/convert', $orderPayload)->assertOk()->assertJsonPath('data.total', '107.1000')->json('data');
    $this->postJson('/api/v1/inventory/documents/'.$request['id'].'/convert', $orderPayload)->assertOk()->assertJsonPath('data.id', $order['id']);
    $this->getJson('/api/v1/inventory/documents/'.$request['id'])->assertOk()->assertJsonPath('data.status', 'converted');
    $order = inventoryStatus($this, $order, 'ordered');
    $payload = [...inventoryPayload($f, 'receipt', '4'), 'source_id' => $order['id']];
    $receipt = inventoryCreate($this, $payload);
    inventoryStatus($this, $receipt, 'posted');
    inventoryStatus($this, $receipt, 'posted');
    $this->getJson('/api/v1/inventory/documents/'.$order['id'])->assertOk()->assertJsonPath('data.status', 'partially_received')->assertJsonPath('data.lines.0.received_quantity', '4.0000');
    $this->postJson('/api/v1/inventory/documents', [...inventoryPayload($f, 'receipt', '7'), 'source_id' => $order['id']])->assertUnprocessable();
    $remaining = inventoryCreate($this, [...inventoryPayload($f, 'receipt', '6'), 'source_id' => $order['id']]);
    $competing = inventoryCreate($this, [...inventoryPayload($f, 'receipt', '6'), 'source_id' => $order['id']]);
    inventoryStatus($this, $remaining, 'posted');
    $this->postJson('/api/v1/inventory/documents/'.$competing['id'].'/status', ['status' => 'posted', 'version' => 1])->assertUnprocessable();
    $this->getJson('/api/v1/inventory/documents/'.$order['id'])->assertOk()->assertJsonPath('data.status', 'received')->assertJsonPath('data.lines.0.received_quantity', '10.0000');
    $this->assertDatabaseCount('stock_movements', 2);
});

it('rejects overdrafts and stale counts and rolls back every line on failure', function () {
    $f = inventoryFixture($this);
    inventoryStatus($this, inventoryCreate($this, inventoryPayload($f)), 'posted');
    $count = inventoryCreate($this, inventoryPayload($f, 'stocktake', '8'));
    inventoryStatus($this, inventoryCreate($this, inventoryPayload($f, 'adjustment', '1')), 'posted');
    $this->postJson('/api/v1/inventory/documents/'.$count['id'].'/status', ['status' => 'posted', 'version' => 1])->assertConflict();
    $transfer = inventoryCreate($this, inventoryPayload($f, 'transfer', '12'));
    $this->postJson('/api/v1/inventory/documents/'.$transfer['id'].'/status', ['status' => 'posted', 'version' => 1])->assertUnprocessable();
    $this->assertDatabaseCount('stock_movements', 2);
    $this->getJson('/api/v1/inventory/balances?warehouse_id='.$f['destination']['id'])->assertOk()->assertJsonPath('data.0.quantity', '0.0000');
    $this->getJson('/api/v1/inventory/documents/'.$transfer['id'])->assertOk()->assertJsonPath('data.status', 'draft');
});

it('validates quantity precision product type duplicates and creation idempotency', function () {
    $f = inventoryFixture($this);
    $payload = inventoryPayload($f);
    $doc = inventoryCreate($this, $payload);
    $this->postJson('/api/v1/inventory/documents', $payload)->assertCreated()->assertJsonPath('data.id', $doc['id']);
    $this->postJson('/api/v1/inventory/documents', [...$payload, 'notes' => 'Changed'])->assertConflict();
    foreach (['0', '1.00001'] as $quantity) {
        $this->postJson('/api/v1/inventory/documents', inventoryPayload($f, 'adjustment', $quantity))->assertUnprocessable();
    }
    $this->postJson('/api/v1/inventory/documents', inventoryPayload($f, 'transfer', '-1'))->assertUnprocessable();
    $this->postJson('/api/v1/inventory/documents', inventoryPayload($f, 'stocktake', '-1'))->assertUnprocessable();
    $this->postJson('/api/v1/inventory/documents', [...inventoryPayload($f), 'lines' => [$payload['lines'][0], $payload['lines'][0]]])->assertUnprocessable();
    $f['item']->update(['type' => 'service']);
    $this->postJson('/api/v1/inventory/documents', inventoryPayload($f))->assertUnprocessable();
});

it('isolates documents masters identifiers balances movements and product references by tenant', function () {
    $a = inventoryFixture($this);
    $doc = inventoryCreate($this, inventoryPayload($a));
    inventoryStatus($this, $doc, 'posted');
    $b = inventoryFixture($this);
    $this->getJson('/api/v1/inventory/documents')->assertOk()->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/inventory/movements')->assertOk()->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/inventory/documents/'.$doc['id'])->assertNotFound();
    $this->postJson('/api/v1/inventory/documents/'.$doc['id'].'/status', ['status' => 'posted', 'version' => 1])->assertNotFound();
    $this->getJson('/api/v1/inventory/balances?warehouse_id='.$a['warehouse']['id'])->assertOk()->assertJsonCount(0, 'data');
    $this->postJson('/api/v1/inventory/documents', inventoryPayload($a))->assertUnprocessable();
    $this->postJson('/api/v1/inventory/documents', [...inventoryPayload($b), 'supplier_id' => $a['supplier']['id'], 'kind' => 'order'])->assertUnprocessable();
    $this->putJson('/api/v1/inventory/warehouses/'.$a['warehouse']['id'], ['code' => 'x', 'name' => 'x', 'status' => 'active'])->assertNotFound();
    $this->putJson('/api/v1/inventory/products/'.$a['item']->public_id, [])->assertNotFound();
    $this->putJson('/api/v1/inventory/products/'.$b['item']->public_id, ['unit_id' => $a['unit']['id'], 'minimum_quantity' => 0, 'identifiers' => []])->assertUnprocessable();
    $this->getJson('/api/v1/inventory/products?search=123456789')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $b['item']->public_id);
});

it('enforces module activation separate write permissions and approval permissions', function () {
    $f = inventoryFixture($this);
    $request = inventoryStatus($this, inventoryCreate($this, inventoryPayload($f, 'request')), 'submitted');
    $role = $f['user']->roles()->first();
    $role->permissions()->detach(Permission::query()->whereIn('code', ['inventory.manage', 'purchasing.approve'])->pluck('id'));
    $this->postJson('/api/v1/inventory/documents', inventoryPayload($f))->assertForbidden();
    $this->postJson('/api/v1/inventory/documents/'.$request['id'].'/status', ['status' => 'approved', 'version' => $request['version']])->assertForbidden();
    $this->postJson('/api/v1/inventory/warehouses', ['code' => 'X', 'name' => 'X', 'status' => 'active'])->assertForbidden();
    $this->getJson('/api/v1/inventory/balances')->assertOk();
    $role->permissions()->detach(Permission::query()->where('code', 'purchasing.manage')->value('id'));
    $this->postJson('/api/v1/inventory/documents', inventoryPayload($f, 'order'))->assertForbidden();
    TenantModule::withoutGlobalScopes()->where('tenant_id', $f['tenant']->id)->where('module_id', Module::query()->where('code', 'inventory')->value('id'))->update(['enabled' => false]);
    $this->getJson('/api/v1/inventory/balances')->assertForbidden();
});

it('preserves stock units and product history against catalog edits and deletion', function () {
    $f = inventoryFixture($this);
    inventoryStatus($this, inventoryCreate($this, inventoryPayload($f)), 'posted');
    $this->deleteJson('/api/v1/catalog-items/'.$f['item']->public_id)->assertUnprocessable();
    $data = $f['item']->only(['type', 'sku', 'name', 'price', 'currency_code', 'unit', 'status', 'taxable']);
    $this->putJson('/api/v1/catalog-items/'.$f['item']->public_id, [...$data, 'type' => 'service'])->assertUnprocessable();
    $this->putJson('/api/v1/catalog-items/'.$f['item']->public_id, [...$data, 'unit' => 'kg'])->assertUnprocessable();
    $this->putJson('/api/v1/catalog-items/'.$f['item']->public_id, [...$data, 'status' => 'inactive'])->assertUnprocessable();
    $this->putJson('/api/v1/inventory/warehouses/'.$f['warehouse']['id'], [...$f['warehouse'], 'status' => 'inactive'])->assertUnprocessable();
    $this->putJson('/api/v1/inventory/units/'.$f['unit']['id'], [...$f['unit'], 'code' => 'kg'])->assertUnprocessable();
    $unit = $this->postJson('/api/v1/inventory/units', ['code' => 'kg', 'name' => 'Kilogram', 'status' => 'active'])->assertCreated()->json('data');
    $this->putJson('/api/v1/inventory/products/'.$f['item']->public_id, ['unit_id' => $unit['id'], 'minimum_quantity' => 0, 'identifiers' => []])->assertUnprocessable();
});

it('cancels drafts safely and prevents receipt of cancelled purchase orders', function () {
    $f = inventoryFixture($this);
    $order = inventoryStatus($this, inventoryCreate($this, inventoryPayload($f, 'order')), 'ordered');
    $receipt = inventoryCreate($this, [...inventoryPayload($f, 'receipt'), 'source_id' => $order['id']]);
    inventoryStatus($this, $order, 'cancelled');
    $this->postJson('/api/v1/inventory/documents/'.$receipt['id'].'/status', ['status' => 'posted', 'version' => 1])->assertUnprocessable();
    inventoryStatus($this, $receipt, 'cancelled');
    $this->assertDatabaseCount('stock_movements', 0);
    $doc = inventoryCreate($this, inventoryPayload($f));
    $this->postJson('/api/v1/inventory/documents/'.$doc['id'].'/status', ['status' => 'posted', 'version' => 9])->assertConflict();
    inventoryStatus($this, $doc, 'cancelled');
});

it('rolls back an entire multi-product transfer when a later product has insufficient stock', function () {
    $f = inventoryFixture($this);
    inventoryStatus($this, inventoryCreate($this, inventoryPayload($f, 'adjustment', '5')), 'posted');
    $second = $f['item']->replicate(['public_id', 'sku']);
    $second->public_id = (string) Str::uuid();
    $second->sku = 'P-2';
    $second->save();
    $this->putJson('/api/v1/inventory/products/'.$second->public_id, ['unit_id' => $f['unit']['id'], 'minimum_quantity' => 0, 'identifiers' => []])->assertOk();
    $payload = inventoryPayload($f, 'transfer', '2');
    $payload['lines'][] = ['catalog_item_id' => $second->public_id, 'quantity' => '1'];
    $doc = inventoryCreate($this, $payload);
    $this->postJson('/api/v1/inventory/documents/'.$doc['id'].'/status', ['status' => 'posted', 'version' => 1])->assertUnprocessable();
    $this->assertDatabaseCount('stock_movements', 1);
    $this->assertDatabaseCount('stock_balances', 1);
    expect(StockBalance::withoutGlobalScopes()->first()->quantity)->toBe('5.0000');
});

it('rejects reused conversion keys and changed approved request quantities', function () {
    $f = inventoryFixture($this);
    $request = inventoryStatus($this, inventoryStatus($this, inventoryCreate($this, inventoryPayload($f, 'request')), 'submitted'), 'approved');
    $payload = inventoryPayload($f, 'order');
    $this->postJson('/api/v1/inventory/documents/'.$request['id'].'/convert', [...$payload, 'lines' => [['catalog_item_id' => $f['item']->public_id, 'quantity' => '11']]])->assertUnprocessable();
    $existing = inventoryCreate($this, [...$payload, 'source_id' => null]);
    $this->postJson('/api/v1/inventory/documents/'.$request['id'].'/convert', $payload)->assertConflict();
    $this->getJson('/api/v1/inventory/documents/'.$existing['id'])->assertOk()->assertJsonPath('data.source_id', null);
    $this->getJson('/api/v1/inventory/documents/'.$request['id'])->assertOk()->assertJsonPath('data.status', 'approved');
});

it('rejects duplicate identifiers and paginates master records without exposing internal ids', function () {
    $f = inventoryFixture($this);
    $second = $f['item']->replicate(['public_id', 'sku']);
    $second->public_id = (string) Str::uuid();
    $second->sku = 'P-2';
    $second->save();
    $this->putJson('/api/v1/inventory/products/'.$second->public_id, ['unit_id' => $f['unit']['id'], 'minimum_quantity' => 0, 'identifiers' => [['type' => 'qr', 'value' => '123456789']]])->assertUnprocessable();
    $this->getJson('/api/v1/inventory/warehouses?per_page=1&page=2')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('meta.total', 2)->assertJsonMissingPath('data.0.tenant_id');
    $this->getJson('/api/v1/inventory/products?search=123456789')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.unit_id', $f['unit']['id']);
});
