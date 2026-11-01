<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

final class StockMovement extends Model
{
    use BelongsToTenant;

    protected $table = 'stock_movements';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['quantity_delta' => 'decimal:4', 'quantity_after' => 'decimal:4'];
    }
}
