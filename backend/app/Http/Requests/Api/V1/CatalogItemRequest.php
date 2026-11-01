<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Models\CatalogItem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class CatalogItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'type' => [
                'required',
                Rule::in([
                    'product',
                    'service',
                ]),
            ],

            'sku' => [
                'nullable',
                'string',
                'max:100',
                Rule::unique('catalog_items', 'sku')->where('tenant_id', $this->user()->tenant_id)
                    ->ignore(CatalogItem::query()->where('public_id', $this->route('catalog_item'))->value('id')),
            ],

            'name' => [
                'required',
                'string',
                'max:255',
            ],

            'description' => [
                'nullable',
                'string',
            ],

            'price' => [
                'required',
                'numeric',
                'min:0',
                'max:99999999999999',
                'decimal:0,4',
            ],

            'currency_code' => [
                'required',
                'string',
                'size:3',
                'exists:currencies,code',
            ],

            'unit' => [
                'nullable',
                'string',
                'max:50',
            ],

            'status' => [
                'required',
                Rule::in([
                    'active',
                    'inactive',
                ]),
            ],

            'taxable' => [
                'required',
                'boolean',
            ],
        ];
    }
}
