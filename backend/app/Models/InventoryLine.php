<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

final class InventoryLine extends Model
{
    use BelongsToTenant;

    protected $table = 'inventory_lines';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:4', 'unit_price' => 'decimal:4', 'discount_percent' => 'decimal:4', 'tax_percent' => 'decimal:4', 'total' => 'decimal:4', 'received_quantity' => 'decimal:4', 'stock_version' => 'integer'];
    }
}
