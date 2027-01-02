<?php

declare(strict_types=1);

namespace App\Filament\App\Resources\Feedback;

use App\Filament\App\Support\Staff;
use App\Models\Feedback;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class FeedbackResource extends Resource
{
    protected static ?string $model = Feedback::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedStar;

    protected static string|UnitEnum|null $navigationGroup = 'Customers';

    protected static ?string $navigationLabel = 'Feedback';

    protected static ?string $modelLabel = 'feedback';

    protected static ?string $pluralModelLabel = 'feedback';

    protected static ?int $navigationSort = 2;

    public static function stars(?int $n): string
    {
        return $n ? str_repeat('★', $n).str_repeat('☆', 5 - $n) : '-';
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('submitted_at', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->whereNotNull('submitted_at')->with(['invoice', 'customer']))
            ->columns([
                TextColumn::make('submitted_at')->label('Received')->dateTime('d-m-Y h:i A')->sortable(),
                TextColumn::make('overall')->label('Overall')->formatStateUsing(fn ($state): string => self::stars((int) $state))->color('warning')->sortable(),
                TextColumn::make('food')->formatStateUsing(fn ($state): string => self::stars((int) $state))->toggleable(),
                TextColumn::make('service')->formatStateUsing(fn ($state): string => self::stars((int) $state))->toggleable(),
                TextColumn::make('ambience')->formatStateUsing(fn ($state): string => self::stars((int) $state))->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('comment')->wrap()->limit(200)->placeholder('-'),
                TextColumn::make('customer.name')->label('Customer')->placeholder('Guest')
                    ->description(fn (Feedback $record): ?string => $record->customer?->phone),
                TextColumn::make('invoice.number')->label('Bill'),
            ])
            ->filters([
                SelectFilter::make('overall')->label('Overall rating')->options([5 => '5 ★', 4 => '4 ★', 3 => '3 ★', 2 => '2 ★', 1 => '1 ★']),
                Filter::make('low')->label('Low ratings (1-2 ★)')->query(fn (Builder $query) => $query->where('overall', '<=', 2)),
            ]);
    }

    public static function canViewAny(): bool
    {
        return Staff::canManage() && Staff::feature('feedback');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListFeedback::route('/')];
    }
}
