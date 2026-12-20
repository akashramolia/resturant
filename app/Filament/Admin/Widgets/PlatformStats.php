<?php

declare(strict_types=1);

namespace App\Filament\Admin\Widgets;

use App\Models\Invoice;
use App\Models\Restaurant;
use App\Models\User;
use App\Support\Money;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class PlatformStats extends StatsOverviewWidget
{
    protected function getStats(): array
    {
        $today = Invoice::query()->withoutGlobalScope('restaurant')->where('status', Invoice::STATUS_PAID)
            ->whereBetween('invoice_date', [now()->startOfDay(), now()->endOfDay()]);

        return [
            Stat::make('Restaurants', (string) Restaurant::query()->count())
                ->description(Restaurant::query()->where('status', Restaurant::STATUS_ACTIVE)->count().' active'),
            Stat::make('Staff logins', (string) User::query()->whereNotNull('restaurant_id')->count()),
            Stat::make('Bills today', (string) (clone $today)->count()),
            Stat::make('Sales today (all restaurants)', Money::format((string) ((clone $today)->sum('grand_total') ?: '0'))),
        ];
    }
}
