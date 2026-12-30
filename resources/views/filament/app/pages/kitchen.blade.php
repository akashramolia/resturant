<x-filament-panels::page>
    <div wire:poll.10s>
        @php $kots = $this->getKots(); @endphp
        @if ($kots->isEmpty())
            <x-filament::section>Nothing to cook right now.</x-filament::section>
        @else
            <div style="display:grid; grid-template-columns:repeat(auto-fill, minmax(260px, 1fr)); gap:1rem">
                @foreach ($kots as $k)
                    @php
                        $color = match ($k->status) { 'pending' => '#f59e0b', 'preparing' => '#3b82f6', 'ready' => '#16a34a', default => '#64748b' };
                        $mins = (int) $k->created_at?->diffInMinutes(now());
                    @endphp
                    <div style="border-radius:12px; border:2px solid {{ $color }}; overflow:hidden; background:white; color:#0f172a">
                        <div style="background:{{ $color }}; color:white; padding:.6rem .9rem; display:flex; justify-content:space-between; align-items:center">
                            <div style="font-weight:700">KOT #{{ $k->number }}@if ($k->order->token_number) · Token {{ $k->order->token_number }}@endif</div>
                            <div style="font-size:.85rem">{{ $k->order->diningTable ? 'Table '.$k->order->diningTable->name : $k->order->type?->label() }} · {{ $mins }} min</div>
                        </div>
                        <div style="padding:.6rem .9rem">
                            @foreach ($k->items as $i)
                                @php $st = $i->status->value; @endphp
                                <div style="display:flex; justify-content:space-between; align-items:center; padding:.35rem 0; border-bottom:1px dashed #e2e8f0; {{ $st === 'cancelled' ? 'text-decoration:line-through; opacity:.5' : '' }}">
                                    <div>
                                        <span style="font-weight:700">{{ $i->qtyLabel() }} ×</span> {{ $i->name }}
                                        @if ($i->notes)<div style="font-size:.8rem; font-style:italic; color:#b45309">{{ $i->notes }}</div>@endif
                                    </div>
                                    @if ($st !== 'cancelled' && $st !== 'served')
                                        @if ($st === 'ready')
                                            <span style="font-size:.75rem; color:#16a34a; font-weight:600">READY</span>
                                        @else
                                            <button type="button" wire:click="setItem({{ $i->id }}, 'ready')" style="font-size:.75rem; padding:.2rem .5rem; border-radius:6px; border:1px solid #16a34a; color:#16a34a; background:white">Ready</button>
                                        @endif
                                    @endif
                                </div>
                            @endforeach
                            @if ($k->order->notes)
                                <div style="font-size:.8rem; font-style:italic; margin-top:.4rem">Note: {{ $k->order->notes }}</div>
                            @endif
                            <div style="display:flex; gap:.5rem; margin-top:.7rem">
                                @if ($k->status === 'pending')
                                    <x-filament::button size="sm" color="info" wire:click="setKot({{ $k->id }}, 'preparing')">Start</x-filament::button>
                                @endif
                                @if ($k->status !== 'ready')
                                    <x-filament::button size="sm" color="success" wire:click="setKot({{ $k->id }}, 'ready')">All ready</x-filament::button>
                                @else
                                    <x-filament::button size="sm" color="gray" wire:click="setKot({{ $k->id }}, 'served')">Served</x-filament::button>
                                @endif
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</x-filament-panels::page>
