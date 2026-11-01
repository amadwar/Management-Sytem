<?php

namespace App\Http\Requests\Api\V1;

use App\Domain\Sales\DocumentKind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SalesDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->hasPermission($this->isMethod('POST') ? 'sales.create' : 'sales.update');
    }

    public function rules(): array
    {
        $tenant = $this->user()->tenant_id;

        return [
            'kind' => ['required', Rule::enum(DocumentKind::class)],
            'version' => [$this->isMethod('POST') ? 'nullable' : 'required', 'integer', 'min:1'],
            'customer_id' => ['required', 'uuid', Rule::exists('crm_customers', 'public_id')->where('tenant_id', $tenant)],
            'currency_code' => ['required', 'string', Rule::exists('currencies', 'code')->where('is_active', true)],
            'issue_date' => ['required', 'date_format:Y-m-d'],
            'due_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:issue_date'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'lines' => ['required', 'array', 'min:1', 'max:100'],
            'lines.*' => ['required', 'array:catalog_item_id,description,quantity,unit,unit_price,discount_percent,tax_percent'],
            'lines.*.catalog_item_id' => ['nullable', 'uuid', Rule::exists('catalog_items', 'public_id')->where('tenant_id', $tenant)->where('status', 'active')->where('currency_code', $this->input('currency_code'))],
            'lines.*.description' => ['required', 'string', 'max:500'],
            'lines.*.unit' => ['nullable', 'string', 'max:50'],
            'lines.*.quantity' => ['required', 'numeric', 'decimal:0,4', 'gt:0', 'max:1000000'],
            'lines.*.unit_price' => ['required', 'numeric', 'decimal:0,4', 'min:0', 'max:1000000000'],
            'lines.*.discount_percent' => ['required', 'numeric', 'decimal:0,2', 'between:0,100'],
            'lines.*.tax_percent' => ['required', 'numeric', 'decimal:0,2', 'between:0,100'],
        ];
    }
}
