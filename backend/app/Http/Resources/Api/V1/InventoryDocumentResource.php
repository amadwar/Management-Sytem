<?php

namespace App\Http\Resources\Api\V1;

use App\Application\Inventory\InventoryService;
use App\Models\CatalogItem;
use App\Models\InventoryDocument;
use App\Models\InventoryLine;
use App\Models\Supplier;
use App\Models\Warehouse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class InventoryDocumentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $warehouse = $this->warehouse_id ? Warehouse::query()->find($this->warehouse_id) : null;
        $destination = $this->destination_id ? Warehouse::query()->find($this->destination_id) : null;
        $supplier = $this->supplier_id ? Supplier::query()->find($this->supplier_id) : null;
        $source = $this->source_id ? InventoryDocument::query()->find($this->source_id) : null;
        $lines = InventoryLine::query()->where('document_id', $this->resource->id)->orderBy('id')->get();
        $items = CatalogItem::query()->whereIn('id', $lines->pluck('catalog_item_id'))->get()->keyBy('id');

        return [
            'id' => $this->public_id, 'number' => $this->number, 'kind' => $this->kind, 'status' => $this->status,
            'version' => $this->version, 'document_date' => $this->document_date, 'notes' => $this->notes,
            'warehouse_id' => $warehouse?->public_id, 'warehouse_name' => $warehouse?->name,
            'destination_id' => $destination?->public_id, 'destination_name' => $destination?->name,
            'supplier_id' => $supplier?->public_id, 'supplier' => $this->supplier_snapshot,
            'source_id' => $source?->public_id, 'source_number' => $source?->number,
            'currency_code' => $this->currency_code, 'total' => $this->total,
            'posted_at' => $this->posted_at, 'created_at' => $this->created_at,
            'transitions' => app(InventoryService::class)->transitions($this->resource),
            'lines' => $lines->map(fn ($line) => [
                'id' => $line->public_id, 'catalog_item_id' => $items[$line->catalog_item_id]->public_id,
                ...$line->only(['name', 'unit', 'quantity', 'unit_price', 'discount_percent', 'tax_percent', 'total', 'received_quantity', 'stock_version']),
            ]),
        ];
    }
}
