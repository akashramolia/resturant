<?php

declare(strict_types=1);

namespace App\Filament\App\Resources\Customers;

use App\Filament\App\Support\Staff;
use App\Models\Customer;
use App\Support\Money;
use BackedEnum;
use Closure;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rules\Unique;
use UnitEnum;

class CustomerResource extends Resource
{
    protected static ?string $model = Customer::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|UnitEnum|null $navigationGroup = 'Customers';

    protected static ?string $navigationLabel = 'Customers';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('phone')->label('Mobile number')->tel()->required()->maxLength(15)
                ->dehydrateStateUsing(fn (?string $state): ?string => Customer::normalisePhone($state) ?? $state)
                ->rule(fn () => function (string $attribute, mixed $value, Closure $fail): void {
                    if (Customer::normalisePhone((string) $value) === null) {
                        $fail('Enter a 10-digit Indian mobile number.');
                    }
                })
                ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule->where('restaurant_id', Staff::restaurantId()))
                ->disabled(fn (?Customer $record): bool => $record !== null),
            TextInput::make('name')->maxLength(120),
            TextInput::make('email')->email()->maxLength(150),
            Toggle::make('sms_opt_in')->label('Agrees to offers by SMS')->default(true)->inline(false),
            DatePicker::make('birthday'),
            DatePicker::make('anniversary'),
            Textarea::make('notes')->rows(2)->maxLength(500)->columnSpanFull()->placeholder('e.g. prefers Jain food, corner table'),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(4)->schema([
                TextEntry::make('name')->placeholder('-'),
                TextEntry::make('phone')->label('Mobile'),
                TextEntry::make('visits'),
                TextEntry::make('total_spent')->label('Total spent')->formatStateUsing(fn ($state): string => Money::format($state)),
                TextEntry::make('points_balance')->label('Loyalty points')->badge()->color('warning'),
                TextEntry::make('last_visit_at')->label('Last visit')->dateTime('d-m-Y h:i A')->placeholder('-'),
                TextEntry::make('birthday')->date('d M')->placeholder('-'),
                TextEntry::make('anniversary')->date('d M')->placeholder('-'),
                IconEntry::make('sms_opt_in')->label('SMS offers')->boolean(),
                TextEntry::make('email')->placeholder('-'),
                TextEntry::make('notes')->placeholder('-')->columnSpan(2),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('last_visit_at', 'desc')
            ->columns([
                TextColumn::make('name')->placeholder('Guest')->searchable()->sortable(),
                TextColumn::make('phone')->label('Mobile')->searchable(),
                TextColumn::make('visits')->sortable(),
                TextColumn::make('total_spent')->label('Spent')->formatStateUsing(fn ($state): string => Money::format($state))->sortable(),
                TextColumn::make('points_balance')->label('Points')->sortable(),
                TextColumn::make('last_visit_at')->label('Last visit')->since()->sortable(),
                IconColumn::make('sms_opt_in')->label('SMS')->boolean()->toggleable(),
            ])
            ->filters([
                TernaryFilter::make('sms_opt_in')->label('Agrees to SMS offers'),
                Filter::make('lapsed')->label('Not visited in 30 days')
                    ->query(fn (Builder $query) => $query->where('last_visit_at', '<', now()->subDays(30))),
                Filter::make('birthday_month')->label('Birthday this month')
                    ->query(fn (Builder $query) => $query->whereMonth('birthday', now()->month)),
            ])
            ->recordUrl(fn (Customer $record): string => static::getUrl('view', ['record' => $record]))
            ->recordActions([ViewAction::make()->label('Open'), EditAction::make()]);
    }

    public static function canViewAny(): bool
    {
        return Staff::canBill() && Staff::feature('customers');
    }

    public static function canCreate(): bool
    {
        return Staff::canBill();
    }

    public static function getRelations(): array
    {
        return [RelationManagers\LoyaltyRelationManager::class, RelationManagers\InvoicesRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCustomers::route('/'),
            'view' => Pages\ViewCustomer::route('/{record}'),
        ];
    }
}
