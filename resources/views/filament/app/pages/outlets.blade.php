@php
    use App\Support\Money;
    $r = $this->getReport();
    $current = $this->currentOutletId();
    $cell = 'padding:.4rem .6rem; border-bottom:1px solid #e2e8f0';
    $num = $cell.'; text-align:right';
@endphp
<x-filament-panels::page>
    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(230px, 1fr)); gap:1rem">
        @foreach ($r['outlets'] as $o)
            <x-filament::section>
                <div style="display:flex; justify-content:space-between; align-items:start; gap:.5rem">
                    <div>
                        <div style="font-weight:700">{{ $o['outlet'] }}</div>
                        <div style="font-size:.8rem; opacity:.7">{{ $o['city'] }}</div>
                    </div>
                    @if ($o['outlet_id'] === $current)
                        <x-filament::badge color="success">Working here</x-filament::badge>
                    @endif
                </div>
                <div style="font-size:1.3rem; font-weight:700; margin-top:.5rem">{{ Money::format($o['net_sales']) }}</div>
                <div style="font-size:.8rem; opacity:.7">{{ $o['bills'] }} bills · {{ $o['open_orders'] }} open orders</div>
                @if ($o['outlet_id'] !== $current)
                    <div style="margin-top:.75rem">
                        <x-filament::button size="sm" wire:click="switchTo({{ $o['outlet_id'] }})">Switch to this outlet</x-filament::button>
                    </div>
                @endif
            </x-filament::section>
        @endforeach
    </div>

    <div style="display:flex; flex-wrap:wrap; gap:.75rem; align-items:end">
        <label style="display:flex; flex-direction:column; font-size:.85rem">From
            <input type="date" wire:model.live="from" style="padding:.4rem; border:1px solid #cbd5e1; border-radius:8px; color:#0f172a">
        </label>
        <label style="display:flex; flex-direction:column; font-size:.85rem">To
            <input type="date" wire:model.live="to" style="padding:.4rem; border:1px solid #cbd5e1; border-radius:8px; color:#0f172a">
        </label>
        <x-filament::button size="sm" color="gray" wire:click="setRange('today')">Today</x-filament::button>
        <x-filament::button size="sm" color="gray" wire:click="setRange('yesterday')">Yesterday</x-filament::button>
        <x-filament::button size="sm" color="gray" wire:click="setRange('week')">This week</x-filament::button>
        <x-filament::button size="sm" color="gray" wire:click="setRange('month')">This month</x-filament::button>
    </div>

    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(170px, 1fr)); gap:1rem">
        @foreach ([['Net sales, all outlets', Money::format($r['totals']['net_sales'])], ['Bills', (string) $r['totals']['bills']], ['Average bill', Money::format($r['totals']['average_bill'])], ['Discount given', Money::format($r['totals']['discount'])], ['GST (CGST + SGST)', Money::format($r['totals']['total_tax'])]] as [$label, $value])
            <x-filament::section>
                <div style="font-size:.8rem; opacity:.7">{{ $label }}</div>
                <div style="font-size:1.4rem; font-weight:700">{{ $value }}</div>
            </x-filament::section>
        @endforeach
    </div>

    <x-filament::section>
        <x-slot name="heading">Sales by outlet</x-slot>
        <table style="width:100%; border-collapse:collapse">
            <tr><th style="{{ $cell }}; text-align:left">Outlet</th><th style="{{ $num }}">Bills</th><th style="{{ $num }}">Net sales</th><th style="{{ $num }}">Average bill</th><th style="{{ $num }}">Discount</th><th style="{{ $num }}">GST</th></tr>
            @foreach ($r['outlets'] as $o)
                <tr><td style="{{ $cell }}">{{ $o['outlet'] }}</td><td style="{{ $num }}">{{ $o['bills'] }}</td><td style="{{ $num }}">{{ Money::format($o['net_sales']) }}</td><td style="{{ $num }}">{{ Money::format($o['average_bill']) }}</td><td style="{{ $num }}">{{ Money::format($o['discount']) }}</td><td style="{{ $num }}">{{ Money::format($o['total_tax']) }}</td></tr>
            @endforeach
            <tr style="font-weight:700"><td style="{{ $cell }}">All outlets</td><td style="{{ $num }}">{{ $r['totals']['bills'] }}</td><td style="{{ $num }}">{{ Money::format($r['totals']['net_sales']) }}</td><td style="{{ $num }}">{{ Money::format($r['totals']['average_bill']) }}</td><td style="{{ $num }}">{{ Money::format($r['totals']['discount']) }}</td><td style="{{ $num }}">{{ Money::format($r['totals']['total_tax']) }}</td></tr>
        </table>
    </x-filament::section>

    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(320px, 1fr)); gap:1rem">
        <x-filament::section>
            <x-slot name="heading">Payment modes, all outlets</x-slot>
            <table style="width:100%; border-collapse:collapse">
                <tr><th style="{{ $cell }}; text-align:left">Mode</th><th style="{{ $num }}">Payments</th><th style="{{ $num }}">Amount</th></tr>
                @forelse ($r['payment_modes'] as $m)
                    <tr><td style="{{ $cell }}">{{ strtoupper($m['mode']) }}</td><td style="{{ $num }}">{{ $m['count'] }}</td><td style="{{ $num }}">{{ Money::format($m['amount']) }}</td></tr>
                @empty
                    <tr><td colspan="3" style="{{ $cell }}">No bills in this period.</td></tr>
                @endforelse
            </table>
        </x-filament::section>

        <x-filament::section>
            <x-slot name="heading">Best sellers, all outlets</x-slot>
            <table style="width:100%; border-collapse:collapse">
                <tr><th style="{{ $cell }}; text-align:left">Item</th><th style="{{ $num }}">Quantity</th><th style="{{ $num }}">Amount</th></tr>
                @forelse ($r['top_items'] as $i)
                    <tr><td style="{{ $cell }}">{{ $i['name'] }}</td><td style="{{ $num }}">{{ $i['quantity'] }}</td><td style="{{ $num }}">{{ Money::format($i['amount']) }}</td></tr>
                @empty
                    <tr><td colspan="3" style="{{ $cell }}">No items sold in this period.</td></tr>
                @endforelse
            </table>
        </x-filament::section>
    </div>
</x-filament-panels::page>
