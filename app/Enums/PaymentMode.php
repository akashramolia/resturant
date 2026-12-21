<?php

declare(strict_types=1);

namespace App\Enums;

enum PaymentMode: string
{
    case Cash = 'cash';
    case Upi = 'upi';
    case Card = 'card';
    case Other = 'other';
    case Loyalty = 'loyalty'; // paid from the customer's loyalty points

    public function label(): string
    {
        return match ($this) {
            self::Upi => 'UPI',
            self::Loyalty => 'Loyalty points',
            default => ucfirst($this->value),
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        $out = [];
        foreach (self::cases() as $c) {
            $out[$c->value] = $c->label();
        }

        return $out;
    }
}
