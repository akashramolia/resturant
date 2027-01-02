<?php

declare(strict_types=1);

namespace App\Filament\App\Resources\Orders\Pages;

use App\Domain\CustomerLoyalty;
use App\Domain\DomainException;
use App\Domain\OrderService;
use App\Enums\OrderType;
use App\Enums\PaymentMode;
use App\Filament\App\Resources\Orders\OrderResource;
use App\Filament\App\Support\Staff;
use App\Models\Coupon;
use App\Models\Customer;
use App\Models\DiningTable;
use App\Models\Order;
use App\Support\Money;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\HtmlString;

class ViewOrder extends ViewRecord
{
    protected static string $resource = OrderResource::class;

    public function getTitle(): string
    {
        return 'Order '.$this->order()->label();
    }

    private function order(): Order
    {
        /** @var Order $o */
        $o = $this->getRecord();

        return $o;
    }

    private function service(): OrderService
    {
        return app(OrderService::class);
    }

    /** @param  callable(): void  $fn */
    private function attempt(callable $fn, string $ok): void
    {
        try {
            $fn();
            Notification::make()->success()->title($ok)->send();
        } catch (DomainException $e) {
            Notification::make()->danger()->title($e->getMessage())->send();
        }
        $this->refreshFormData([]);
        $this->dispatch('$refresh');
    }

