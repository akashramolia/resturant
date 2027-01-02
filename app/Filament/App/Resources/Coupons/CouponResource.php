<?php

declare(strict_types=1);

namespace App\Filament\App\Resources\Coupons;

use App\Filament\App\Support\Staff;
use App\Models\Coupon;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Validation\Rules\Unique;
use UnitEnum;

/** Coupon codes the cashier can apply on a bill. Owner and manager only. */
class CouponResource extends Resource
{
    protected static ?string $model = Coupon::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTicket;

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?string $navigationLabel = 'Coupons';

    protected static ?int $navigationSort = 4;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Grid::make(2)->schema([
                TextInput::make('code')->required()->maxLength(30)->placeholder('e.g. DOSA10')
                    ->helperText('Letters and numbers. Saved in capitals.')
                    ->regex('/^[A-Za-z0-9_-]+$/')
                    ->dehydrateStateUsing(fn (?string $state): string => Coupon::normalise($state))
                    ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule->where('restaurant_id', Staff::restaurantId())),
                TextInput::make('description')->maxLength(255)->placeholder('e.g. Diwali offer'),
                Select::make('type')->options([Coupon::TYPE_PERCENT => 'Percent off', Coupon::TYPE_FLAT => 'Flat amount off'])
                    ->default(Coupon::TYPE_PERCENT)->required()->live(),
                TextInput::make('value')->label(fn (Get $get): string => $get('type') === Coupon::TYPE_FLAT ? 'Amount off (₹)' : 'Percent off (%)')
                    ->numeric()->required()->minValue(0.01)
                    ->maxValue(fn (Get $get): ?int => $get('type') === Coupon::TYPE_PERCENT ? 100 : null),
                TextInput::make('max_discount')->label('Most it can take off (₹)')->numeric()->minValue(0)->placeholder('No cap')
                    ->visible(fn (Get $get): bool => $get('type') === Coupon::TYPE_PERCENT),
                TextInput::make('min_bill')->label('Minimum bill (₹, before tax)')->numeric()->minValue(0)->default(0),
                DatePicker::make('valid_from')->label('Valid from')->placeholder('Any day'),
                DatePicker::make('valid_until')->label('Valid until')->placeholder('No end date')->afterOrEqual('valid_from'),
                TextInput::make('usage_limit')->label('How many bills can use it')->numeric()->integer()->minValue(1)->placeholder('No limit'),
                Toggle::make('is_active')->label('Switched on')->default(true)->inline(false),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('code')
            ->columns([
                TextColumn::make('code')->searchable()->sortable()->weight('bold'),
                TextColumn::make('offer')->state(fn (Coupon $record): string => $record->summary()),
                TextColumn::make('valid_until')->label('Valid until')->date('d M Y')->placeholder('No end date'),
                TextColumn::make('used')->label('Used')->state(fn (Coupon $record): string => $record->timesUsed().($record->usage_limit ? ' / '.$record->usage_limit : '')),
                IconColumn::make('is_active')->label('On')->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->visible(fn (Coupon $record): bool => ! $record->invoices()->exists()),
            ]);
    }

    public static function canViewAny(): bool
    {
        return Staff::canManage() && Staff::feature('coupons');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageCoupons::route('/')];
    }
}
