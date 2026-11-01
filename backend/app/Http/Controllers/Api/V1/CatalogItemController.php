<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Application\Audit\AuditLogger;
use App\Application\Inventory\InventoryService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\CatalogItemRequest;
use App\Http\Resources\Api\V1\CatalogItemResource;
use App\Models\CatalogItem;
use App\Models\InventoryItemProfile;
use App\Models\InventoryLine;
use App\Models\StockBalance;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class CatalogItemController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = CatalogItem::query()->latest();

        if ($search = trim((string) $request->query('search', ''))) {
            $query->where(function ($builder) use ($search): void {
                $builder
                    ->whereLike('name', "%{$search}%")
                    ->orWhereLike('sku', "%{$search}%");
            });
        }

        if ($type = $request->query('type')) {
            $query->where('type', $type);
        }

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        return CatalogItemResource::collection(
            $query->paginate(
                max(1, min((int) $request->query('per_page', 20), 100))
            )
        );
    }

    public function store(
        CatalogItemRequest $request,
        AuditLogger $audit
    ): CatalogItemResource {
        abort_unless(
            $request->user()->hasPermission('catalog.create'),
            403
        );

        $item = CatalogItem::query()->create([
            'public_id' => (string) Str::uuid(),
            ...$request->validated(),
        ]);

        $audit->record(
            'catalog.item.created',
            $request,
            CatalogItem::class,
            $item->id
        );

        return new CatalogItemResource($item);
    }

    public function show(string $catalogItem): CatalogItemResource
    {
        return new CatalogItemResource(
            $this->findItem($catalogItem)
        );
    }

    public function update(
        CatalogItemRequest $request,
        string $catalogItem,
        AuditLogger $audit
    ): CatalogItemResource {
        abort_unless(
            $request->user()->hasPermission('catalog.update'),
            403
        );

        return DB::transaction(function () use ($request, $catalogItem, $audit) {
            app(InventoryService::class)->lock($request);
            $item = $this->findItem($catalogItem);
            $data = $request->validated();
            if (InventoryItemProfile::query()->where('catalog_item_id', $item->id)->exists()) {
                abort_unless($data['type'] === 'product' && ($data['unit'] ?? null) === $item->unit, 422, 'Manage stock units in Inventory. A configured stock product cannot become a service.');
            }
            abort_if($data['status'] === 'inactive' && StockBalance::query()->where('catalog_item_id', $item->id)->where('quantity', '<>', 0)->exists(), 422, 'Clear remaining stock before deactivating this product.');
            $item->update($data);
            $audit->record('catalog.item.updated', $request, CatalogItem::class, $item->id);

            return new CatalogItemResource($item);
        });
    }

    public function destroy(
        Request $request,
        string $catalogItem,
        AuditLogger $audit
    ): Response {
        abort_unless(
            $request->user()->hasPermission('catalog.delete'),
            403
        );

        return DB::transaction(function () use ($request, $catalogItem, $audit) {
            app(InventoryService::class)->lock($request);
            $item = $this->findItem($catalogItem);
            abort_if(InventoryItemProfile::query()->where('catalog_item_id', $item->id)->exists() || InventoryLine::query()->where('catalog_item_id', $item->id)->exists(), 422, 'Inventory products cannot be deleted. Deactivate them after clearing stock.');
            $audit->record('catalog.item.deleted', $request, CatalogItem::class, $item->id);
            $item->delete();

            return response()->noContent();
        });
    }

    private function findItem(string $publicId): CatalogItem
    {
        return CatalogItem::query()
            ->where('public_id', $publicId)
            ->firstOrFail();
    }
}