    protected function getHeaderActions(): array
    {
        $open = fn (): bool => $this->order()->isOpen();

        return [
            Action::make('addItems')->label('Add items')->icon(Heroicon::OutlinedPlus)
                ->visible(fn (): bool => $open() && Staff::canTakeOrders())
                ->modalWidth('4xl')
                ->schema([
                    OrderResource::linesRepeater(),
                    Toggle::make('send_to_kitchen')->label('Send to kitchen now (KOT)')->default(true),
                ])
                ->action(function (array $data): void {
                    $this->attempt(function () use ($data): void {
                        $lines = array_values(array_map(fn (array $l): array => [
                            'menu_item_id' => (int) $l['menu_item_id'], 'quantity' => (string) $l['quantity'], 'notes' => $l['notes'] ?? null,
                        ], $data['lines'] ?? []));
                        $this->service()->addItems($this->order(), $lines);
                        if ($data['send_to_kitchen'] ?? false) {
                            $this->service()->sendToKitchen($this->order(), Staff::user() ?? abort(403));
                        }
                    }, 'Items added');
                }),

            Action::make('kot')->label('Send to kitchen')->icon(Heroicon::OutlinedFire)->color('warning')
                ->visible(fn (): bool => $open() && Staff::canTakeOrders() && $this->order()->items()->where('status', 'new')->exists())
                ->action(function (): void {
                    $this->attempt(function (): void {
                        $kot = $this->service()->sendToKitchen($this->order(), Staff::user() ?? abort(403));
                        if ($kot) {
                            $this->js('window.open('.json_encode(URL::temporarySignedRoute('kot.print', now()->addDay(), ['kot' => $kot->id])).', "_blank")');
                        }
                    }, 'Sent to kitchen');
                }),

            Action::make('bill')->label('Bill & settle')->icon(Heroicon::OutlinedBanknotes)->color('success')
                ->visible(fn (): bool => $open() && Staff::canBill())
                ->modalWidth('2xl')->modalSubmitActionLabel('Generate bill')
                ->fillForm(fn (): array => [
                    'service_charge' => (float) Staff::restaurant()->service_charge_percent > 0,
                    'customer_name' => $this->order()->customer_name,
                    'customer_phone' => $this->order()->customer_phone,
                    'payments' => [['mode' => PaymentMode::Cash->value, 'amount' => null]],
                ])
                ->schema([
                    Grid::make(3)->schema([
                        Select::make('discount_type')->label('Discount')->options(['percent' => 'Percent %', 'amount' => 'Amount ₹'])->placeholder('No discount')->live(),
                        TextInput::make('discount_value')->label('Discount value')->numeric()->minValue(0)->live(debounce: 500)
                            ->visible(fn (Get $get): bool => filled($get('discount_type'))),
                        TextInput::make('coupon_code')->label('Coupon code')->maxLength(30)->live(debounce: 600)
                            ->visible(fn (): bool => Staff::feature('coupons'))
                            ->datalist(fn (): array => Coupon::query()->where('is_active', true)->orderBy('code')->limit(50)->pluck('code')->all()),
                        Toggle::make('service_charge')->label('Service charge ('.rtrim(rtrim((string) Staff::restaurant()->service_charge_percent, '0'), '.').'%)')->live()
                            ->visible(fn (): bool => (float) Staff::restaurant()->service_charge_percent > 0),
                    ]),
                    Placeholder::make('preview')->label('Bill')->content(fn (Get $get): HtmlString => $this->previewHtml($get)),
                    Grid::make(3)->schema([
                        TextInput::make('customer_name')->maxLength(120),
                        TextInput::make('customer_phone')->tel()->maxLength(20)->live(onBlur: true),
                        TextInput::make('customer_gstin')->label('Customer GSTIN')->length(15),
                    ]),
                    Placeholder::make('loyalty_info')->label('Loyalty')
                        ->visible(fn (): bool => Staff::restaurant()->loyalty_enabled)
                        ->content(fn (Get $get): string => $this->loyaltyText($get('customer_phone'))),
                    Repeater::make('payments')->label('Payment')->columns(3)->minItems(1)->maxItems(4)->addActionLabel('Split payment')
                        ->schema([
                            Select::make('mode')->options(PaymentMode::options())->default(PaymentMode::Cash->value)->required(),
                            TextInput::make('amount')->numeric()->minValue(0)->placeholder('Full amount'),
                            TextInput::make('reference')->placeholder('UPI / card ref (optional)')->maxLength(60),
                        ]),
                ])
                ->action(function (array $data): void {
                    try {
                        $payments = array_values(array_map(fn (array $p): array => [
                            'mode' => (string) $p['mode'],
                            'amount' => filled($p['amount'] ?? null) ? (string) $p['amount'] : null,
                            'reference' => $p['reference'] ?? null,
                        ], $data['payments'] ?? []));
                        if (count($payments) > 1) {
                            foreach ($payments as $p) {
                                if ($p['amount'] === null) {
                                    throw new DomainException('Enter the amount for each part of a split payment.');
                                }
                            }
                        }
                        $invoice = $this->service()->bill($this->order(), Staff::user() ?? abort(403), $data, $payments);
                        Notification::make()->success()->title('Bill '.$invoice->number.' · '.Money::format($invoice->grand_total))->send();
                        $this->js('window.open('.json_encode(URL::temporarySignedRoute('invoice.print', now()->addDays(7), ['invoice' => $invoice->id])).', "_blank")');
                        $this->refreshFormData([]);
                    } catch (DomainException $e) {
                        Notification::make()->danger()->title($e->getMessage())->send();
                    }
                }),

            Action::make('printBill')->label('Print bill')->icon(Heroicon::OutlinedPrinter)->color('gray')
                ->visible(fn (): bool => $this->order()->invoice !== null)
                ->url(fn (): ?string => $this->order()->invoice ? URL::temporarySignedRoute('invoice.print', now()->addDays(7), ['invoice' => $this->order()->invoice->id]) : null)
                ->openUrlInNewTab(),

            Action::make('mergedInto')->label('Open merged order')->icon(Heroicon::OutlinedArrowTopRightOnSquare)->color('gray')
                ->visible(fn (): bool => $this->order()->merged_into_order_id !== null)
                ->url(fn (): ?string => $this->order()->merged_into_order_id ? OrderResource::getUrl('view', ['record' => $this->order()->merged_into_order_id]) : null),

            ActionGroup::make([
                Action::make('mergeTables')->label('Merge tables')->icon(Heroicon::OutlinedArrowsPointingIn)
                    ->visible(fn (): bool => $open() && Staff::canTakeOrders() && Staff::feature('table_merge'))
                    ->modalDescription('Items and KOTs from the chosen orders move to this order, and their tables become free. You then make one bill here.')
                    ->modalSubmitActionLabel('Merge')
                    ->schema([
                        Select::make('order_ids')->label('Merge these open orders into this one')->multiple()->required()
                            ->options(fn (): array => Order::query()->where('status', Order::STATUS_OPEN)->whereKeyNot($this->order()->id)
                                ->with(['diningTable', 'activeItems'])->orderBy('id')->get()
                                ->mapWithKeys(fn (Order $o): array => [$o->id => $o->label().' · '.Money::format($o->itemTotal())])->all()),
                    ])
                    ->action(function (array $data): void {
                        $this->attempt(function () use ($data): void {
                            $this->service()->mergeOrders($this->order(), array_values(array_map('intval', (array) ($data['order_ids'] ?? []))));
                        }, 'Tables merged');
                        $this->getRecord()->refresh();
                    }),
                Action::make('moveTable')->label('Move to another table')->icon(Heroicon::OutlinedArrowsRightLeft)
                    ->visible(fn (): bool => $open() && Staff::canTakeOrders() && Staff::feature('table_merge') && $this->order()->type === OrderType::DineIn)
                    ->modalSubmitActionLabel('Move')
                    ->schema([
                        Select::make('dining_table_id')->label('Free table')->required()
                            ->options(fn (): array => DiningTable::query()->where('is_active', true)->whereDoesntHave('openOrder')
                                ->orderBy('sort')->orderBy('name')->pluck('name', 'id')->all()),
                    ])
                    ->action(function (array $data): void {
                        $this->attempt(function () use ($data): void {
                            $this->service()->moveTable($this->order(), (int) $data['dining_table_id']);
                        }, 'Order moved');
                        $this->getRecord()->refresh();
                    }),
                Action::make('cancelOrder')->label('Cancel order')->icon(Heroicon::OutlinedXCircle)->color('danger')
                    ->visible(fn (): bool => $open() && Staff::canBill())
                    ->requiresConfirmation()->modalDescription('All items are cancelled and the table is freed. This cannot be undone.')
                    ->action(fn () => $this->attempt(fn () => $this->service()->cancelOrder($this->order()), 'Order cancelled')),
            ]),
        ];
    }

