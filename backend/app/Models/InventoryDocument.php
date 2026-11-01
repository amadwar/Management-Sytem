<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

final class InventoryDocument extends Model
{
    use BelongsToTenant;

    protected $table = 'inventory_documents';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['supplier_snapshot' => 'array', 'total' => 'decimal:4', 'version' => 'integer'];
    }
}
