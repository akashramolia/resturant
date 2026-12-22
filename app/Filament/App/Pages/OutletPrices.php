<?php

declare(strict_types=1);

namespace App\Filament\App\Pages;

use App\Domain\Chain\MenuSync;
use App\Domain\DomainException;
use App\Filament\App\Support\Staff;
use App\Models\MenuItem;
use App\Models\Restaurant;
use App\Support\Money;
use App\Support\Outlets as OutletAccess;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Url;
use UnitEnum;

/** Chain owners: one dish, its price and availability in every outlet. */
class OutletPrices extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCurrencyRupee;

    protected static string|UnitEnum|null $navigationGroup = 'Chain';

    protected static ?string $navigationLabel = 'Prices by outlet';

    protected static ?string $title = 'Prices by outlet';

    protected static ?string $slug = 'outlet-prices';

    protected static ?int $navigationSort = 2;

    protected string $view = 'filament.app.pages.outlet-prices';

    #[Url(as: 'item')]
    public ?int $itemId = null;

    /** @var array<int|string, array{price: string, is_available: bool}> keyed by menu item id */
    public array $rows = [];

    public static function canAccess(): bool
    {
        return Staff::canManage() && app(OutletAccess::class)->isChainUser(Staff::user());
    }

    public function mount(): void
    {
        $this->loadRows();
    }

    public function updatedItemId(): void
    {
        $this->loadRows();
    }

    /** @return list<int> */
    private function outletIds(): array
    {
        $user = Staff::user();

        return $user ? app(OutletAccess::class)->allowedIds($user) : [];
    }

    /** Dishes of the outlet being worked in (the tenant scope applies). @return array<int, string> */
    public function itemOptions(): array
    {
        return MenuItem::query()->orderBy('name')->pluck('name', 'id')->all();
    }

    private function item(): ?MenuItem
    {
        // Tenant scope: only a dish of the current outlet can be picked.
        return $this->itemId ? MenuItem::query()->find($this->itemId) : null;
    }

    public function loadRows(): void
    {
        $this->rows = [];
        $item = $this->item();
        if (! $item) {
            return;
        }
        foreach (app(MenuSync::class)->sameDish($item, $this->outletIds()) as $m) {
            $this->rows[$m->id] = ['price' => Money::str($m->price), 'is_available' => (bool) $m->is_available];
        }
    }

    /** @return list<array{id: int, outlet: string, name: string}> */
    public function getRowLabels(): array
    {
        $item = $this->item();
        if (! $item) {
            return [];
        }
        $names = Restaurant::query()->whereIn('id', $this->outletIds())->pluck('name', 'id');
        $out = [];
        foreach (app(MenuSync::class)->sameDish($item, $this->outletIds()) as $outletId => $m) {
            $out[] = ['id' => (int) $m->id, 'outlet' => (string) ($names[$outletId] ?? ''), 'name' => $m->name];
        }

        return $out;
    }

    /** @return list<string> outlets that do not have this dish yet */
    public function getMissingOutlets(): array
    {
        $item = $this->item();
        if (! $item) {
            return [];
        }
        $have = app(MenuSync::class)->sameDish($item, $this->outletIds())->keys()->all();

        return Restaurant::query()->whereIn('id', array_diff($this->outletIds(), $have))->orderBy('name')->pluck('name')->all();
    }

    public function save(): void
    {
        $item = $this->item() ?? abort(404);
        try {
            $n = app(MenuSync::class)->setPrices($item, $this->outletIds(), $this->rows);
        } catch (DomainException $e) {
            Notification::make()->danger()->title($e->getMessage())->send();

            return;
        }
        $this->loadRows();
        Notification::make()->success()->title($n === 0 ? 'Nothing changed' : 'Saved for '.$n.' '.($n === 1 ? 'outlet' : 'outlets'))->send();
    }
}
