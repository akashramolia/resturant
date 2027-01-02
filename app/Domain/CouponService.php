<?php

declare(strict_types=1);

namespace App\Domain;

use App\Models\Coupon;
use App\Support\CurrentRestaurant;
use App\Support\Money;
use Brick\Math\BigDecimal;
use Carbon\CarbonInterface;

/** Finds a coupon by code and checks that it can be used on a bill. The discount maths is in BillCalculator. */
final class CouponService
{
    /** Returns null when no code was given. Throws when the code cannot be used. */
    public function resolve(?string $code, BigDecimal $itemTotal, ?CarbonInterface $date = null): ?Coupon
    {
        $code = Coupon::normalise($code);
        if ($code === '') {
            return null;
        }
        if (app(CurrentRestaurant::class)->get()?->hasFeature('coupons') === false) {
            throw new DomainException('Coupons are switched off for this restaurant.', 'COUPON_FEATURE_OFF');
        }
        $coupon = Coupon::query()->where('code', $code)->first();
        if (! $coupon) {
            throw new DomainException('Coupon '.$code.' does not exist.', 'COUPON_NOT_FOUND');
        }
        $this->check($coupon, $itemTotal, $date ?? now());

        return $coupon;
    }

    public function check(Coupon $coupon, BigDecimal $itemTotal, CarbonInterface $date): void
    {
        if (! $coupon->is_active) {
            throw new DomainException('Coupon '.$coupon->code.' is switched off.', 'COUPON_INACTIVE');
        }
        if ($coupon->valid_from !== null && $coupon->valid_from->toDateString() > $date->toDateString()) {
            throw new DomainException('Coupon '.$coupon->code.' starts on '.$coupon->valid_from->format('d M Y').'.', 'COUPON_NOT_STARTED');
        }
        if ($coupon->valid_until !== null && $coupon->valid_until->toDateString() < $date->toDateString()) {
            throw new DomainException('Coupon '.$coupon->code.' ended on '.$coupon->valid_until->format('d M Y').'.', 'COUPON_EXPIRED');
        }
        $min = Money::of($coupon->min_bill);
        if ($itemTotal->isLessThan($min)) {
            throw new DomainException('Coupon '.$coupon->code.' needs a bill of at least '.Money::format($min).'.', 'COUPON_MIN_BILL');
        }
        if ($coupon->usage_limit !== null && $coupon->timesUsed() >= $coupon->usage_limit) {
            throw new DomainException('Coupon '.$coupon->code.' has been used up.', 'COUPON_USED_UP');
        }
    }

    /** @return array{type: string, value: string, max_discount: string|null} */
    public static function terms(Coupon $coupon): array
    {
        return [
            'type' => $coupon->type,
            'value' => Money::str($coupon->value),
            'max_discount' => $coupon->max_discount !== null ? Money::str($coupon->max_discount) : null,
        ];
    }
}
