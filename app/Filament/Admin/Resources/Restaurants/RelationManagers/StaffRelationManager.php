<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Restaurants\RelationManagers;

use App\Enums\UserRole;
use App\Models\User;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class StaffRelationManager extends RelationManager
{
    protected static string $relationship = 'users';

    protected static ?string $title = 'Staff logins';

    public function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->required()->maxLength(100),
            TextInput::make('email')->email()->required()->maxLength(150)->unique('users', 'email', ignoreRecord: true),
            TextInput::make('mobile')->tel()->maxLength(15),
            Select::make('role')->options(UserRole::options())->required(),
            TextInput::make('password')->password()->revealable()->minLength(8)
                ->required(fn (string $operation): bool => $operation === 'create')
                ->dehydrated(fn (?string $state): bool => filled($state))
                ->helperText(fn (string $operation): ?string => $operation === 'edit' ? 'Leave empty to keep the current password.' : null),
            Toggle::make('is_active')->label('Active')->default(true),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name'),
                TextColumn::make('email'),
                TextColumn::make('mobile'),
                TextColumn::make('role')->badge()->formatStateUsing(fn (?UserRole $state): string => $state?->label() ?? '-'),
                IconColumn::make('is_active')->label('Active')->boolean(),
                TextColumn::make('last_login_at')->label('Last sign-in')->dateTime('d-m-Y h:i A'),
            ])
            ->headerActions([CreateAction::make()->label('Add login')])
            ->recordActions([EditAction::make()->visible(fn (User $record): bool => ! $record->is_platform_admin)]);
    }
}
