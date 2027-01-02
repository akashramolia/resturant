<?php

declare(strict_types=1);

namespace App\Filament\App\Pages;

use App\Domain\InventoryService;
use App\Filament\App\Support\Staff;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Url;
use Throwable;
use UnitEnum;

/** Day-end stock: opening, received, used in sales, wasted, counted difference and closing for each raw material. */
class StockReport extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static string|UnitEnum|null $navigationGroup = 'Inventory';

    protected static ?string $navigationLabel = 'Stock report';

    protected static ?string $title = 'Stock report';

    protected static ?string $slug = 'stock-report';

    protected static ?int $navigationSort = 5;

    protected string $view = 'filament.app.pages.stock-report';

    #[Url]
    public ?string $from = null;

    #[Url]
    public ?string $to = null;

    public static function canAccess(): bool
    {
        return Staff::canManage() && Staff::feature('inventory');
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

        return app(InventoryService::class)->report($from, $to);
    }
}
