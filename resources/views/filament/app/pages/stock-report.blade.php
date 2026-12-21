@php
    use App\Support\Money;
    $r = $this->getReport();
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
        <x-filament::button size="sm" color="gray" icon="heroicon-o-printer" onclick="window.print()">Print</x-filament::button>
    </div>

    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(170px, 1fr)); gap:1rem">
        @foreach ([['Material used (at cost)', Money::format($r['used_value'])], ['Purchases', Money::format($r['purchases_total'])], ['Closing stock value', Money::format($r['closing_value'])], ['Low on stock', (string) $r['low_count']]] as [$label, $value])
            <x-filament::section>
                <div style="font-size:.8rem; opacity:.7">{{ $label }}</div>
                <div style="font-size:1.4rem; font-weight:700">{{ $value }}</div>
            </x-filament::section>
        @endforeach
    </div>

    <x-filament::section>
        <x-slot name="heading">Stock from {{ \Carbon\Carbon::parse($r['from'])->format('d-m-Y') }} to {{ \Carbon\Carbon::parse($r['to'])->format('d-m-Y') }}</x-slot>
        <div style="overflow-x:auto">
            <table style="width:100%; border-collapse:collapse">
                <tr>
                    <th style="{{ $cell }}; text-align:left">Raw material</th>
                    <th style="{{ $num }}">Opening</th>
                    <th style="{{ $num }}">Received</th>
                    <th style="{{ $num }}">Used in sales</th>
                    <th style="{{ $num }}">Wasted</th>
                    <th style="{{ $num }}">Count difference</th>
                    <th style="{{ $num }}">Closing</th>
                    <th style="{{ $num }}">Used value</th>
                </tr>
                @forelse ($r['rows'] as $row)
                    <tr @if ($row['is_low']) style="color:#dc2626" @endif>
                        <td style="{{ $cell }}">{{ $row['name'] }} <span style="opacity:.6">({{ $row['unit'] }})</span>@if ($row['is_low']) <strong>· low</strong>@endif</td>
                        <td style="{{ $num }}">{{ $row['opening'] }}</td>
                        <td style="{{ $num }}">{{ $row['purchased'] }}</td>
                        <td style="{{ $num }}">{{ $row['used'] }}</td>
                        <td style="{{ $num }}">{{ $row['wasted'] }}</td>
                        <td style="{{ $num }}">{{ $row['adjusted'] }}</td>
                        <td style="{{ $num }}; font-weight:700">{{ $row['closing'] }}</td>
                        <td style="{{ $num }}">{{ Money::format($row['used_value']) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8" style="{{ $cell }}">No raw materials yet. Add them under Inventory, Raw materials.</td></tr>
                @endforelse
            </table>
        </div>
    </x-filament::section>
</x-filament-panels::page>
