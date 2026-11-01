<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class InventoryDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'idempotency_key' => ['required', 'uuid'],
            'kind' => ['required', Rule::in(['adjustment', 'stocktake', 'transfer', 'request', 'order', 'receipt'])],
            'warehouse_id' => ['nullable', 'uuid', 'required_if:kind,adjustment,stocktake,transfer,receipt'],
            'destination_id' => ['nullable', 'uuid', 'required_if:kind,transfer', 'different:warehouse_id'],
            'supplier_id' => ['nullable', 'uuid', 'required_if:kind,order'],
            'source_id' => ['nullable', 'uuid', 'required_if:kind,receipt'],
            'currency_code' => ['nullable', 'required_if:kind,order', Rule::exists('currencies', 'code')->where('is_active', true)],
            'document_date' => ['required', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:5000', 'required_if:kind,adjustment'],
            'lines' => ['required', 'array', 'min:1', 'max:100'],
            'lines.*.catalog_item_id' => ['required', 'uuid', 'distinct'],
            'lines.*.quantity' => ['required', 'numeric', 'decimal:0,4', 'between:-999999999,999999999'],
            'lines.*.unit_price' => ['nullable', 'numeric', 'decimal:0,4', 'between:0,999999999'],
            'lines.*.discount_percent' => ['nullable', 'numeric', 'decimal:0,4', 'between:0,100'],
            'lines.*.tax_percent' => ['nullable', 'numeric', 'decimal:0,4', 'between:0,100'],
        ];
    }
}
