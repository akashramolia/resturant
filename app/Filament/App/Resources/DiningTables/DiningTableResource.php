<?php

declare(strict_types=1);

namespace App\Filament\App\Resources\DiningTables;

use App\Filament\App\Support\Staff;
use App\Models\DiningTable;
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
use Illuminate\Validation\Rules\Unique;
use UnitEnum;

class DiningTableResource extends Resource
{
    protected static ?string $model = DiningTable::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleGroup;

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?string $navigationLabel = 'Tables';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Table name / number')->required()->maxLength(40)
                ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule->where('restaurant_id', Staff::user()?->restaurant_id)),
            TextInput::make('area')->maxLength(40)->placeholder('e.g. Ground floor, Terrace, AC hall'),
            TextInput::make('seats')->numeric()->minValue(1)->maxValue(50)->default(4),
            TextInput::make('sort')->label('Display order')->numeric()->default(0),
            Toggle::make('is_active')->label('In use')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('sort')
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('area'),
                TextColumn::make('seats'),
                IconColumn::make('is_active')->label('In use')->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->visible(fn (DiningTable $record): bool => ! $record->orders()->exists()),
            ]);
    }

    public static function canViewAny(): bool
    {
        return Staff::canManage();
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageDiningTables::route('/')];
    }
}
