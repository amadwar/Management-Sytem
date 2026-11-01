<?php

namespace App\Domain\Sales;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

final class DocumentTotals
{
    // Round each line in the currency's minor unit, then sum. Never calculate money with floats.
    public function calculate(array $lines, int $precision): array
    {
        $totals = array_fill_keys(['subtotal', 'discount_total', 'tax_total', 'total'], BigDecimal::of(0));
        $result = [];
        foreach ($lines as $line) {
            $base = BigDecimal::of((string) $line['quantity'])->multipliedBy((string) $line['unit_price'])->toScale($precision, RoundingMode::HalfUp);
            $discount = $base->multipliedBy((string) ($line['discount_percent'] ?? 0))->dividedBy(100, $precision, RoundingMode::HalfUp);
            $net = $base->minus($discount);
            $tax = $net->multipliedBy((string) ($line['tax_percent'] ?? 0))->dividedBy(100, $precision, RoundingMode::HalfUp);
            $total = $net->plus($tax);
            $result[] = [...$line, 'subtotal' => (string) $base, 'discount' => (string) $discount, 'tax' => (string) $tax, 'total' => (string) $total];
            foreach (['subtotal' => $base, 'discount_total' => $discount, 'tax_total' => $tax, 'total' => $total] as $key => $value) {
                $totals[$key] = $totals[$key]->plus($value);
            }
        }

        return ['lines' => $result, ...array_map(fn ($v) => (string) $v->toScale($precision), $totals)];
    }
}
