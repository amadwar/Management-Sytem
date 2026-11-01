<?php

namespace App\Http\Controllers\Api\V1;

use App\Application\Audit\AuditLogger;
use App\Application\Inventory\InventoryService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\InventoryDocumentRequest;
use App\Http\Resources\Api\V1\InventoryDocumentResource;
use App\Models\CatalogItem;
use App\Models\InventoryDocument;
use App\Models\InventoryItemProfile;
use App\Models\InventoryLine;
use App\Models\ItemCategory;
use App\Models\ItemIdentifier;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\UnitOfMeasure;
use App\Models\Warehouse;
use Brick\Math\BigDecimal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class InventoryController extends Controller
{
    private const MASTERS = ['warehouses' => Warehouse::class, 'suppliers' => Supplier::class, 'categories' => ItemCategory::class, 'units' => UnitOfMeasure::class];

    public function __construct(private InventoryService $service) {}

    private function page($query, Request $request, callable $serialize)
    {
        $page = $query->paginate(max(1, min(100, (int) $request->query('per_page', 20))));

        return response()->json(['data' => $page->getCollection()->map($serialize), 'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()]]);
    }

    public function masters(Request $request, string $resource)
    {
        $model = self::MASTERS[$resource];
        $query = $model::query()->orderBy('name');
        if ($search = trim((string) $request->query('search'))) {
            $query->where(fn ($q) => $q->whereLike('name', '%'.$search.'%')->orWhereLike('code', '%'.$search.'%'));
        }

        return $this->page($query, $request, fn ($r) => ['id' => $r->public_id, ...$r->only(['code', 'name', 'status', 'address', 'email', 'phone'])]);
    }

    public function saveMaster(Request $request, string $resource, ?string $record = null)
    {
        return DB::transaction(function () use ($request, $resource, $record) {
            $this->service->lock($request);
            $model = self::MASTERS[$resource];
            $entry = $record ? $model::query()->where('public_id', $record)->firstOrFail() : new $model;
            $data = $request->validate([
                'code' => ['required', 'string', 'max:50', Rule::unique($entry->getTable(), 'code')->where('tenant_id', $request->user()->tenant_id)->ignore($entry->id)],
                'name' => ['required', 'string', 'max:255'], 'status' => ['required', Rule::in(['active', 'inactive'])],
                'address' => ['nullable', 'string', 'max:2000'], 'email' => ['nullable', 'email', 'max:255'], 'phone' => ['nullable', 'string', 'max:80'],
            ]);
            if ($resource === 'units' && $record && $entry->code !== $data['code']) {
                abort_if(InventoryItemProfile::query()->where('unit_id', $entry->id)->exists(), 422, 'The unit code is in use and cannot be changed.');
            }
            if ($resource === 'warehouses' && $data['status'] === 'inactive' && $record) {
                abort_if(StockBalance::query()->where('warehouse_id', $entry->id)->where('quantity', '<>', 0)->exists(), 422, 'Empty the warehouse before deactivating it.');
            }
            $before = $entry->getAttributes();
            $entry->fill($data);
            if (! $record) {
                $entry->public_id = (string) Str::uuid();
            }
            $entry->save();
            app(AuditLogger::class)->record('inventory.'.$resource.'.saved', $request, $model, $entry->id, ['before' => $before, 'after' => $entry->getAttributes()]);

            return response()->json(['data' => ['id' => $entry->public_id, ...$entry->only(['code', 'name', 'status', 'address', 'email', 'phone'])]], $record ? 200 : 201);
        });
    }

    public function products(Request $request)
    {
        $query = CatalogItem::query()->where('type', 'product')->orderBy('name');
        if ($search = trim((string) $request->query('search'))) {
            $ids = ItemIdentifier::query()->where('value', $search)->pluck('catalog_item_id');
            $query->where(fn ($q) => $q->whereLike('name', '%'.$search.'%')->orWhereLike('sku', '%'.$search.'%')->orWhereIn('id', $ids));
        }

        return $this->page($query, $request, function ($item) {
            $profile = InventoryItemProfile::query()->where('catalog_item_id', $item->id)->first();

            return ['id' => $item->public_id, ...$item->only(['sku', 'name', 'status']),
                'category_id' => $profile?->category_id ? ItemCategory::query()->find($profile->category_id)?->public_id : null,
                'unit_id' => $profile ? UnitOfMeasure::query()->find($profile->unit_id)?->public_id : null,
                'unit' => $profile ? UnitOfMeasure::query()->find($profile->unit_id)?->code : $item->unit,
                'minimum_quantity' => $profile?->minimum_quantity ?? '0.0000',
                'identifiers' => ItemIdentifier::query()->where('catalog_item_id', $item->id)->get(['type', 'value'])];
        });
    }

    public function saveProduct(Request $request, string $product)
    {
        return DB::transaction(function () use ($request, $product) {
            $this->service->lock($request);
            $item = CatalogItem::query()->where('public_id', $product)->where('type', 'product')->firstOrFail();
            $data = $request->validate([
                'unit_id' => ['required', 'uuid'], 'category_id' => ['nullable', 'uuid'],
                'minimum_quantity' => ['required', 'numeric', 'decimal:0,4', 'between:0,999999999'],
                'identifiers' => ['present', 'array', 'max:20'], 'identifiers.*.type' => ['required', Rule::in(['barcode', 'qr'])],
                'identifiers.*.value' => ['required', 'string', 'max:255', 'distinct', Rule::unique('item_identifiers', 'value')->where('tenant_id', $request->user()->tenant_id)->whereNot('catalog_item_id', $item->id)],
            ]);
            $unit = $this->service->reference(UnitOfMeasure::class, $data['unit_id'], 'unit_id');
            $category = empty($data['category_id']) ? null : $this->service->reference(ItemCategory::class, $data['category_id'], 'category_id');
            $old = InventoryItemProfile::query()->where('catalog_item_id', $item->id)->first();
            abort_if($old && $old->unit_id !== $unit->id && InventoryLine::query()->where('catalog_item_id', $item->id)->exists(), 422, 'The stock unit cannot change after a document uses this product.');
            InventoryItemProfile::query()->updateOrCreate(['catalog_item_id' => $item->id], ['unit_id' => $unit->id, 'category_id' => $category?->id, 'minimum_quantity' => $data['minimum_quantity']]);
            $item->update(['unit' => $unit->code]);
            ItemIdentifier::query()->where('catalog_item_id', $item->id)->delete();
            foreach ($data['identifiers'] as $identifier) {
                ItemIdentifier::query()->create(['catalog_item_id' => $item->id, 'type' => $identifier['type'], 'value' => $identifier['value']]);
            }
            app(AuditLogger::class)->record('inventory.product.configured', $request, CatalogItem::class, $item->id, $data);

            return response()->json(['data' => ['id' => $item->public_id]]);
        });
    }

    public function balances(Request $request)
    {
        $tenant = $request->user()->tenant_id;
        // Include configured products with no movements so zero-stock warnings are visible.
        $query = DB::table('inventory_item_profiles as p')->join('catalog_items as i', 'i.id', '=', 'p.catalog_item_id')
            ->join('units_of_measure as u', 'u.id', '=', 'p.unit_id')->crossJoin('warehouses as w')
            ->leftJoin('stock_balances as b', fn ($join) => $join->on('b.catalog_item_id', '=', 'i.id')->on('b.warehouse_id', '=', 'w.id')->where('b.tenant_id', $tenant))
            ->where('p.tenant_id', $tenant)->where('i.tenant_id', $tenant)->where('w.tenant_id', $tenant)->where('w.status', 'active')
            ->selectRaw('i.public_id as catalog_item_id, i.name, i.sku, u.code as unit, w.public_id as warehouse_id, w.name as warehouse_name, p.minimum_quantity, COALESCE(b.quantity, 0) as quantity')
            ->orderBy('w.name')->orderBy('i.name');
        if ($request->filled('warehouse_id')) {
            $query->where('w.public_id', $request->query('warehouse_id'));
        }
        if ($request->boolean('low_stock')) {
            $query->whereRaw('COALESCE(b.quantity, 0) < p.minimum_quantity');
        }
        if ($search = trim((string) $request->query('search'))) {
            $query->where(fn ($q) => $q->whereLike('i.name', '%'.$search.'%')->orWhereLike('i.sku', '%'.$search.'%'));
        }

        return $this->page($query, $request, fn ($row) => [...(array) $row,
            'quantity' => (string) BigDecimal::of((string) $row->quantity)->toScale(4),
            'minimum_quantity' => (string) BigDecimal::of((string) $row->minimum_quantity)->toScale(4),
        ]);
    }

    public function movements(Request $request)
    {
        $query = StockMovement::query()->orderByDesc('id');
        if ($request->filled('warehouse_id')) {
            $query->whereIn('warehouse_id', Warehouse::query()->where('public_id', $request->query('warehouse_id'))->select('id'));
        }
        if ($request->filled('catalog_item_id')) {
            $query->whereIn('catalog_item_id', CatalogItem::query()->where('public_id', $request->query('catalog_item_id'))->select('id'));
        }

        return $this->page($query, $request, function ($row) {
            $doc = InventoryDocument::query()->findOrFail($row->document_id);

            return ['id' => $row->public_id, ...$row->only(['quantity_delta', 'quantity_after', 'reason', 'created_at']),
                'warehouse_name' => Warehouse::query()->findOrFail($row->warehouse_id)->name,
                'name' => CatalogItem::query()->findOrFail($row->catalog_item_id)->name,
                'document_id' => $doc->public_id, 'number' => $doc->number];
        });
    }

    public function documents(Request $request)
    {
        $query = InventoryDocument::query()->latest('id');
        if ($request->filled('kind')) {
            $query->where('kind', $request->query('kind'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }
        if ($request->filled('search')) {
            $query->whereLike('number', '%'.$request->query('search').'%');
        }

        return InventoryDocumentResource::collection($query->paginate(20));
    }

    public function show(string $document)
    {
        return new InventoryDocumentResource($this->service->find($document));
    }

    public function store(InventoryDocumentRequest $request)
    {
        $data = $request->validated();
        $this->authorizeKind($request, $data['kind']);

        return (new InventoryDocumentResource($this->service->create($request, $data)))->response()->setStatusCode(201);
    }

    private function authorizeKind(Request $request, string $kind): void
    {
        abort_unless($request->user()->hasPermission(in_array($kind, ['request', 'order', 'receipt']) ? 'purchasing.manage' : 'inventory.manage'), 403);
    }

    public function transition(Request $request, string $document)
    {
        $doc = $this->service->find($document);
        $this->authorizeKind($request, $doc->kind);
        $data = $request->validate(['status' => ['required', 'string'], 'version' => ['required', 'integer', 'min:1']]);
        if (in_array($data['status'], ['approved', 'rejected'])) {
            abort_unless($request->user()->hasPermission('purchasing.approve'), 403);
        }

        return new InventoryDocumentResource($this->service->transition($request, $document, $data['status'], $data['version']));
    }

    public function convert(InventoryDocumentRequest $request, string $document)
    {
        abort_unless($request->user()->hasPermission('purchasing.manage'), 403);
        $data = $request->validated();
        abort_unless($data['kind'] === 'order', 422, 'Conversion creates a purchase order.');

        return (new InventoryDocumentResource($this->service->convert($request, $document, $data)))->response()->setStatusCode(200);
    }
}
