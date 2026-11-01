<?php

namespace App\Domain\Sales;

enum DocumentKind: string
{
    case Quote = 'quote';
    case Order = 'order';
    case Invoice = 'invoice';

    public function prefix(): string
    {
        return match ($this) {
            self::Quote => 'QUO', self::Order => 'ORD', self::Invoice => 'INV'
        };
    }

    public function transitions(string $status): array
    {
        return match ($this) {
            self::Quote => match ($status) {
                'draft' => ['sent', 'cancelled'], 'sent' => ['accepted', 'rejected', 'cancelled'], default => []
            },
            self::Order => match ($status) {
                'draft' => ['confirmed', 'cancelled'], 'confirmed' => ['fulfilled', 'cancelled'], default => []
            },
            self::Invoice => match ($status) {
                'draft' => ['issued', 'cancelled'], 'issued' => ['cancelled'], default => []
            },
        };
    }
}
