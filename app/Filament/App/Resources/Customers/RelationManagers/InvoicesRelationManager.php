<?php

declare(strict_types=1);

namespace App\Filament\App\Resources\Customers\RelationManagers;

use App\Models\Invoice;
use App\Support\Money;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\URL;

class InvoicesRelationManager extends RelationManager
{
    protected static string $relationship = 'invoices';

    protected static ?string $title = 'Bills';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('number')->label('Bill'),
                TextColumn::make('invoice_date')->label('Date')->dateTime('d-m-Y h:i A'),
                TextColumn::make('grand_total')->label('Total')->formatStateUsing(fn ($state): string => Money::format($state)),
                TextColumn::make('status')->badge()->color(fn (string $state): string => $state === 'paid' ? 'success' : 'danger'),
                TextColumn::make('feedback.overall')->label('Rating')->formatStateUsing(fn ($state): string => $state ? str_repeat('★', (int) $state) : '')->placeholder('-'),
            ])
            ->recordActions([
                Action::make('print')->label('Print')->icon(Heroicon::OutlinedPrinter)
                    ->url(fn (Invoice $r): string => URL::temporarySignedRoute('invoice.print', now()->addDays(7), ['invoice' => $r->id]))
                    ->openUrlInNewTab(),
            ]);
    }
}
