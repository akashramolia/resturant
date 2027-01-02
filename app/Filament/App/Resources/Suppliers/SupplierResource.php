<?php

declare(strict_types=1);

namespace App\Filament\App\Resources\Suppliers;

use App\Filament\App\Support\Staff;
use App\Models\Supplier;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rules\Unique;
use UnitEnum;

class SupplierResource extends Resource
{
    protected static ?string $model = Supplier::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTruck;

    protected static string|UnitEnum|null $navigationGroup = 'Inventory';

    protected static ?string $navigationLabel = 'Suppliers';

    protected static ?int $navigationSort = 4;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->required()->maxLength(120)
                ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule->where('restaurant_id', Staff::restaurantId())),
            TextInput::make('phone')->tel()->maxLength(20),
            TextInput::make('gstin')->label('GSTIN')->maxLength(15),
            TextInput::make('notes')->maxLength(255),
            Toggle::make('is_active')->label('Active')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('name')
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount('purchases')->withSum(['purchases' => fn (Builder $q) => $q->where('status', 'received')], 'total'))
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('phone')->placeholder('-'),
                TextColumn::make('gstin')->label('GSTIN')->placeholder('-')->toggleable(),
                TextColumn::make('purchases_count')->label('Purchases'),
                TextColumn::make('purchases_sum_total')->label('Bought for')->money('INR')->placeholder('₹0.00'),
                ToggleColumn::make('is_active')->label('Active'),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function canViewAny(): bool
    {
        return Staff::canManage() && Staff::feature('inventory');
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
        return false;
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageSuppliers::route('/')];
    }
}
