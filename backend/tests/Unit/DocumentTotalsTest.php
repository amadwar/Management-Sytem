<?php

use App\Domain\Sales\DocumentTotals;

it('rounds decimal money per line with discount before tax', function () {
    $result = (new DocumentTotals)->calculate([
        ['quantity' => '3', 'unit_price' => '0.335', 'discount_percent' => 0, 'tax_percent' => 0],
        ['quantity' => '2.5', 'unit_price' => '100', 'discount_percent' => '10', 'tax_percent' => '19'],
    ], 2);
    expect($result['subtotal'])->toBe('251.01')->and($result['discount_total'])->toBe('25.00')->and($result['tax_total'])->toBe('42.75')->and($result['total'])->toBe('268.76');
});
it('supports zero and three decimal currencies', function () {
    $line = [['quantity' => '1', 'unit_price' => '1.2345', 'discount_percent' => 0, 'tax_percent' => 0]];
    expect((new DocumentTotals)->calculate($line, 0)['total'])->toBe('1');
    expect((new DocumentTotals)->calculate($line, 3)['total'])->toBe('1.235');
});
