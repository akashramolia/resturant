<?php

declare(strict_types=1);

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/** Money helpers. Never use float for money: values travel as strings and are computed with brick/math. */
final class Money
{
    public static function of(string|int|float|BigDecimal|null $v): BigDecimal
    {
        if ($v instanceof BigDecimal) {
            return $v;
        }
        if ($v === null || $v === '') {
            return BigDecimal::zero();
        }

        return BigDecimal::of(is_float($v) ? (string) $v : $v);
    }

    public static function round2(BigDecimal $v): BigDecimal
    {
        return $v->toScale(2, RoundingMode::HalfUp);
    }

    public static function str(string|int|float|BigDecimal|null $v): string
    {
        return (string) self::round2(self::of($v));
    }

    public static function format(string|int|float|BigDecimal|null $v): string
    {
        $s = self::str($v);
        $neg = str_starts_with($s, '-');
        $s = ltrim($s, '-');
        [$int, $dec] = explode('.', $s);
        // Indian grouping: last 3 digits, then groups of 2.
        if (strlen($int) > 3) {
            $last3 = substr($int, -3);
            $rest = substr($int, 0, -3);
            $rest = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest);
            $int = $rest.','.$last3;
        }

        return ($neg ? '-' : '').'₹'.$int.'.'.$dec;
    }
}
