<?php

declare(strict_types=1);

namespace App\Filament\App\Resources\Recipes;

use App\Domain\InventoryService;
use App\Filament\App\Support\Attempt;
use App\Filament\App\Support\Staff;
use App\Models\InventoryItem;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\RecipeItem;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Recipes: which raw materials one portion of each menu item uses. Billing takes these out of stock. */
class RecipeResource extends Resource
{
    protected static ?string $model = MenuItem::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBeaker;

    protected static string|UnitEnum|null $navigationGroup = 'Inventory';

    protected static ?string $navigationLabel = 'Recipes';

    protected static ?string $modelLabel = 'recipe';

    protected static ?string $slug = 'recipes';

    protected static ?int $navigationSort = 2;

    public static function table(Table $table): Table
    {
        $hasRecipe = fn (Builder $q) => $q->whereIn('id', RecipeItem::query()->select('menu_item_id'));

        return $table->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label('Menu item')->searchable()->sortable(),
                TextColumn::make('category.name')->label('Category'),
                TextColumn::make('recipe')->label('Recipe (one portion)')->wrap()->placeholder('No recipe yet')
                    ->state(fn (MenuItem $record): ?string => collect(app(InventoryService::class)->recipe($record))
                        ->map(fn (array $l): string => $l['name'].' '.$l['quantity'].' '.$l['unit'])->implode(', ') ?: null),
                TextColumn::make('cost')->label('Material cost')
                    ->state(fn (MenuItem $record): string => Money::format(app(InventoryService::class)->recipeCost($record))),
                TextColumn::make('price')->label('Price')->money('INR'),
            ])
            ->filters([
                SelectFilter::make('menu_category_id')->label('Category')
                    ->options(fn () => MenuCategory::query()->orderBy('name')->pluck('name', 'id')->all()),
                TernaryFilter::make('has_recipe')->label('Recipe')->trueLabel('With recipe')->falseLabel('Without recipe')
                    ->queries(
                        true: $hasRecipe,
                        false: fn (Builder $q) => $q->whereNotIn('id', RecipeItem::query()->select('menu_item_id')),
                        blank: fn (Builder $q) => $q,
                    ),
            ])
            ->recordActions([
                Action::make('editRecipe')->label('Edit recipe')->icon(Heroicon::OutlinedPencilSquare)
                    ->modalHeading(fn (MenuItem $record): string => 'Recipe: '.$record->name)
                    ->modalDescription('Quantities are for one portion, in each raw material\'s unit. Each bill takes them out of stock.')
                    ->modalWidth('3xl')
                    ->fillForm(fn (MenuItem $record): array => ['lines' => array_map(
                        fn (array $l): array => ['inventory_item_id' => $l['inventory_item_id'], 'quantity' => $l['quantity']],
                        app(InventoryService::class)->recipe($record),
                    )])
                    ->schema([
                        Repeater::make('lines')->label('Raw materials')->addActionLabel('Add raw material')->defaultItems(0)
                            ->columns(12)
                            ->schema([
                                Select::make('inventory_item_id')->label('Raw material')->required()->searchable()->live()->columnSpan(8)
                                    ->options(fn (): array => self::materialOptions()),
                                TextInput::make('quantity')->numeric()->minValue(0.001)->required()->columnSpan(4)
                                    ->suffix(fn (Get $get): ?string => InventoryItem::query()->find($get('inventory_item_id'))?->unit),
                            ]),
                    ])
                    ->action(fn (MenuItem $record, array $data) => Attempt::run(
                        fn () => app(InventoryService::class)->setRecipe($record, array_values(array_map(fn (array $l): array => [
                            'inventory_item_id' => (int) $l['inventory_item_id'], 'quantity' => (string) $l['quantity'],
                        ], $data['lines'] ?? []))),
                        'Recipe saved',
                    )),
            ]);
    }

    /** @return array<int, string> */
    public static function materialOptions(): array
    {
        return InventoryItem::query()->where('is_active', true)->orderBy('name')->get()
            ->mapWithKeys(fn (InventoryItem $i): array => [$i->id => $i->name.' ('.$i->unit.')'])->all();
    }

    public static function canViewAny(): bool
    {
        return Staff::canManage() && Staff::feature('inventory');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListRecipes::route('/')];
    }
}
