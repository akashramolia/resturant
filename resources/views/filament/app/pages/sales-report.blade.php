@php
    use App\Support\Money;
    $r = $this->getReport();
    $types = ['dine_in' => 'Dine-in', 'takeaway' => 'Takeaway', 'delivery' => 'Delivery'];
    $cell = 'padding:.4rem .6rem; border-bottom:1px solid #e2e8f0';
    $num = $cell.'; text-align:right';
@endphp
<x-filament-panels::page>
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
        @foreach ([['Net sales', Money::format($r['net_sales'])], ['Bills', (string) $r['bills']], ['Average bill', Money::format($r['average_bill'])], ['Discount given', Money::format($r['discount'])], ['Service charge', Money::format($r['service_charge'])], ['GST (CGST + SGST)', Money::format($r['total_tax'])]] as [$label, $value])
            <x-filament::section>
                <div style="font-size:.8rem; opacity:.7">{{ $label }}</div>
                <div style="font-size:1.4rem; font-weight:700">{{ $value }}</div>
            </x-filament::section>
        @endforeach
    </div>

    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(320px, 1fr)); gap:1rem">
        <x-filament::section>
            <x-slot name="heading">Payment modes</x-slot>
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
            <x-slot name="heading">GST summary</x-slot>
            <table style="width:100%; border-collapse:collapse">
                <tr><th style="{{ $cell }}; text-align:left">GST rate</th><th style="{{ $num }}">Taxable</th><th style="{{ $num }}">CGST</th><th style="{{ $num }}">SGST</th></tr>
                @forelse ($r['gst_breakup'] as $g)
                    <tr><td style="{{ $cell }}">{{ rtrim(rtrim($g['rate'], '0'), '.') }}%</td><td style="{{ $num }}">{{ Money::format($g['taxable']) }}</td><td style="{{ $num }}">{{ Money::format($g['cgst']) }}</td><td style="{{ $num }}">{{ Money::format($g['sgst']) }}</td></tr>
                @empty
                    <tr><td colspan="4" style="{{ $cell }}">No bills in this period.</td></tr>
                @endforelse
                <tr style="font-weight:700"><td style="{{ $cell }}">Total</td><td style="{{ $num }}">{{ Money::format($r['taxable_value']) }}</td><td style="{{ $num }}">{{ Money::format($r['cgst']) }}</td><td style="{{ $num }}">{{ Money::format($r['sgst']) }}</td></tr>
            </table>
        </x-filament::section>

        <x-filament::section>
            <x-slot name="heading">By order type</x-slot>
            <table style="width:100%; border-collapse:collapse">
                <tr><th style="{{ $cell }}; text-align:left">Type</th><th style="{{ $num }}">Bills</th><th style="{{ $num }}">Amount</th></tr>
                @forelse ($r['by_type'] as $t)
                    <tr><td style="{{ $cell }}">{{ $types[$t['type']] ?? $t['type'] }}</td><td style="{{ $num }}">{{ $t['bills'] }}</td><td style="{{ $num }}">{{ Money::format($t['amount']) }}</td></tr>
                @empty
                    <tr><td colspan="3" style="{{ $cell }}">No bills in this period.</td></tr>
                @endforelse
            </table>
        </x-filament::section>

        <x-filament::section>
            <x-slot name="heading">Sales by hour</x-slot>
            <table style="width:100%; border-collapse:collapse">
                <tr><th style="{{ $cell }}; text-align:left">Hour</th><th style="{{ $num }}">Bills</th><th style="{{ $num }}">Amount</th></tr>
                @forelse ($r['hourly'] as $h)
                    <tr><td style="{{ $cell }}">{{ \Carbon\Carbon::createFromTime($h['hour'])->format('h A') }} – {{ \Carbon\Carbon::createFromTime(($h['hour'] + 1) % 24)->format('h A') }}</td><td style="{{ $num }}">{{ $h['bills'] }}</td><td style="{{ $num }}">{{ Money::format($h['amount']) }}</td></tr>
                @empty
                    <tr><td colspan="3" style="{{ $cell }}">No bills in this period.</td></tr>
                @endforelse
            </table>
        </x-filament::section>
    </div>

    <x-filament::section>
        <x-slot name="heading">Item-wise sales (top 20)</x-slot>
        <table style="width:100%; border-collapse:collapse">
            <tr><th style="{{ $cell }}; text-align:left">Item</th><th style="{{ $num }}">Quantity</th><th style="{{ $num }}">Amount</th></tr>
            @forelse ($r['top_items'] as $i)
                <tr><td style="{{ $cell }}">{{ $i['name'] }}</td><td style="{{ $num }}">{{ $i['quantity'] }}</td><td style="{{ $num }}">{{ Money::format($i['amount']) }}</td></tr>
            @empty
                <tr><td colspan="3" style="{{ $cell }}">No items sold in this period.</td></tr>
            @endforelse
        </table>
    </x-filament::section>
</x-filament-panels::page>
