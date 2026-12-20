<?php

declare(strict_types=1);

namespace App\Filament\App\Resources\MenuItems;

use App\Filament\App\Support\Staff;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class MenuItemResource extends Resource
{
    protected static ?string $model = MenuItem::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBookOpen;

    protected static string|UnitEnum|null $navigationGroup = 'Menu';

    protected static ?string $navigationLabel = 'Menu items';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Select::make('menu_category_id')->label('Category')->required()
                ->options(fn () => MenuCategory::query()->orderBy('sort')->orderBy('name')->pluck('name', 'id')->all())
                ->createOptionForm([TextInput::make('name')->required()->maxLength(80)])
                ->createOptionUsing(fn (array $data): int => MenuCategory::query()->create(['name' => $data['name']])->id),
            TextInput::make('name')->required()->maxLength(120),
            TextInput::make('price')->numeric()->minValue(0)->prefix('₹')->required(),
            Select::make('food_type')->options(MenuItem::FOOD_TYPES)->default('veg')->required(),
            TextInput::make('gst_rate')->label('GST %')->numeric()->minValue(0)->maxValue(28)->required()
                ->default(fn (): string => (string) (Staff::user()?->restaurant?->default_gst_rate ?? '5')),
            TextInput::make('hsn')->label('HSN / SAC')->maxLength(10)->default('996331'),
            TextInput::make('short_code')->label('Short code')->maxLength(20)->helperText('Optional, for quick search, e.g. PBM'),
            Select::make('station')->options(['kitchen' => 'Kitchen', 'bar' => 'Bar', 'bakery' => 'Bakery'])->default('kitchen')->required(),
            Toggle::make('is_available')->label('In stock')->default(true),
            TextInput::make('sort')->label('Display order')->numeric()->default(0),
            Textarea::make('description')->rows(2)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('name')
            ->columns([
                TextColumn::make('name')->searchable(['name', 'short_code'])->sortable()
                    ->description(fn (MenuItem $r): ?string => $r->short_code),
                TextColumn::make('category.name')->label('Category')->sortable(),
                TextColumn::make('food_type')->label('Type')->badge()
                    ->formatStateUsing(fn (string $state): string => MenuItem::FOOD_TYPES[$state] ?? $state)
                    ->color(fn (string $state): string => match ($state) {
                        'veg' => 'success', 'egg' => 'warning', default => 'danger'
                    }),
                TextColumn::make('price')->money('INR')->sortable(),
                TextColumn::make('gst_rate')->label('GST %')->numeric(2),
                ToggleColumn::make('is_available')->label('In stock'),
            ])
            ->filters([
                SelectFilter::make('menu_category_id')->label('Category')
                    ->options(fn () => MenuCategory::query()->orderBy('name')->pluck('name', 'id')->all()),
                SelectFilter::make('food_type')->options(MenuItem::FOOD_TYPES),
                TernaryFilter::make('is_available')->label('In stock'),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function canViewAny(): bool
    {
        return Staff::canManage() || Staff::canUseKitchen();
    }

    public static function canCreate(): bool
    {
        return Staff::canManage();
    }

    public static function canEdit(Model $record): bool
    {
        return Staff::canManage();
    }

    public static function canDelete(Model $record): bool
    {
        return Staff::canManage();
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageMenuItems::route('/')];
    }
}
