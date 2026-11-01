<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class JournalEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'idempotency_key' => ['required', 'uuid'],
            'kind' => ['required', Rule::in(['journal', 'income', 'expense', 'commission', 'opening'])],
            'entry_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'currency_code' => ['required', Rule::exists('currencies', 'code')->where('is_active', true)],
            'description' => ['required', 'string', 'max:500'],
            'reference' => ['nullable', 'string', 'max:255'],
            'lines' => ['required', 'array', 'min:2', 'max:100'],
            'lines.*.account_id' => ['required', 'uuid', 'distinct'],
            'lines.*.debit' => ['required', 'numeric', 'decimal:0,4', 'between:0,9999999999999'],
            'lines.*.credit' => ['required', 'numeric', 'decimal:0,4', 'between:0,9999999999999'],
        ];
    }
}
