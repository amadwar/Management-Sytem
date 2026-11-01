<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

final class StockBalance extends Model
{
    use BelongsToTenant;

    protected $table = 'stock_balances';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:4', 'version' => 'integer'];
    }
}
