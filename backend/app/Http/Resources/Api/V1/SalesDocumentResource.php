<?php

namespace App\Http\Resources\Api\V1;

use App\Domain\Sales\DocumentKind;
use App\Models\CrmCustomer;
use App\Models\SalesDocument;
use Brick\Math\BigDecimal;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class SalesDocumentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $paid = BigDecimal::of(0);
        foreach ($this->payments as $payment) {
            if (! $payment->voided_at) {
                $paid = $paid->plus($payment->amount);
            }
        }

        return [
            'id' => $this->public_id, 'number' => $this->number, 'kind' => $this->kind, 'status' => $this->status,
            'customer' => $this->customer_snapshot, 'seller' => $this->seller_snapshot,
            'customer_id' => CrmCustomer::query()->find($this->customer_id)?->public_id,
            'source_id' => $this->source_id ? SalesDocument::query()->find($this->source_id)?->public_id : null,
            'currency_code' => $this->currency_code, 'currency_precision' => $this->currency_precision,
            'issue_date' => $this->issue_date, 'due_date' => $this->due_date, 'notes' => $this->notes,
            'lines' => $this->lines, 'subtotal' => $this->subtotal, 'discount_total' => $this->discount_total,
            'tax_total' => $this->tax_total, 'total' => $this->total, 'paid_total' => (string) $paid,
            'balance' => (string) BigDecimal::of($this->total)->minus($paid), 'version' => $this->version,
            'transitions' => DocumentKind::from($this->kind)->transitions($this->status),
            'payments' => $this->payments->map(fn ($p) => ['id' => $p->public_id, 'amount' => $p->amount, 'paid_at' => $p->paid_at, 'method' => $p->method, 'reference' => $p->reference, 'voided' => $p->voided_at !== null, 'void_date' => $p->void_date, 'void_reason' => $p->void_reason]),
            'can_void_payments' => $request->user()->hasPermission('sales.payments.void'),
            'events' => $this->whenLoaded('events', fn () => $this->events->map(fn ($e) => ['action' => $e->action, 'details' => $e->details, 'created_at' => $e->created_at?->toISOString()])),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
