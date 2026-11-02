<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

final class TenantPermissionBlock extends Model
{
    use BelongsToTenant;

    protected $guarded = ['id'];
}
