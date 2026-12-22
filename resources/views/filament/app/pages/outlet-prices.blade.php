@php
    $labels = $this->getRowLabels();
    $missing = $this->getMissingOutlets();
    $cell = 'padding:.5rem .6rem; border-bottom:1px solid #e2e8f0';
@endphp
<x-filament-panels::page>
    <x-filament::section>
        <label style="display:flex; flex-direction:column; gap:.3rem; font-size:.85rem; max-width:28rem">Dish
            <select wire:model.live="itemId" style="padding:.45rem; border:1px solid #cbd5e1; border-radius:8px; color:#0f172a">
                <option value="">Pick a dish from this outlet's menu</option>
                @foreach ($this->itemOptions() as $id => $name)
                    <option value="{{ $id }}">{{ $name }}</option>
                @endforeach
            </select>
        </label>
        <p style="font-size:.8rem; opacity:.7; margin-top:.5rem">A dish shows in other outlets once the menu has been copied there with Outlets → Copy menu.</p>
    </x-filament::section>

    @if ($labels !== [])
        <x-filament::section>
            <x-slot name="heading">Price and availability by outlet</x-slot>
            <form wire:submit="save">
                <table style="width:100%; border-collapse:collapse">
                    <tr><th style="{{ $cell }}; text-align:left">Outlet</th><th style="{{ $cell }}; text-align:left">Dish name there</th><th style="{{ $cell }}; text-align:left">Price ₹</th><th style="{{ $cell }}; text-align:left">Available</th></tr>
                    @foreach ($labels as $row)
                        <tr wire:key="price-{{ $row['id'] }}">
                            <td style="{{ $cell }}">{{ $row['outlet'] }}</td>
                            <td style="{{ $cell }}">{{ $row['name'] }}</td>
                            <td style="{{ $cell }}"><input type="number" step="0.01" min="0" wire:model="rows.{{ $row['id'] }}.price" style="width:8rem; padding:.35rem; border:1px solid #cbd5e1; border-radius:8px; color:#0f172a"></td>
                            <td style="{{ $cell }}"><input type="checkbox" wire:model="rows.{{ $row['id'] }}.is_available"></td>
                        </tr>
                    @endforeach
                </table>
                <div style="margin-top:1rem">
                    <x-filament::button type="submit">Save prices</x-filament::button>
                </div>
            </form>
        </x-filament::section>
    @endif

    @if ($missing !== [])
        <x-filament::section>
            <div style="font-size:.85rem">Not on the menu yet at: {{ implode(', ', $missing) }}.</div>
        </x-filament::section>
    @endif
</x-filament-panels::page>
