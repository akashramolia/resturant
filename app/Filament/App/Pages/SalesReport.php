<?php

declare(strict_types=1);

namespace App\Filament\App\Pages;

use App\Domain\Reports;
use App\Filament\App\Support\Staff;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Url;
use Throwable;
use UnitEnum;

/** Daily / date-range sales, item-wise sales, GST summary and payment modes. */
class SalesReport extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static string|UnitEnum|null $navigationGroup = 'Reports';

    protected static ?string $navigationLabel = 'Sales report';

    protected static ?string $title = 'Sales report';

    protected static ?string $slug = 'reports';

    protected string $view = 'filament.app.pages.sales-report';

    #[Url]
    public ?string $from = null;

    #[Url]
    public ?string $to = null;

    public static function canAccess(): bool
    {
        return Staff::canBill() && Staff::feature('reports');
    }

    public function mount(): void
    {
        $this->from ??= now()->toDateString();
        $this->to ??= $this->from;
    }

    public function setRange(string $range): void
    {
        $today = CarbonImmutable::today();
        [$f, $t] = match ($range) {
            'yesterday' => [$today->subDay(), $today->subDay()],
            'week' => [$today->startOfWeek(), $today],
            'month' => [$today->startOfMonth(), $today],
            default => [$today, $today],
        };
        $this->from = $f->toDateString();
        $this->to = $t->toDateString();
    }

    /** @return array<string, mixed> */
    public function getReport(): array
    {
        try {
            $from = CarbonImmutable::parse((string) $this->from);
            $to = CarbonImmutable::parse((string) $this->to);
        } catch (Throwable) {
            $from = $to = CarbonImmutable::today();
        }
        if ($to->lessThan($from)) {
            $to = $from;
        }

        return app(Reports::class)->summary($from, $to);
    }
}
