<?php

declare(strict_types=1);

namespace App\Filament\App\Resources\Staff;

use App\Enums\UserRole;
use App\Filament\App\Support\Staff;
use App\Models\User;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/** Staff logins of this restaurant. Owner and manager only. */
class StaffResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?string $navigationLabel = 'Staff';

    protected static ?string $modelLabel = 'staff login';

    protected static ?string $slug = 'staff';

    protected static ?int $navigationSort = 3;

    /** @return array<string, string> */
    private static function roleOptions(): array
    {
        $roles = UserRole::options();
        if (Staff::user()?->role !== UserRole::Owner) {
            unset($roles[UserRole::Owner->value]);
        }

        return $roles;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->required()->maxLength(100),
            TextInput::make('email')->label('Email (login)')->email()->required()->maxLength(150)->unique('users', 'email', ignoreRecord: true),
            TextInput::make('mobile')->tel()->maxLength(15),
            Select::make('role')->options(fn (): array => self::roleOptions())->required()
                ->helperText('Waiter: orders. Cashier: orders and bills. Kitchen: kitchen screen. Manager: everything except owner logins.'),
            TextInput::make('password')->password()->revealable()->minLength(8)
                ->required(fn (string $operation): bool => $operation === 'create')
                ->dehydrated(fn (?string $state): bool => filled($state))
                ->helperText(fn (string $operation): ?string => $operation === 'edit' ? 'Leave empty to keep the current password.' : null),
            Toggle::make('is_active')->label('Active')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable(),
                TextColumn::make('email'),
                TextColumn::make('mobile'),
                TextColumn::make('role')->badge()->formatStateUsing(fn (?UserRole $state): string => $state?->label() ?? '-'),
                IconColumn::make('is_active')->label('Active')->boolean(),
                TextColumn::make('last_login_at')->label('Last sign-in')->dateTime('d-m-Y h:i A')->placeholder('-'),
            ])
            ->recordActions([EditAction::make()]);
    }

    /** @return Builder<User> */
    public static function getEloquentQuery(): Builder
    {
        /** @var Builder<User> $query */
        $query = parent::getEloquentQuery();

        return $query->where('restaurant_id', Staff::user()->restaurant_id ?? 0);
    }

    public static function canViewAny(): bool
    {
        return Staff::canManage();
    }

    public static function canEdit(Model $record): bool
    {
        if (! Staff::canManage() || ! $record instanceof User) {
            return false;
        }

        return $record->role !== UserRole::Owner || Staff::user()?->role === UserRole::Owner;
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageStaff::route('/')];
    }
}
