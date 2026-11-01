<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

final class UnitOfMeasure extends Model
{
    use BelongsToTenant;

    protected $table = 'units_of_measure';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [];
    }
}
