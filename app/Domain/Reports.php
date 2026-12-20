<?php

declare(strict_types=1);

namespace App\Domain;

use App\Enums\ItemStatus;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\Order;
use App\Models\OrderItem;
use App\Support\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/** Sales reports for the current restaurant. Same numbers in the web panel and the API. */
final class Reports
{
    /**
     * @return array{from: string, to: string, bills: int, gross_sales: string, discount: string, service_charge: string, taxable_value: string, cgst: string, sgst: string, total_tax: string, net_sales: string, average_bill: string, payment_modes: list<array{mode: string, amount: string, count: int}>, gst_breakup: list<array{rate: string, taxable: string, cgst: string, sgst: string}>, top_items: list<array{name: string, quantity: string, amount: string}>, by_type: list<array{type: string, bills: int, amount: string}>, hourly: list<array{hour: int, bills: int, amount: string}>, open_orders: int}
     */
    public function summary(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $start = $from->startOfDay();
        $end = $to->endOfDay();
        $invoices = Invoice::query()->with('order')->where('status', Invoice::STATUS_PAID)
            ->whereBetween('invoice_date', [$start, $end])->get();

        $sum = fn (string $f): BigDecimal => $invoices->reduce(fn (BigDecimal $c, Invoice $i) => $c->plus(Money::of($i->getAttribute($f))), BigDecimal::zero());
        $grand = $sum('grand_total');
        $cgst = $sum('cgst');
        $sgst = $sum('sgst');
        $count = $invoices->count();

        $modes = [];
        $payments = InvoicePayment::query()->whereIn('invoice_id', $invoices->pluck('id'))->get();
        foreach ($payments as $p) {
            $m = $modes[$p->mode] ?? ['amount' => BigDecimal::zero(), 'count' => 0];
            $modes[$p->mode] = ['amount' => $m['amount']->plus(Money::of($p->amount)), 'count' => $m['count'] + 1];
        }

        $gst = [];
        foreach ($invoices as $inv) {
            foreach ((array) $inv->tax_breakup as $row) {
                $r = (string) $row['rate'];
                $g = $gst[$r] ?? ['taxable' => BigDecimal::zero(), 'cgst' => BigDecimal::zero(), 'sgst' => BigDecimal::zero()];
                $gst[$r] = [
                    'taxable' => $g['taxable']->plus(Money::of($row['taxable'])),
                    'cgst' => $g['cgst']->plus(Money::of($row['cgst'])),
                    'sgst' => $g['sgst']->plus(Money::of($row['sgst'])),
                ];
            }
        }
        ksort($gst, SORT_NUMERIC);

        $items = [];
        $orderIds = $invoices->pluck('order_id');
        foreach (OrderItem::query()->whereIn('order_id', $orderIds)->where('status', '!=', ItemStatus::Cancelled->value)->get() as $it) {
            $k = $it->name;
            $cur = $items[$k] ?? ['quantity' => BigDecimal::zero(), 'amount' => BigDecimal::zero()];
            $items[$k] = [
                'quantity' => $cur['quantity']->plus(Money::of($it->quantity)),
                'amount' => $cur['amount']->plus(Money::of($it->price)->multipliedBy(Money::of($it->quantity))),
            ];
        }
        uasort($items, fn ($a, $b) => $b['amount']->compareTo($a['amount']));

        $types = [];
        $hours = [];
        foreach ($invoices as $inv) {
            $t = $inv->order?->type?->value ?? 'dine_in';
            $types[$t] = ['bills' => ($types[$t]['bills'] ?? 0) + 1, 'amount' => ($types[$t]['amount'] ?? BigDecimal::zero())->plus(Money::of($inv->grand_total))];
            $h = (int) $inv->invoice_date->format('G');
            $hours[$h] = ['bills' => ($hours[$h]['bills'] ?? 0) + 1, 'amount' => ($hours[$h]['amount'] ?? BigDecimal::zero())->plus(Money::of($inv->grand_total))];
        }
        ksort($hours);

        return [
            'from' => $start->toDateString(),
            'to' => $end->toDateString(),
            'bills' => $count,
            'gross_sales' => Money::str($sum('item_total')),
            'discount' => Money::str($sum('discount_amount')),
            'service_charge' => Money::str($sum('service_charge')),
            'taxable_value' => Money::str($sum('taxable_value')),
            'cgst' => Money::str($cgst),
            'sgst' => Money::str($sgst),
            'total_tax' => Money::str($cgst->plus($sgst)),
            'net_sales' => Money::str($grand),
            'average_bill' => $count ? Money::str($grand->dividedBy($count, 2, RoundingMode::HalfUp)) : '0.00',
            'payment_modes' => array_values(array_map(fn ($m, $k) => ['mode' => (string) $k, 'amount' => Money::str($m['amount']), 'count' => $m['count']], $modes, array_keys($modes))),
            'gst_breakup' => array_values(array_map(fn ($g, $r) => ['rate' => (string) $r, 'taxable' => Money::str($g['taxable']), 'cgst' => Money::str($g['cgst']), 'sgst' => Money::str($g['sgst'])], $gst, array_keys($gst))),
            'top_items' => array_slice(array_values(array_map(fn ($v, $k) => ['name' => (string) $k, 'quantity' => rtrim(rtrim((string) $v['quantity'], '0'), '.'), 'amount' => Money::str($v['amount'])], $items, array_keys($items))), 0, 20),
            'by_type' => array_values(array_map(fn ($v, $k) => ['type' => (string) $k, 'bills' => $v['bills'], 'amount' => Money::str($v['amount'])], $types, array_keys($types))),
            'hourly' => array_values(array_map(fn ($v, $k) => ['hour' => (int) $k, 'bills' => $v['bills'], 'amount' => Money::str($v['amount'])], $hours, array_keys($hours))),
            'open_orders' => Order::query()->where('status', Order::STATUS_OPEN)->count(),
        ];
    }
}
