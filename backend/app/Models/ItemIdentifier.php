<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

final class ItemIdentifier extends Model
{
    use BelongsToTenant;

    protected $table = 'item_identifiers';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [];
    }
}
