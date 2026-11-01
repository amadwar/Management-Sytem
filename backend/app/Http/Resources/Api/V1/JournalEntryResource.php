<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class JournalEntryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            ...$this->only(['number', 'kind', 'status', 'entry_date', 'currency_code', 'currency_precision', 'description', 'reference', 'posted_at']),
            'reversal_id' => $this->reversal?->public_id,
            'is_reversal' => $this->reversal_of_id !== null,
            'lines' => $this->lines->map(fn ($line) => [
                'id' => $line->public_id, 'account_id' => $line->account->public_id,
                'account_code' => $line->account->code, 'account_name' => $line->account->name,
                'is_cash' => $line->account->is_cash,
                ...$line->only(['debit', 'credit', 'reconciled_at', 'statement_reference']),
            ]),
        ];
    }
}
