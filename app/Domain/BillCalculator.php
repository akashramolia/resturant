<?php

declare(strict_types=1);

namespace App\Domain;

use App\Support\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Restaurant bill maths. All values are BigDecimal / strings, never float.
 *
 * Rules (v1):
 * - Line amount = price x quantity, rounded to 2 decimals.
 * - Bill discount (percent or amount) is shared across lines in proportion to their amount; the last line takes the remainder.
 * - A coupon (v2) comes after the bill discount: percent of (item total - bill discount), capped at max_discount, or a flat
 *   amount, never more than what is left. The bill discount and the coupon together make the discount spread across lines,
 *   so GST is charged on the reduced value.
 * - Prices exclusive of GST: taxable = net line, tax = taxable x rate. Inclusive: taxable = net x 100 / (100 + rate).
 * - Tax per line, split CGST = half (rounded half up), SGST = the rest. Restaurant sales are intra-state.
 * - Service charge = percent of the taxable value of the food, taxed at the restaurant's default GST rate.
 * - Grand total rounded to the nearest rupee; the difference is the round off.
 */
final class BillCalculator
{
    /**
     * @param  list<array{price: string|int|float, quantity: string|int|float, gst_rate: string|int|float}>  $lines
     * @param  array{type: string, value: string|int|float, max_discount?: string|int|float|null}|null  $coupon
     * @return array{item_total: string, discount_amount: string, coupon_discount: string, service_charge: string, taxable_value: string, cgst: string, sgst: string, round_off: string, grand_total: string, tax_breakup: list<array{rate: string, taxable: string, cgst: string, sgst: string}>}
     */
    public function calculate(
        array $lines,
        bool $pricesIncludeGst = false,
        ?string $discountType = null,
        string|int|float $discountValue = 0,
        string|int|float $serviceChargePercent = 0,
        string|int|float $serviceGstRate = 5,
        ?array $coupon = null,
    ): array {
        $hundred = BigDecimal::of(100);
        $amounts = [];
        $itemTotal = BigDecimal::zero();
        foreach ($lines as $l) {
            $a = Money::round2(Money::of($l['price'])->multipliedBy(Money::of($l['quantity'])));
            $amounts[] = $a;
            $itemTotal = $itemTotal->plus($a);
        }

        $dv = Money::of($discountValue);
        if ($dv->isNegative()) {
            throw new DomainException('Discount cannot be negative.', 'INVALID_DISCOUNT');
        }
        $discount = match ($discountType) {
            'percent' => $dv->isGreaterThan($hundred)
                ? throw new DomainException('Discount cannot be more than 100%.', 'INVALID_DISCOUNT')
                : Money::round2($itemTotal->multipliedBy($dv)->dividedBy($hundred, 6, RoundingMode::HalfUp)),
            'amount' => Money::round2(BigDecimal::min($dv, $itemTotal)),
            default => BigDecimal::zero(),
        };

        $couponDiscount = $coupon === null ? BigDecimal::zero() : $this->couponDiscount($coupon, $itemTotal->minus($discount));
        $discount = $discount->plus($couponDiscount);

        /** @var array<string, array{taxable: BigDecimal, cgst: BigDecimal, sgst: BigDecimal}> $byRate */
        $byRate = [];
        $taxableFood = BigDecimal::zero();
        $allocated = BigDecimal::zero();
        $n = count($lines);
        foreach ($lines as $i => $l) {
            $amount = $amounts[$i];
            if ($i === $n - 1) {
                $lineDisc = $discount->minus($allocated);
            } else {
                $lineDisc = $itemTotal->isZero() ? BigDecimal::zero()
                    : Money::round2($amount->multipliedBy($discount)->dividedBy($itemTotal, 6, RoundingMode::HalfUp));
                $allocated = $allocated->plus($lineDisc);
            }
            $net = $amount->minus($lineDisc);
            $rate = Money::of($l['gst_rate']);
            if ($pricesIncludeGst) {
                $taxable = Money::round2($net->multipliedBy($hundred)->dividedBy($hundred->plus($rate), 6, RoundingMode::HalfUp));
                $tax = $net->minus($taxable);
            } else {
                $taxable = $net;
                $tax = Money::round2($taxable->multipliedBy($rate)->dividedBy($hundred, 6, RoundingMode::HalfUp));
            }
            $this->add($byRate, $rate, $taxable, $tax);
            $taxableFood = $taxableFood->plus($taxable);
        }

        $service = Money::round2($taxableFood->multipliedBy(Money::of($serviceChargePercent))->dividedBy($hundred, 6, RoundingMode::HalfUp));
        if ($service->isPositive()) {
            $sRate = Money::of($serviceGstRate);
            $this->add($byRate, $sRate, $service, Money::round2($service->multipliedBy($sRate)->dividedBy($hundred, 6, RoundingMode::HalfUp)));
        }

        $taxableValue = BigDecimal::zero();
        $cgst = BigDecimal::zero();
        $sgst = BigDecimal::zero();
        $breakup = [];
        ksort($byRate, SORT_NUMERIC);
        foreach ($byRate as $rate => $v) {
            $taxableValue = $taxableValue->plus($v['taxable']);
            $cgst = $cgst->plus($v['cgst']);
            $sgst = $sgst->plus($v['sgst']);
            $breakup[] = ['rate' => (string) $rate, 'taxable' => (string) $v['taxable'], 'cgst' => (string) $v['cgst'], 'sgst' => (string) $v['sgst']];
        }

        $total = $taxableValue->plus($cgst)->plus($sgst);
        $grand = $total->toScale(0, RoundingMode::HalfUp)->toScale(2);

        return [
            'item_total' => (string) Money::round2($itemTotal),
            'discount_amount' => (string) Money::round2($discount),
            'coupon_discount' => (string) Money::round2($couponDiscount),
            'service_charge' => (string) $service,
            'taxable_value' => (string) Money::round2($taxableValue),
            'cgst' => (string) Money::round2($cgst),
            'sgst' => (string) Money::round2($sgst),
            'round_off' => (string) Money::round2($grand->minus($total)),
            'grand_total' => (string) $grand,
            'tax_breakup' => $breakup,
        ];
    }

