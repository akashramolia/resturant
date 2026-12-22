<?php

declare(strict_types=1);

namespace App\Filament\App\Pages;

use App\Domain\Chain\ChainReports;
use App\Domain\Chain\MenuSync;
use App\Domain\DomainException;
use App\Filament\App\Support\Staff;
use App\Models\Restaurant;
use App\Support\Outlets as OutletAccess;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Url;
use Throwable;
use UnitEnum;

/** Chain owners: switch outlet, see every outlet's sales side by side, copy the menu between outlets. */
class Outlets extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected static string|UnitEnum|null $navigationGroup = 'Chain';

    protected static ?string $navigationLabel = 'Outlets';

    protected static ?string $title = 'Outlets';

    protected static ?string $slug = 'outlets';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.app.pages.outlets';

    #[Url]
    public ?string $from = null;

    #[Url]
    public ?string $to = null;

    public static function canAccess(): bool
    {
        return Staff::canManage() && app(OutletAccess::class)->isChainUser(Staff::user());
    }

    public function mount(): void
    {
        $this->from ??= now()->toDateString();
        $this->to ??= $this->from;
    }

    /** @return list<int> */
    private function outletIds(): array
    {
        $user = Staff::user();

        return $user ? app(OutletAccess::class)->allowedIds($user) : [];
    }

    /** @return array<int, string> */
    private function outletOptions(): array
    {
        $user = Staff::user() ?? abort(403);

        return app(OutletAccess::class)->list($user)->mapWithKeys(fn (Restaurant $r): array => [$r->id => $r->name])->all();
    }

    public function currentOutletId(): ?int
    {
        return Staff::restaurantId();
    }

    public function switchTo(int $outletId): void
    {
        $user = Staff::user() ?? abort(403);
        abort_unless(app(OutletAccess::class)->allows($user, $outletId), 403);
        session()->put(OutletAccess::SESSION_KEY, $outletId);
        $name = Restaurant::query()->whereKey($outletId)->value('name');
        Notification::make()->success()->title('Now working in '.$name)->send();
        $this->redirect(Dashboard::getUrl());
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
        if ($from->diffInDays($to) > 366) {
            $to = $from->addDays(366);
        }

        return app(ChainReports::class)->summary($this->outletIds(), $from, $to);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('copyMenu')->label('Copy menu')->icon(Heroicon::OutlinedDocumentDuplicate)
                ->modalDescription('Adds missing categories and dishes, and updates names, GST and other details of dishes copied before. Each outlet keeps its own prices and availability unless you tick "Copy prices too". Dishes an outlet added itself are not touched.')
                ->modalSubmitActionLabel('Copy menu')
                ->fillForm(fn (): array => ['from' => $this->currentOutletId(), 'to' => [], 'copy_prices' => false])
                ->schema([
                    Select::make('from')->label('Copy from')->options(fn (): array => $this->outletOptions())->required()->live(),
                    CheckboxList::make('to')->label('Copy to')->required()
                        ->options(fn (Get $get): array => array_diff_key($this->outletOptions(), [(int) $get('from') => true])),
                    Toggle::make('copy_prices')->label('Copy prices too')->helperText('Off: outlets keep their own prices. New dishes start at the source price.'),
                ])
                ->action(function (array $data): void {
                    $user = Staff::user() ?? abort(403);
                    $access = app(OutletAccess::class);
                    $from = (int) $data['from'];
                    $targets = array_map('intval', (array) ($data['to'] ?? []));
                    abort_unless($access->allows($user, $from), 403);
                    $totals = ['categories_created' => 0, 'items_created' => 0, 'items_updated' => 0, 'items_skipped' => 0];
                    try {
                        foreach ($targets as $to) {
                            abort_unless($access->allows($user, $to), 403);
                            $r = app(MenuSync::class)->copy($from, $to, (bool) ($data['copy_prices'] ?? false));
                            foreach ($r as $k => $v) {
                                $totals[$k] += $v;
                            }
                        }
                    } catch (DomainException $e) {
                        Notification::make()->danger()->title($e->getMessage())->send();

                        return;
                    }
                    $body = $totals['items_created'].' dishes added, '.$totals['items_updated'].' updated, '.$totals['categories_created'].' new categories.';
                    if ($totals['items_skipped'] > 0) {
                        $body .= ' '.$totals['items_skipped'].' left alone because the outlet already has a different dish with the same name.';
                    }
                    Notification::make()->success()->title('Menu copied to '.count($targets).' '.(count($targets) === 1 ? 'outlet' : 'outlets'))->body($body)->send();
                })
                ->visible(fn (): bool => Staff::canManage()),
            Action::make('prices')->label('Prices by outlet')->icon(Heroicon::OutlinedCurrencyRupee)->color('gray')
                ->url(fn (): string => OutletPrices::getUrl()),
        ];
    }
}
