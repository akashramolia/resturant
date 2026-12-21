<?php

declare(strict_types=1);

namespace App\Filament\App\Resources\Customers\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class LoyaltyRelationManager extends RelationManager
{
    protected static string $relationship = 'loyaltyTransactions';

    protected static ?string $title = 'Loyalty points';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('Date')->dateTime('d-m-Y h:i A'),
                TextColumn::make('type')->badge()->color(fn (string $state): string => match ($state) {
                    'earn' => 'success', 'redeem' => 'warning', 'reverse' => 'danger', default => 'gray'
                }),
                TextColumn::make('points')->formatStateUsing(fn (int $state): string => ($state > 0 ? '+' : '').$state),
                TextColumn::make('balance_after')->label('Balance'),
                TextColumn::make('note')->wrap(),
                TextColumn::make('creator.name')->label('By')->placeholder('-')->toggleable(isToggledHiddenByDefault: true),
            ]);
    }
}
