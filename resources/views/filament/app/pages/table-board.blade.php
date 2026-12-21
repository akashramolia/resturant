<x-filament-panels::page>
    <div wire:poll.15s>
        @php $waiting = $this->pendingSelfOrders(); @endphp
        @if ($waiting > 0)
            <a href="{{ $this->selfOrdersUrl() }}" style="display:block; margin-bottom:1rem; padding:.75rem 1rem; border-radius:10px; background:#fff7ed; border:2px solid #EA8B0F; color:#9a3412; font-weight:600; text-decoration:none">
                {{ $waiting }} customer {{ $waiting === 1 ? 'order is' : 'orders are' }} waiting from QR codes or the kiosk. Tap to accept.
            </a>
        @endif
        <div style="display:flex; gap:1rem; align-items:center; margin-bottom:1rem; flex-wrap:wrap">
            <x-filament::button tag="a" :href="$this->newOrderUrl()" icon="heroicon-o-plus-circle">New takeaway / delivery order</x-filament::button>
            <span style="display:inline-flex; align-items:center; gap:.4rem"><span style="width:14px;height:14px;border-radius:4px;background:#dcfce7;border:1px solid #16a34a"></span> Free</span>
            <span style="display:inline-flex; align-items:center; gap:.4rem"><span style="width:14px;height:14px;border-radius:4px;background:#ffedd5;border:1px solid #ea580c"></span> Occupied</span>
        </div>

        @php $tables = $this->getTables(); @endphp
        @if (count($tables) === 0)
            <x-filament::section>
                No tables yet. Add them in Settings → Tables.
            </x-filament::section>
        @else
            <div style="display:grid; grid-template-columns:repeat(auto-fill, minmax(150px, 1fr)); gap:.9rem">
                @foreach ($tables as $t)
                    @php $busy = $t['order_id'] !== null; @endphp
                    <a href="{{ $t['url'] }}" style="display:block; text-decoration:none; color:inherit; border-radius:12px; padding:1rem; min-height:110px;
                        background:{{ $busy ? '#ffedd5' : '#dcfce7' }}; border:2px solid {{ $busy ? '#ea580c' : '#16a34a' }}; color:#0f172a">
                        <div style="font-size:1.35rem; font-weight:700">{{ $t['name'] }}</div>
                        <div style="font-size:.8rem; opacity:.75">{{ $t['area'] ? $t['area'].' · ' : '' }}{{ $t['seats'] }} seats</div>
                        @if ($busy)
                            <div style="margin-top:.5rem; font-weight:600">Order #{{ $t['order_no'] }} · {{ $t['amount'] }}</div>
                            <div style="font-size:.8rem; opacity:.75">{{ $t['since'] }}</div>
                        @else
                            <div style="margin-top:.5rem; font-size:.9rem">Tap to start order</div>
                        @endif
                    </a>
                @endforeach
            </div>
        @endif

        @php $counter = $this->getCounterOrders(); @endphp
        @if (count($counter))
            <x-filament::section style="margin-top:1.5rem">
                <x-slot name="heading">Open takeaway and delivery orders</x-slot>
                <div style="display:flex; flex-wrap:wrap; gap:.6rem">
                    @foreach ($counter as $c)
                        <x-filament::button tag="a" :href="$c['url']" color="gray">{{ $c['label'] }} · {{ $c['amount'] }}</x-filament::button>
                    @endforeach
                </div>
            </x-filament::section>
        @endif
    </div>
</x-filament-panels::page>
