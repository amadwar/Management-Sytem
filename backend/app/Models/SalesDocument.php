<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class SalesDocument extends Model
{
    use BelongsToTenant;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['customer_snapshot' => 'array', 'seller_snapshot' => 'array', 'lines' => 'array',
            'subtotal' => 'decimal:4', 'discount_total' => 'decimal:4', 'tax_total' => 'decimal:4', 'total' => 'decimal:4'];
    }

    public function payments(): HasMany
    {
        return $this->hasMany(SalesPayment::class, 'document_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(SalesDocumentEvent::class, 'document_id')->orderBy('id');
    }
}
