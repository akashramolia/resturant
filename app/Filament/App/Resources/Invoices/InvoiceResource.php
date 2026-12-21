<?php

declare(strict_types=1);

namespace App\Filament\App\Resources\Invoices;

use App\Domain\CustomerLoyalty;
use App\Filament\App\Support\Staff;
use App\Models\Invoice;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\URL;
use UnitEnum;

class InvoiceResource extends Resource
{
    protected static ?string $model = Invoice::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptPercent;

    protected static string|UnitEnum|null $navigationGroup = 'Service';

    protected static ?string $navigationLabel = 'Bills';

    protected static ?string $modelLabel = 'bill';

    protected static ?int $navigationSort = 4;

    public static function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['payments', 'order.diningTable']))
            ->columns([
                TextColumn::make('number')->label('Bill no.')->searchable(),
                TextColumn::make('invoice_date')->label('Date')->dateTime('d-m-Y h:i A')->sortable(),
                TextColumn::make('order_label')->label('Order')->state(fn (Invoice $r): string => $r->order->label()),
                TextColumn::make('customer_name')->label('Customer')->placeholder('-')->toggleable(),
                TextColumn::make('taxable_value')->label('Taxable')->money('INR')->summarize(Sum::make()->money('INR')->label('')),
                TextColumn::make('cgst')->label('CGST')->money('INR')->summarize(Sum::make()->money('INR')->label(''))->toggleable(),
                TextColumn::make('sgst')->label('SGST')->money('INR')->summarize(Sum::make()->money('INR')->label(''))->toggleable(),
                TextColumn::make('coupon_code')->label('Coupon')->placeholder('-')->searchable()->toggleable(),
                TextColumn::make('grand_total')->label('Total')->money('INR')->weight('bold')->summarize(Sum::make()->money('INR')->label('')),
                TextColumn::make('paid_by')->label('Paid by')->state(fn (Invoice $r): string => $r->paymentSummary()),
                TextColumn::make('status')->badge()->color(fn (string $state): string => $state === Invoice::STATUS_PAID ? 'success' : 'danger'),
            ])
            ->filters([
                Filter::make('dates')->schema([
                    DatePicker::make('from')->default(now()->toDateString()),
                    DatePicker::make('to')->default(now()->toDateString()),
                ])->query(fn (Builder $query, array $data) => $query
                    ->when($data['from'] ?? null, fn (Builder $q, $d) => $q->where('invoice_date', '>=', $d.' 00:00:00'))
                    ->when($data['to'] ?? null, fn (Builder $q, $d) => $q->where('invoice_date', '<=', $d.' 23:59:59'))),
                SelectFilter::make('status')->options([Invoice::STATUS_PAID => 'Paid', Invoice::STATUS_CANCELLED => 'Cancelled'])->default(Invoice::STATUS_PAID),
            ])
            ->recordActions([
                Action::make('print')->label('Print')->icon(Heroicon::OutlinedPrinter)
                    ->url(fn (Invoice $r): string => URL::temporarySignedRoute('invoice.print', now()->addDays(7), ['invoice' => $r->id]))
                    ->openUrlInNewTab(),
                Action::make('cancelBill')->label('Cancel bill')->icon(Heroicon::OutlinedXCircle)->color('danger')
                    ->visible(fn (Invoice $r): bool => $r->status === Invoice::STATUS_PAID && Staff::canManage())
                    ->requiresConfirmation()
                    ->modalDescription('The bill stays in the list as cancelled and is left out of sales and GST reports. Its number is not reused, and any loyalty points from it are taken back.')
                    ->action(function (Invoice $r): void {
                        $r->update(['status' => Invoice::STATUS_CANCELLED]);
                        app(CustomerLoyalty::class)->reverseBill($r, Staff::user());
                        Notification::make()->success()->title('Bill '.$r->number.' cancelled ('.Money::format($r->grand_total).')')->send();
                    }),
            ]);
    }

    public static function canViewAny(): bool
    {
        return Staff::canBill();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListInvoices::route('/')];
    }
}
