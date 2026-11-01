<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

final class InventoryItemProfile extends Model
{
    use BelongsToTenant;

    protected $table = 'inventory_item_profiles';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['minimum_quantity' => 'decimal:4'];
    }
}
