<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Restaurants\RelationManagers;

use App\Domain\DomainException;
use App\Domain\Offline\OfflineLicences;
use App\Models\OfflineDevice;
use App\Models\Restaurant;
use App\Support\Qr;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Html;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

/** Devices activated for the offline app. Reset frees the device's place; that device stops working when it next has internet. */
class OfflineDevicesRelationManager extends RelationManager
{
    protected static string $relationship = 'offlineDevices';

    protected static ?string $title = 'Offline app devices';

    public ?string $activationKey = null;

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
            ->headerActions([
                // For a device with no internet: it shows a code, the admin makes its activation key here.
                Action::make('activateByCode')->label('Activate device by code')->icon(Heroicon::OutlinedKey)
                    ->modalDescription('Use this when the device has no internet. Type the 16-letter code the app shows; you get an activation key to scan with the device or paste into it.')
                    ->schema([
                        TextInput::make('code')->label('Device code')->required()->placeholder('ABCD-EFGH-JKLM-NPQR'),
                        Select::make('role')->options([OfflineDevice::ROLE_MAIN => 'Main counter', OfflineDevice::ROLE_TERMINAL => 'Waiter / kitchen'])->required()->default(OfflineDevice::ROLE_TERMINAL),
                        Select::make('platform')->options(['android' => 'Android', 'windows' => 'Windows PC'])->required()->default('android'),
                        TextInput::make('name')->label('Device name')->maxLength(100)->placeholder('Counter tablet'),
                    ])
                    ->action(function (array $data, Action $action): void {
                        /** @var Restaurant $restaurant */
                        $restaurant = $this->getOwnerRecord();
                        try {
                            $out = app(OfflineLicences::class)->activateByCode($restaurant, (string) $data['code'], (string) $data['role'], (string) $data['platform'], $data['name'] ?? null, auth()->user());
                        } catch (DomainException $e) {
                            Notification::make()->danger()->title($e->getMessage())->send();
                            $action->halt();

                            return;
                        }
                        $this->activationKey = $out['licence'];
                        $this->replaceMountedAction('showKey', context: ['table' => true]);
                    }),
                Action::make('showKey')->label('Show last key')->icon(Heroicon::OutlinedQrCode)->color('gray')
                    ->visible(fn (): bool => $this->activationKey !== null)
                    ->modalHeading('Activation key')
                    ->modalDescription('Scan this QR code with the device, or copy the key and paste it into the app. It works only on the device whose code you typed.')
                    ->schema(fn (): array => [
                        Html::make(fn (): string => '<div style="display:flex;justify-content:center">'.Qr::img($this->activationKey ?? '').'</div>'),
                        Textarea::make('key')->label('Key')->default(fn () => $this->activationKey)->rows(6)->readOnly()->extraInputAttributes(['onclick' => 'this.select()']),
                    ])
                    ->modalSubmitAction(false)->modalCancelActionLabel('Done'),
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
