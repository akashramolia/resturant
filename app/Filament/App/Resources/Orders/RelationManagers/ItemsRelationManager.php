<?php

declare(strict_types=1);

namespace App\Filament\App\Resources\Orders\RelationManagers;

use App\Domain\DomainException;
use App\Domain\OrderService;
use App\Enums\ItemStatus;
use App\Filament\App\Support\Staff;
use App\Models\Order;
use App\Models\OrderItem;
use App\Support\Money;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class ItemsRelationManager extends RelationManager
{
    protected static string $relationship = 'items';

    protected static ?string $title = 'Items';

    public function isReadOnly(): bool
    {
        return false;
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table->defaultSort('id')->poll('15s')->paginated(false)
            ->columns([
                TextColumn::make('name')->description(fn (OrderItem $r): ?string => $r->notes),
                TextColumn::make('quantity')->label('Qty')->formatStateUsing(fn ($state, OrderItem $r): string => $r->qtyLabel()),
                TextColumn::make('price')->label('Rate')->money('INR'),
                TextColumn::make('amount')->label('Amount')
                    ->state(fn (OrderItem $r): string => Money::format(Money::of($r->price)->multipliedBy(Money::of($r->quantity)))),
                TextColumn::make('kot.number')->label('KOT')->formatStateUsing(fn ($state): string => $state ? '#'.$state : '-')->placeholder('-'),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn (ItemStatus $state): string => $state->label())
                    ->color(fn (ItemStatus $state): string => match ($state) {
                        ItemStatus::New => 'gray', ItemStatus::Pending => 'warning', ItemStatus::Preparing => 'info',
                        ItemStatus::Ready, ItemStatus::Served => 'success', ItemStatus::Cancelled => 'danger',
                    }),
            ])
            ->recordActions([
                Action::make('cancel')->label('Cancel')->icon(Heroicon::OutlinedXMark)->color('danger')->requiresConfirmation()
                    ->visible(function (OrderItem $r): bool {
                        /** @var Order $order */
                        $order = $this->getOwnerRecord();

                        return $order->isOpen() && $r->status !== ItemStatus::Cancelled
                            && ($r->status === ItemStatus::New ? Staff::canTakeOrders() : Staff::canBill());
                    })
                    ->action(function (OrderItem $r): void {
                        try {
                            app(OrderService::class)->cancelItem($r);
                            Notification::make()->success()->title('Item cancelled')->send();
                        } catch (DomainException $e) {
                            Notification::make()->danger()->title($e->getMessage())->send();
                        }
                    }),
            ]);
    }
}
