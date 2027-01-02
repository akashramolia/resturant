<?php

declare(strict_types=1);

namespace App\Filament\App\Widgets;

use App\Filament\App\Support\Staff;
use App\Models\Customer;
use App\Models\Feedback;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Last 30 days of guest feedback and repeat customers. Shown on the Feedback page and the dashboard. */
class FeedbackStats extends StatsOverviewWidget
{
    protected static ?int $sort = 3;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return Staff::canManage() && Staff::feature('feedback');
    }

    protected function getStats(): array
    {
        $since = now()->subDays(30);
        $q = Feedback::query()->whereNotNull('submitted_at')->where('submitted_at', '>=', $since);
        $count = (clone $q)->count();
        $avg = $count ? round((float) (clone $q)->avg('overall'), 1) : null;
        $low = (clone $q)->where('overall', '<=', 2)->count();
        $bills = Feedback::query()->where('created_at', '>=', $since)->count();
        $repeat = Customer::query()->where('visits', '>=', 2)->where('last_visit_at', '>=', $since)->count();
        $active = Customer::query()->where('last_visit_at', '>=', $since)->count();

        return [
            Stat::make('Average rating (30 days)', $avg !== null ? number_format($avg, 1).' ★' : 'No feedback yet')
                ->description($count.' of '.$bills.' bills rated')->color('warning'),
            Stat::make('Low ratings (1-2 ★)', (string) $low)->color($low > 0 ? 'danger' : 'gray'),
            Stat::make('Repeat customers (30 days)', (string) $repeat)->description($active.' customers visited'),
        ];
    }
}
