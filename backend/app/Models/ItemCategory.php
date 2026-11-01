<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

final class ItemCategory extends Model
{
    use BelongsToTenant;

    protected $table = 'item_categories';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [];
    }
}