    /** @param  array{type: string, value: string|int|float, max_discount?: string|int|float|null}  $coupon */
    private function couponDiscount(array $coupon, BigDecimal $base): BigDecimal
    {
        $value = Money::of($coupon['value']);
        if ($value->isNegative() || ! $base->isPositive()) {
            return BigDecimal::zero();
        }
        if ($coupon['type'] === 'percent') {
            if ($value->isGreaterThan(100)) {
                throw new DomainException('A coupon cannot be more than 100%.', 'INVALID_COUPON');
            }
            $amount = Money::round2($base->multipliedBy($value)->dividedBy(100, 6, RoundingMode::HalfUp));
            $cap = $coupon['max_discount'] ?? null;
            if ($cap !== null && $cap !== '') {
                $amount = BigDecimal::min($amount, Money::of($cap));
            }
        } else {
            $amount = Money::round2($value);
        }

        return Money::round2(BigDecimal::min($amount, $base));
    }

    /** @param  array<string, array{taxable: BigDecimal, cgst: BigDecimal, sgst: BigDecimal}>  $byRate */
    private function add(array &$byRate, BigDecimal $rate, BigDecimal $taxable, BigDecimal $tax): void
    {
        $key = (string) Money::round2($rate);
        $c = Money::round2($tax->dividedBy(2, 6, RoundingMode::HalfUp));
        $s = $tax->minus($c);
        $cur = $byRate[$key] ?? ['taxable' => BigDecimal::zero(), 'cgst' => BigDecimal::zero(), 'sgst' => BigDecimal::zero()];
        $byRate[$key] = ['taxable' => $cur['taxable']->plus($taxable), 'cgst' => $cur['cgst']->plus($c), 'sgst' => $cur['sgst']->plus($s)];
    }
}
