<?php

declare(strict_types=1);

namespace App\Filament\App\Resources\Orders\RelationManagers;

use App\Models\Kot;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\URL;

class KotsRelationManager extends RelationManager
{
    protected static string $relationship = 'kots';

    protected static ?string $title = 'Kitchen tickets (KOT)';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')->paginated(false)
            ->columns([
                TextColumn::make('number')->label('KOT')->formatStateUsing(fn ($state): string => '#'.$state),
                TextColumn::make('items_count')->counts('items')->label('Items'),
                TextColumn::make('status')->badge(),
                TextColumn::make('created_at')->label('Sent')->time('h:i A'),
            ])
            ->recordActions([
                Action::make('print')->label('Print')->icon(Heroicon::OutlinedPrinter)
                    ->url(fn (Kot $r): string => URL::temporarySignedRoute('kot.print', now()->addDay(), ['kot' => $r->id]))
                    ->openUrlInNewTab(),
            ]);
    }
}
