<?php

namespace App\Application\Inventory;

use App\Application\Audit\AuditLogger;
use App\Domain\Sales\DocumentTotals;
use App\Models\CatalogItem;
use App\Models\Currency;
use App\Models\InventoryDocument;
use App\Models\InventoryItemProfile;
use App\Models\InventoryLine;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\UnitOfMeasure;
use App\Models\Warehouse;
use Brick\Math\BigDecimal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class InventoryService
{
    public function __construct(private AuditLogger $audit) {}

    // One tenant lock orders all inventory mutations, including first balance creation.
    // This deliberately favors correctness over throughput for the local business MVP.
    public function lock(Request $request): void
    {
        Tenant::query()->whereKey($request->user()->tenant_id)->lockForUpdate()->firstOrFail();
    }

    public function find(string $id): InventoryDocument
    {
        return InventoryDocument::query()->where('public_id', $id)->firstOrFail();
    }

    public function reference(string $model, ?string $id, string $field)
    {
        $record = $id ? $model::query()->where('public_id', $id)->first() : null;
        if (! $record || $record->status !== 'active') {
            throw ValidationException::withMessages([$field => 'Select an active record from this workspace.']);
        }

        return $record;
    }

    public function create(Request $request, array $data): InventoryDocument
    {
        return DB::transaction(function () use ($request, $data) {
            $this->lock($request);
            $hash = hash('sha256', json_encode($data));
            $existing = InventoryDocument::query()->where('idempotency_key', $data['idempotency_key'])->first();
            if ($existing) {
                abort_unless(hash_equals($existing->payload_hash, $hash), 409, 'This request key was already used with different data.');

                return $existing;
            }
            $kind = $data['kind'];
            $warehouse = in_array($kind, ['adjustment', 'stocktake', 'transfer', 'receipt']) ? $this->reference(Warehouse::class, $data['warehouse_id'] ?? null, 'warehouse_id') : null;
            $destination = $kind === 'transfer' ? $this->reference(Warehouse::class, $data['destination_id'] ?? null, 'destination_id') : null;
            $supplier = $kind === 'order' ? $this->reference(Supplier::class, $data['supplier_id'] ?? null, 'supplier_id') : null;
            $source = null;
            if ($kind === 'receipt') {
                $source = $this->find($data['source_id']);
                abort_unless($source->kind === 'order' && in_array($source->status, ['ordered', 'partially_received']), 422, 'Only open purchase orders can be received.');
            } elseif (! empty($data['source_id'])) {
                abort(422, 'Use the approved request conversion action to link a purchase order.');
            }
            $lines = [];
            foreach ($data['lines'] as $input) {
                $item = $this->reference(CatalogItem::class, $input['catalog_item_id'], 'lines');
                abort_unless($item->type === 'product', 422, 'Only products can be stocked or purchased in this module.');
                $profile = InventoryItemProfile::query()->where('catalog_item_id', $item->id)->first();
                abort_unless($profile, 422, 'Configure a stock unit for every product first.');
                $unit = UnitOfMeasure::query()->findOrFail($profile->unit_id);
                abort_unless($unit->status === 'active', 422, 'The stock unit is inactive.');
                $quantity = BigDecimal::of((string) $input['quantity'])->toScale(4);
                abort_if($kind === 'stocktake' ? $quantity->isNegative() : ($kind === 'adjustment' ? $quantity->isZero() : ! $quantity->isPositive()), 422, 'Invalid quantity for this document type.');
                $sourceLine = null;
                if ($source) {
                    $sourceLine = InventoryLine::query()->where('document_id', $source->id)->where('catalog_item_id', $item->id)->first();
                    abort_unless($sourceLine, 422, 'The product is not on the purchase order.');
                    abort_if($quantity->isGreaterThan(BigDecimal::of($sourceLine->quantity)->minus($sourceLine->received_quantity)), 422, 'Receipt exceeds the remaining order quantity.');
                }
                $balance = $warehouse ? StockBalance::query()->where('warehouse_id', $warehouse->id)->where('catalog_item_id', $item->id)->first() : null;
                $lines[] = [
                    'public_id' => (string) Str::uuid(), 'catalog_item_id' => $item->id,
                    'name' => $item->name, 'unit' => $unit->code, 'quantity' => (string) $quantity,
                    'unit_price' => $kind === 'order' ? ($input['unit_price'] ?? '0') : '0',
                    'discount_percent' => $kind === 'order' ? ($input['discount_percent'] ?? '0') : '0',
                    'tax_percent' => $kind === 'order' ? ($input['tax_percent'] ?? '0') : '0',
                    'source_line_id' => $sourceLine?->id,
                    'stock_version' => $kind === 'stocktake' ? ($balance?->version ?? 0) : null,
                ];
            }
            $total = '0';
            if ($kind === 'order') {
                $precision = Currency::query()->where('code', $data['currency_code'])->value('decimal_places');
                $calculated = (new DocumentTotals)->calculate($lines, $precision);
                $total = $calculated['total'];
                abort_if(BigDecimal::of($total)->isGreaterThan('99999999999999.9999'), 422, 'Order total exceeds the supported limit.');
                foreach ($lines as $i => &$line) {
                    $line['total'] = $calculated['lines'][$i]['total'];
                }
                unset($line);
            }
            $prefix = ['adjustment' => 'ADJ', 'stocktake' => 'CNT', 'transfer' => 'TRF', 'request' => 'REQ', 'order' => 'PO', 'receipt' => 'GRN'][$kind];
            $number = $prefix.'-'.now()->year.'-'.str_pad((string) (InventoryDocument::query()->where('kind', $kind)->whereYear('created_at', now()->year)->count() + 1), 6, '0', STR_PAD_LEFT);
            $doc = InventoryDocument::query()->create([
                'public_id' => (string) Str::uuid(), 'idempotency_key' => $data['idempotency_key'], 'payload_hash' => $hash,
                'number' => $number, 'kind' => $kind, 'warehouse_id' => $warehouse?->id, 'destination_id' => $destination?->id,
                'supplier_id' => $supplier?->id, 'supplier_snapshot' => $supplier?->only(['name', 'address', 'email', 'phone']),
                'source_id' => $source?->id, 'currency_code' => $kind === 'order' ? $data['currency_code'] : null,
                'document_date' => $data['document_date'], 'notes' => $data['notes'] ?? null, 'total' => $total,
            ]);
            foreach ($lines as $line) {
                InventoryLine::query()->create(['document_id' => $doc->id, ...$line]);
            }
            $this->audit->record('inventory.document.created', $request, InventoryDocument::class, $doc->id, ['number' => $number]);

            return $doc->refresh();
        }, 3);
    }

    public function transition(Request $request, string $id, string $status, int $version): InventoryDocument
    {
        return DB::transaction(function () use ($request, $id, $status, $version) {
            $this->lock($request);
            $doc = $this->find($id);
            if ($doc->status === $status) {
                return $doc;
            }
            abort_unless($doc->version === $version, 409, 'The document changed. Reload before continuing.');
            abort_unless(in_array($status, $this->transitions($doc)), 422, 'This status transition is not allowed.');
            if ($status === 'ordered') {
                abort_unless(Supplier::query()->findOrFail($doc->supplier_id)->status === 'active', 422, 'The supplier is inactive.');
            }
            if ($status === 'posted') {
                $this->post($doc);
            }
            $before = $doc->status;
            $doc->update(['status' => $status, 'version' => $doc->version + 1, 'posted_at' => $status === 'posted' ? now() : null]);
            $this->audit->record('inventory.document.'.$status, $request, InventoryDocument::class, $doc->id, ['before' => $before, 'number' => $doc->number]);

            return $doc->refresh();
        }, 3);
    }

    public function transitions(InventoryDocument $doc): array
    {
        if ($doc->kind === 'request') {
            return match ($doc->status) {
                'draft' => ['submitted', 'cancelled'], 'submitted' => ['approved', 'rejected', 'cancelled'], 'approved' => ['cancelled'], default => []
            };
        }
        if ($doc->kind === 'order') {
            return match ($doc->status) {
                'draft' => ['ordered', 'cancelled'], 'ordered' => ['cancelled'], default => []
            };
        }

        return $doc->status === 'draft' ? ['posted', 'cancelled'] : [];
    }

    private function post(InventoryDocument $doc): void
    {
        $warehouse = Warehouse::query()->findOrFail($doc->warehouse_id);
        abort_unless($warehouse->status === 'active', 422, 'The warehouse is inactive.');
        if ($doc->destination_id) {
            abort_unless(Warehouse::query()->findOrFail($doc->destination_id)->status === 'active', 422, 'The destination is inactive.');
        }
        $source = $doc->source_id ? InventoryDocument::query()->findOrFail($doc->source_id) : null;
        if ($source) {
            abort_unless(in_array($source->status, ['ordered', 'partially_received']), 422, 'The purchase order is no longer open.');
        }
        foreach (InventoryLine::query()->where('document_id', $doc->id)->orderBy('catalog_item_id')->get() as $line) {
            $item = CatalogItem::query()->findOrFail($line->catalog_item_id);
            abort_unless($item->type === 'product' && $item->status === 'active', 422, 'The product is no longer active.');
            $quantity = BigDecimal::of($line->quantity);
            if ($doc->kind === 'stocktake') {
                $balance = $this->balance($doc->warehouse_id, $line->catalog_item_id);
                abort_unless($balance->version === $line->stock_version, 409, 'Stock changed since this count was created. Cancel it and create a new count.');
                $quantity = $quantity->minus($balance->quantity);
            }
            if ($doc->kind === 'receipt') {
                $orderLine = InventoryLine::query()->where('document_id', $source->id)->findOrFail($line->source_line_id);
                $received = BigDecimal::of($orderLine->received_quantity)->plus($quantity);
                abort_if($received->isGreaterThan($orderLine->quantity), 422, 'Receipt exceeds the remaining order quantity.');
                $orderLine->update(['received_quantity' => (string) $received]);
            }
            if ($doc->kind === 'transfer') {
                $this->move($doc, $line->catalog_item_id, $doc->warehouse_id, $quantity->negated());
                $this->move($doc, $line->catalog_item_id, $doc->destination_id, $quantity);
            } else {
                $this->move($doc, $line->catalog_item_id, $doc->warehouse_id, $quantity);
            }
        }
        if ($source) {
            $remaining = InventoryLine::query()->where('document_id', $source->id)->whereColumn('received_quantity', '<', 'quantity')->exists();
            $source->update(['status' => $remaining ? 'partially_received' : 'received', 'version' => $source->version + 1]);
        }
    }

    private function balance(int $warehouse, int $item): StockBalance
    {
        return StockBalance::query()->firstOrCreate(['warehouse_id' => $warehouse, 'catalog_item_id' => $item], ['quantity' => '0', 'version' => 0]);
    }

    private function move(InventoryDocument $doc, int $item, int $warehouse, BigDecimal $delta): void
    {
        $balance = $this->balance($warehouse, $item);
        $after = BigDecimal::of($balance->quantity)->plus($delta)->toScale(4);
        abort_if($after->isNegative(), 422, 'Insufficient stock. Negative balances are not allowed.');
        abort_if($after->isGreaterThan('99999999999999.9999'), 422, 'Stock quantity exceeds the supported limit.');
        $balance->update(['quantity' => (string) $after, 'version' => $balance->version + 1]);
        StockMovement::query()->create(['public_id' => (string) Str::uuid(), 'warehouse_id' => $warehouse, 'catalog_item_id' => $item,
            'document_id' => $doc->id, 'quantity_delta' => (string) $delta, 'quantity_after' => (string) $after, 'reason' => $doc->kind]);
    }

    public function convert(Request $request, string $id, array $data): InventoryDocument
    {
        return DB::transaction(function () use ($request, $id, $data) {
            $this->lock($request);
            $source = $this->find($id);
            abort_unless($source->kind === 'request', 422, 'Only purchase requests can be converted.');
            $existing = InventoryDocument::query()->where('source_id', $source->id)->where('kind', 'order')->first();
            if ($existing) {
                return $existing;
            }
            abort_unless($source->status === 'approved', 422, 'Approve the purchase request first.');
            $expected = InventoryLine::query()->where('document_id', $source->id)->get();
            abort_unless(count($data['lines']) === $expected->count(), 422, 'All requested lines must be included.');
            foreach ($expected as $line) {
                $item = CatalogItem::query()->findOrFail($line->catalog_item_id);
                $input = collect($data['lines'])->firstWhere('catalog_item_id', $item->public_id);
                abort_unless($input && BigDecimal::of((string) $input['quantity'])->isEqualTo($line->quantity), 422, 'Requested products and quantities must remain unchanged.');
            }
            abort_if(InventoryDocument::query()->where('idempotency_key', $data['idempotency_key'])->exists(), 409, 'Use a new request key for this conversion.');
            $doc = $this->create($request, [...$data, 'kind' => 'order', 'source_id' => null]);
            abort_if($doc->source_id && $doc->source_id !== $source->id, 409, 'Order is already linked.');
            $doc->update(['source_id' => $source->id]);
            $source->update(['status' => 'converted', 'version' => $source->version + 1]);
            $this->audit->record('inventory.request.converted', $request, InventoryDocument::class, $source->id, ['order' => $doc->number]);

            return $doc;
        }, 3);
    }
}
