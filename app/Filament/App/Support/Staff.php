<?php

declare(strict_types=1);

namespace App\Filament\App\Support;

use App\Models\Restaurant;
use App\Models\User;
use App\Support\CurrentRestaurant;
use App\Support\Features;

/** Who is signed in to the restaurant panel. */
final class Staff
{
    public static function user(): ?User
    {
        $u = auth()->user();

        return $u instanceof User ? $u : null;
    }

    /** The outlet being worked in: the user's own restaurant, or the chain outlet they switched to. */
    public static function restaurant(): Restaurant
    {
        return Restaurant::query()->findOrFail(self::restaurantId());
    }

    public static function restaurantId(): ?int
    {
        return app(CurrentRestaurant::class)->id();
    }

    public static function canManage(): bool
    {
        return self::user()?->canManage() === true;
    }

    public static function canBill(): bool
    {
        return self::user()?->canBill() === true;
    }

    public static function canTakeOrders(): bool
    {
        return self::user()?->canTakeOrders() === true;
    }

    public static function canUseKitchen(): bool
    {
        return self::user()?->canUseKitchen() === true;
    }

    /** Is any of these features switched on by the platform admin for this outlet? */
    public static function feature(string ...$keys): bool
    {
        return Features::current(...$keys);
    }
}
