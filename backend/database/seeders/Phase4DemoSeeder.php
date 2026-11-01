<?php

namespace Database\Seeders;

use App\Models\CatalogItem;
use App\Models\InventoryItemProfile;
use App\Models\ItemCategory;
use App\Models\ItemIdentifier;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\UnitOfMeasure;
use App\Models\Warehouse;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class Phase4DemoSeeder extends Seeder
{
    public function run(): void
    {
        $database = config('database.connections.'.config('database.default').'.database');
        if (! app()->environment('preview') || $database !== 'business_saas_preview') {
            throw new \RuntimeException('Phase 4 demo data is restricted to the local business_saas_preview database.');
        }
        DB::transaction(function (): void {
            $tenant = Tenant::query()->where('slug', 'demo')->lockForUpdate()->firstOrFail();
            $master = function (string $model, string $code, string $name) use ($tenant) {
                return $model::withoutGlobalScopes()->firstOrCreate(['tenant_id' => $tenant->id, 'code' => $code], ['public_id' => (string) Str::uuid(), 'name' => $name, 'status' => 'active']);
            };
            $unit = $master(UnitOfMeasure::class, 'pcs', 'Piece / قطعة');
            $category = $master(ItemCategory::class, 'DEMO-PARTS', 'Demo components / قطع تجريبية');
            $master(Warehouse::class, 'DEMO-MAIN', 'Main warehouse / المستودع الرئيسي');
            $master(Warehouse::class, 'DEMO-BRANCH', 'Branch warehouse / مستودع الفرع');
            $master(Supplier::class, 'DEMO-SUPPLIER', 'Demo supplier / مورد تجريبي');
            $item = CatalogItem::withoutGlobalScopes()->firstOrCreate(['tenant_id' => $tenant->id, 'sku' => 'DEMO-P4-001'], [
                'public_id' => (string) Str::uuid(), 'name' => 'Demo component / قطعة تجريبية', 'type' => 'product',
                'price' => '25', 'currency_code' => 'EUR', 'unit' => $unit->code, 'status' => 'active', 'taxable' => true,
            ]);
            InventoryItemProfile::withoutGlobalScopes()->firstOrCreate(['tenant_id' => $tenant->id, 'catalog_item_id' => $item->id], ['unit_id' => $unit->id, 'category_id' => $category->id, 'minimum_quantity' => '5']);
            ItemIdentifier::withoutGlobalScopes()->firstOrCreate(['tenant_id' => $tenant->id, 'value' => 'MDR-DEMO-P4-001'], ['catalog_item_id' => $item->id, 'type' => 'barcode']);
        });
    }
}
