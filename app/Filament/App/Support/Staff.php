<?php

declare(strict_types=1);

namespace App\Filament\App\Support;

use App\Models\Restaurant;
use App\Models\User;

/** Who is signed in to the restaurant panel. */
final class Staff
{
    public static function user(): ?User
    {
        $u = auth()->user();

        return $u instanceof User ? $u : null;
    }

    public static function restaurant(): Restaurant
    {
        return Restaurant::query()->findOrFail(self::user()?->restaurant_id);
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
}
