<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Chains;

use App\Domain\Chain\ChainMembers;
use App\Models\Chain;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Admin → Chains: group restaurants into one brand and pick the logins that can switch between its outlets. */
class ChainResource extends Resource
{
    protected static ?string $model = Chain::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static ?string $navigationLabel = 'Chains';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Chain')->schema([
                TextInput::make('name')->label('Brand name')->required()->maxLength(120),
            ]),
            Section::make('Outlets')->description('Each outlet keeps its own menu prices, tables, staff, bill numbers and GST details.')->schema([
                CheckboxList::make('outlet_ids')->label('Restaurants in this chain')->live()->columns(2)
                    ->options(fn (?Chain $record): array => ChainMembers::outletOptions($record))
                    ->dehydrated(false),
            ]),
            Section::make('Chain logins')->description('These owner or manager logins can switch between all outlets, copy the menu and see combined sales.')->schema([
                CheckboxList::make('user_ids')->label('Logins')->columns(1)
                    ->options(fn (Get $get): array => ChainMembers::userOptions(array_map('intval', (array) $get('outlet_ids'))))
                    ->dehydrated(false),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('restaurants_count')->counts('restaurants')->label('Outlets'),
                TextColumn::make('users_count')->counts('users')->label('Chain logins'),
                TextColumn::make('created_at')->label('Added')->date('d-m-Y')->sortable(),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListChains::route('/'),
            'create' => Pages\CreateChain::route('/create'),
            'edit' => Pages\EditChain::route('/{record}/edit'),
        ];
    }
}
