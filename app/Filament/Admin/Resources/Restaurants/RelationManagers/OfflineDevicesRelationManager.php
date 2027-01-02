<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Restaurants\RelationManagers;

use App\Models\OfflineDevice;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

/** Devices activated for the offline app. Reset frees the device's place; that device stops working when it next has internet. */
class OfflineDevicesRelationManager extends RelationManager
{
    protected static string $relationship = 'offlineDevices';

    protected static ?string $title = 'Offline app devices';

    public function table(Table $table): Table
    {
        return $table->defaultSort('activated_at', 'desc')
            ->columns([
                TextColumn::make('name')->placeholder('-')->description(fn (OfflineDevice $record): string => ucfirst($record->platform)),
                TextColumn::make('role')->badge()
                    ->formatStateUsing(fn (string $state): string => $state === OfflineDevice::ROLE_MAIN ? 'Main counter' : 'Waiter / kitchen')
                    ->color(fn (string $state): string => $state === OfflineDevice::ROLE_MAIN ? 'primary' : 'gray'),
                TextColumn::make('activatedBy.name')->label('Activated by')->placeholder('-'),
                TextColumn::make('activated_at')->label('Activated')->dateTime('d-m-Y h:i A'),
                TextColumn::make('last_seen_at')->label('Last online')->dateTime('d-m-Y h:i A')->placeholder('-'),
                TextColumn::make('app_version')->label('App')->placeholder('-')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('revoked_at')->label('Status')->badge()
                    ->state(fn (OfflineDevice $record): string => $record->isActive() ? 'Active' : 'Reset')
                    ->color(fn (string $state): string => $state === 'Active' ? 'success' : 'danger'),
            ])
            ->filters([
                TernaryFilter::make('active')->label('Active devices')->default(true)
                    ->queries(true: fn ($query) => $query->whereNull('revoked_at'), false: fn ($query) => $query->whereNotNull('revoked_at')),
            ])
            ->recordActions([
                Action::make('reset')->label('Reset device')->icon(Heroicon::OutlinedNoSymbol)->color('danger')
                    ->visible(fn (OfflineDevice $record): bool => $record->isActive())
                    ->requiresConfirmation()
                    ->modalDescription('This frees the device\'s place so another device can be activated. The old device stops working the next time it is online. Back up its data first if it is the main counter device.')
                    ->action(function (OfflineDevice $record): void {
                        $record->update(['revoked_at' => now()]);
                        Notification::make()->success()->title('Device reset')->send();
                    }),
            ]);
    }
}
