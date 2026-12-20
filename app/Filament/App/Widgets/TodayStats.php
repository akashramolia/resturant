<?php

declare(strict_types=1);

namespace App\Filament\App\Widgets;

use App\Domain\Reports;
use App\Filament\App\Support\Staff;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class TodayStats extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected ?string $pollingInterval = '60s';

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return Staff::canBill();
    }

    protected function getStats(): array
    {
        $s = app(Reports::class)->summary(CarbonImmutable::today(), CarbonImmutable::today());
        $modes = collect($s['payment_modes'])->map(fn (array $m): string => strtoupper($m['mode']).' '.Money::format($m['amount']))->implode(' · ');

        return [
            Stat::make('Sales today', Money::format($s['net_sales']))->description($modes ?: 'No bills yet')->color('success'),
            Stat::make('Bills today', (string) $s['bills'])->description('Average '.Money::format($s['average_bill'])),
            Stat::make('Open orders', (string) $s['open_orders'])->color($s['open_orders'] > 0 ? 'warning' : 'gray'),
            Stat::make('GST collected today', Money::format($s['total_tax'])),
        ];
    }
}
