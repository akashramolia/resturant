<?php

declare(strict_types=1);

namespace App\Filament\App\Resources\MenuCategories;

use App\Filament\App\Support\Staff;
use App\Models\MenuCategory;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rules\Unique;
use UnitEnum;

class MenuCategoryResource extends Resource
{
    protected static ?string $model = MenuCategory::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;

    protected static string|UnitEnum|null $navigationGroup = 'Menu';

    protected static ?string $navigationLabel = 'Categories';

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->required()->maxLength(80)
                ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule->where('restaurant_id', Staff::user()?->restaurant_id)),
            TextInput::make('sort')->label('Display order')->numeric()->default(0),
            Toggle::make('is_active')->label('Show on menu')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('sort')->reorderable('sort')
            ->columns([
                TextColumn::make('name')->searchable(),
                TextColumn::make('items_count')->counts('items')->label('Items'),
                IconColumn::make('is_active')->label('On menu')->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->visible(fn (MenuCategory $record): bool => ! $record->items()->exists()),
            ]);
    }

    public static function canViewAny(): bool
    {
        return Staff::canManage();
    }

    public static function canEdit(Model $record): bool
    {
        return Staff::canManage();
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageMenuCategories::route('/')];
    }
}
