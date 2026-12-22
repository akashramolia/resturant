<?php

declare(strict_types=1);

namespace App\Domain\Chain;

use App\Domain\Reports;
use App\Models\Restaurant;
use App\Support\CurrentRestaurant;
use App\Support\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * Combined and per-outlet sales for a chain. Each outlet's numbers come from the same
 * Reports::summary the single-outlet report uses, so the totals always match.
 */
final class ChainReports
{
    private const SUM_FIELDS = ['gross_sales', 'discount', 'service_charge', 'taxable_value', 'cgst', 'sgst', 'total_tax', 'net_sales'];

    public function __construct(private readonly Reports $reports, private readonly CurrentRestaurant $current) {}

    /**
     * @param  list<int>  $outletIds
     * @return array{from: string, to: string, outlets: list<array<string, mixed>>, totals: array<string, mixed>, payment_modes: list<array{mode: string, amount: string, count: int}>, top_items: list<array{name: string, quantity: string, amount: string}>}
     */
    public function summary(array $outletIds, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $restaurants = Restaurant::query()->whereIn('id', $outletIds)->orderBy('name')->get();

        $rows = [];
        $totals = array_fill_keys(self::SUM_FIELDS, BigDecimal::zero());
        $bills = 0;
        $open = 0;
        $modes = [];
        $items = [];

        foreach ($restaurants as $r) {
            $s = $this->current->runAs($r->id, fn (): array => $this->reports->summary($from, $to));
            $rows[] = [
                'outlet_id' => $r->id,
                'outlet' => $r->name,
                'city' => $r->city,
                'bills' => $s['bills'],
                'net_sales' => $s['net_sales'],
                'gross_sales' => $s['gross_sales'],
                'discount' => $s['discount'],
                'total_tax' => $s['total_tax'],
                'average_bill' => $s['average_bill'],
                'open_orders' => $s['open_orders'],
            ];
            foreach (self::SUM_FIELDS as $f) {
                $totals[$f] = $totals[$f]->plus(Money::of($s[$f]));
            }
            $bills += $s['bills'];
            $open += $s['open_orders'];
            foreach ($s['payment_modes'] as $m) {
                $cur = $modes[$m['mode']] ?? ['amount' => BigDecimal::zero(), 'count' => 0];
                $modes[$m['mode']] = ['amount' => $cur['amount']->plus(Money::of($m['amount'])), 'count' => $cur['count'] + $m['count']];
            }
            // Reports gives the top 20 per outlet; good enough to rank the chain's best sellers.
            foreach ($s['top_items'] as $i) {
                $cur = $items[$i['name']] ?? ['quantity' => BigDecimal::zero(), 'amount' => BigDecimal::zero()];
                $items[$i['name']] = ['quantity' => $cur['quantity']->plus(Money::of($i['quantity'])), 'amount' => $cur['amount']->plus(Money::of($i['amount']))];
            }
        }
        uasort($items, fn ($a, $b) => $b['amount']->compareTo($a['amount']));
        $net = $totals['net_sales'];

        return [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'outlets' => $rows,
            'totals' => [
                'bills' => $bills,
                ...array_map(fn (BigDecimal $v): string => Money::str($v), $totals),
                'average_bill' => $bills ? Money::str($net->dividedBy($bills, 2, RoundingMode::HalfUp)) : '0.00',
                'open_orders' => $open,
            ],
            'payment_modes' => array_values(array_map(fn ($m, $k) => ['mode' => (string) $k, 'amount' => Money::str($m['amount']), 'count' => $m['count']], $modes, array_keys($modes))),
            'top_items' => array_slice(array_values(array_map(fn ($v, $k) => [
                'name' => (string) $k,
                'quantity' => rtrim(rtrim((string) $v['quantity'], '0'), '.'),
                'amount' => Money::str($v['amount']),
            ], $items, array_keys($items))), 0, 20),
        ];
    }
}