    private function loyaltyText(?string $phone): string
    {
        $normal = Customer::normalisePhone($phone);
        if ($normal === null) {
            return 'Enter the 10-digit mobile number to give or use loyalty points.';
        }
        $c = Customer::query()->where('phone', $normal)->first();
        if (! $c) {
            return 'New customer. Points start with this bill.';
        }
        $value = app(CustomerLoyalty::class)->redeemableValue(Staff::restaurant(), $c);

        return $c->label().': '.$c->points_balance.' points, '.$c->visits.' visits. '
            .(Money::of($value)->isPositive() ? 'Can pay up to '.Money::format($value).' with a "Loyalty points" payment.' : 'Not enough points to use yet.');
    }

    private function previewHtml(Get $get): HtmlString
    {
        try {
            $t = $this->service()->preview($this->order(), [
                'discount_type' => $get('discount_type'),
                'discount_value' => filled($get('discount_value')) ? (string) $get('discount_value') : '0',
                'service_charge' => (bool) $get('service_charge'),
                'coupon_code' => $get('coupon_code'),
            ]);
        } catch (DomainException $e) {
            return new HtmlString('<span style="color:#dc2626">'.e($e->getMessage()).'</span>');
        }
        $row = fn (string $l, string $v, bool $b = false): string => '<tr><td style="padding:2px 12px 2px 0">'.($b ? '<b>'.e($l).'</b>' : e($l)).'</td><td style="text-align:right">'.($b ? '<b>'.e($v).'</b>' : e($v)).'</td></tr>';
        $html = '<table style="min-width:280px">'.$row('Item total', Money::format($t['item_total']));
        if (Money::of($t['bill_discount'])->isPositive()) {
            $html .= $row('Discount', '-'.Money::format($t['bill_discount']));
        }
        if (Money::of($t['coupon_discount'])->isPositive()) {
            $html .= $row('Coupon '.$t['coupon_code'], '-'.Money::format($t['coupon_discount']));
        }
        if (Money::of($t['service_charge'])->isPositive()) {
            $html .= $row('Service charge', Money::format($t['service_charge']));
        }
        $html .= $row('Taxable value', Money::format($t['taxable_value']));
        $html .= $row('CGST', Money::format($t['cgst'])).$row('SGST', Money::format($t['sgst']));
        if (! Money::of($t['round_off'])->isZero()) {
            $html .= $row('Round off', Money::format($t['round_off']));
        }
        $html .= $row('Total to pay', Money::format($t['grand_total']), true).'</table>';

        return new HtmlString($html);
    }
}
