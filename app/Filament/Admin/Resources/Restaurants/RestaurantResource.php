<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Restaurants;

use App\Models\Restaurant;
use App\Support\Features;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/** Admin → Restaurants: add restaurants with their owner login, set plan, status and features, see usage. */
class RestaurantResource extends Resource
{
    protected static ?string $model = Restaurant::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected static ?string $navigationLabel = 'Restaurants';

    protected static ?int $navigationSort = 1;

    public const PLANS = ['free' => 'Free', 'basic' => 'Basic', 'pro' => 'Pro'];

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Restaurant')->columns(2)->schema([
                TextInput::make('name')->required()->maxLength(150),
                TextInput::make('legal_name')->label('Legal / company name')->maxLength(150),
                TextInput::make('gstin')->label('GSTIN')->maxLength(15)->minLength(15)
                    ->regex('/^[0-9]{2}[A-Z0-9]{13}$/')->validationMessages(['regex' => 'Enter a valid 15 character GSTIN.']),
                TextInput::make('fssai')->label('FSSAI licence no.')->maxLength(20),
                TextInput::make('phone')->tel()->maxLength(20),
                TextInput::make('email')->email()->maxLength(150),
                Textarea::make('address')->rows(2)->columnSpanFull(),
                TextInput::make('city')->maxLength(80),
                TextInput::make('state')->maxLength(80),
                TextInput::make('pincode')->maxLength(10),
            ]),
            Section::make('Plan and status')->columns(2)->schema([
                Select::make('plan')->options(self::PLANS)->default('free')->required(),
                Select::make('status')->options([Restaurant::STATUS_ACTIVE => 'Active', Restaurant::STATUS_SUSPENDED => 'Suspended'])
                    ->default(Restaurant::STATUS_ACTIVE)->required()->helperText('Suspended restaurants cannot sign in on the web or the app.'),
            ]),
            Section::make('Features and menus')
                ->description('Untick a feature to switch it off for this restaurant only: its menus and pages disappear from the restaurant panel and the app. Its data is kept and comes back when you tick it again.')
                ->schema([
                    CheckboxList::make('enabled_features')->hiddenLabel()
                        ->options(Features::options())->descriptions(Features::descriptions())
                        ->columns(2)->bulkToggleable()
                        // A new restaurant starts with every feature on; an existing one shows its current switches.
                        ->afterStateHydrated(function (CheckboxList $component, ?Restaurant $record): void {
                            $component->state($record !== null ? $record->enabled_features : Features::keys());
                        }),
                ]),
            Section::make('Offline app')
                ->description('The separate offline app (sold one time) works on the restaurant\'s own Wi-Fi without internet. Each phone, tablet or Windows PC is activated once with the owner\'s or a manager\'s login, and only runs on that device. Reset a device below to free its place.')
                ->columns(2)->schema([
                    Toggle::make('offline_enabled')->label('Allow the offline app')->default(false),
                    TextInput::make('offline_max_devices')->label('Devices allowed')->numeric()->integer()->default(1)->minValue(1)->maxValue(50)->required()
                        ->helperText('Counter plus waiter and kitchen devices.'),
                ]),
            Section::make('Billing settings')->columns(2)->schema([
                TextInput::make('invoice_prefix')->label('Bill number prefix')->default('INV')->required()->maxLength(10)->alphaNum(),
                TextInput::make('default_gst_rate')->label('Default GST %')->numeric()->default(5)->minValue(0)->maxValue(28)->required(),
                TextInput::make('service_charge_percent')->label('Service charge %')->numeric()->default(0)->minValue(0)->maxValue(20)->required(),
                Toggle::make('prices_include_gst')->label('Menu prices include GST')->default(false),
            ]),
            Section::make('Owner login')->description('The owner signs in at /resturant/app and adds the rest of the staff.')
                ->columns(2)->visibleOn('create')->schema([
                    TextInput::make('owner_name')->label('Owner name')->required()->maxLength(100),
                    TextInput::make('owner_email')->label('Owner email')->email()->required()->maxLength(150)->unique('users', 'email'),
                    TextInput::make('owner_mobile')->label('Owner mobile')->tel()->maxLength(15),
                    TextInput::make('owner_password')->label('Owner password')->password()->revealable()->required()->minLength(8),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('name')->searchable()->sortable()->description(fn (Restaurant $r): ?string => $r->city),
                TextColumn::make('phone')->searchable()->toggleable(),
                TextColumn::make('gstin')->label('GSTIN')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('plan')->badge()->formatStateUsing(fn (string $state): string => self::PLANS[$state] ?? $state),
                TextColumn::make('status')->badge()->color(fn (string $state): string => $state === Restaurant::STATUS_ACTIVE ? 'success' : 'danger'),
                TextColumn::make('users_count')->counts('users')->label('Staff'),
                TextColumn::make('menu_items_count')->counts('menuItems')->label('Menu items'),
                TextColumn::make('invoices_count')->counts('invoices')->label('Bills'),
                TextColumn::make('disabled_features')->label('Features')->toggleable()
                    ->state(fn (Restaurant $r): string => ($off = count($r->disabled_features ?? [])) === 0 ? 'All on' : $off.' off')
                    ->badge()->color(fn (string $state): string => $state === 'All on' ? 'success' : 'warning'),
                TextColumn::make('offline_devices_count')->label('Offline devices')->toggleable()
                    ->counts(['offlineDevices' => fn ($query) => $query->whereNull('revoked_at')])
                    ->formatStateUsing(fn (int $state, Restaurant $r): string => $r->offline_enabled ? $state.' / '.$r->offline_max_devices : 'Off'),
                TextColumn::make('created_at')->label('Added')->date('d-m-Y')->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->options([Restaurant::STATUS_ACTIVE => 'Active', Restaurant::STATUS_SUSPENDED => 'Suspended']),
                SelectFilter::make('plan')->options(self::PLANS),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('toggleStatus')
                    ->label(fn (Restaurant $r): string => $r->isActive() ? 'Suspend' : 'Activate')
                    ->icon(fn (Restaurant $r) => $r->isActive() ? Heroicon::OutlinedPauseCircle : Heroicon::OutlinedPlayCircle)
                    ->color(fn (Restaurant $r): string => $r->isActive() ? 'danger' : 'success')
                    ->requiresConfirmation()
                    ->action(function (Restaurant $r): void {
                        $r->update(['status' => $r->isActive() ? Restaurant::STATUS_SUSPENDED : Restaurant::STATUS_ACTIVE]);
                        Notification::make()->success()->title($r->name.' is now '.$r->status)->send();
                    }),
            ]);
    }

    public static function getRelations(): array
    {
        return [RelationManagers\StaffRelationManager::class, RelationManagers\OfflineDevicesRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListRestaurants::route('/'),
            'create' => Pages\CreateRestaurant::route('/create'),
            'edit' => Pages\EditRestaurant::route('/{record}/edit'),
        ];
    }
}
