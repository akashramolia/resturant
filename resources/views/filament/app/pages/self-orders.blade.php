<x-filament-panels::page>
    @php $setup = $this->getSetup(); @endphp

    @if (! $setup['qr'] && ! $setup['kiosk'])
        <x-filament::section>
            QR table ordering and the kiosk are switched off.
            @if ($setup['can_manage'])
                Turn them on in Settings → Restaurant &amp; bill, under "QR and kiosk ordering".
            @else
                The owner or a manager can turn them on.
            @endif
        </x-filament::section>
    @endif

    <div style="display:flex; gap:.75rem; flex-wrap:wrap; align-items:center">
        @if ($setup['qr'])
            <x-filament::button tag="a" :href="$setup['print_url']" target="_blank" icon="heroicon-o-printer" color="gray">Print table QR codes</x-filament::button>
        @endif
        @if ($setup['kiosk_url'])
            <x-filament::button tag="a" :href="$setup['kiosk_url']" target="_blank" icon="heroicon-o-device-tablet" color="gray">Open kiosk</x-filament::button>
        @endif
        @if ($setup['can_manage'] && $setup['qr'])
            <x-filament::button color="gray" size="sm" wire:click="newTableCodes" wire:confirm="Make new QR codes for every table? The printed codes will stop working until you print and stick the new ones.">New table QR codes</x-filament::button>
        @endif
        @if ($setup['can_manage'] && $setup['kiosk'])
            <x-filament::button color="gray" size="sm" wire:click="newKioskLink" wire:confirm="Make a new kiosk link? The kiosk tablet must open the new link.">New kiosk link</x-filament::button>
        @endif
    </div>

    <div wire:poll.10s>
        @php $pending = $this->getPending(); @endphp
        @if ($pending->isEmpty())
            <x-filament::section>No customer orders waiting.</x-filament::section>
        @else
            <div style="display:grid; grid-template-columns:repeat(auto-fill, minmax(280px, 1fr)); gap:1rem">
                @foreach ($pending as $s)
                    @php $mins = (int) $s->created_at?->diffInMinutes(now()); @endphp
                    <div style="border-radius:12px; border:2px solid #EA8B0F; overflow:hidden; background:white; color:#0f172a">
                        <div style="background:#EA8B0F; color:white; padding:.6rem .9rem; display:flex; justify-content:space-between; align-items:center; gap:.5rem">
                            <div style="font-weight:700">{{ $s->label() }}</div>
                            <div style="font-size:.85rem; white-space:nowrap">{{ $mins }} min</div>
                        </div>
                        <div style="padding:.6rem .9rem">
                            @foreach ($s->items as $i)
                                <div style="padding:.3rem 0; border-bottom:1px dashed #e2e8f0">
                                    <span style="font-weight:700">{{ $i->qtyLabel() }} ×</span> {{ $i->name }}
                                    @if ($i->notes)<div style="font-size:.8rem; font-style:italic; color:#b45309">{{ $i->notes }}</div>@endif
                                </div>
                            @endforeach
                            @if ($s->notes)
                                <div style="font-size:.85rem; font-style:italic; margin-top:.4rem">Note: {{ $s->notes }}</div>
                            @endif
                            @if ($s->customer_phone)
                                <div style="font-size:.85rem; margin-top:.3rem">Phone: {{ $s->customer_phone }}</div>
                            @endif
                            <div style="font-weight:600; margin-top:.5rem">{{ $this->total($s) }} <span style="font-weight:400; font-size:.8rem; color:#64748b">at menu prices</span></div>
                            <div style="display:flex; gap:.5rem; margin-top:.7rem; flex-wrap:wrap">
                                <x-filament::button size="sm" color="success" wire:click="accept({{ $s->id }}, true)">Accept &amp; send to kitchen</x-filament::button>
                                <x-filament::button size="sm" color="gray" wire:click="accept({{ $s->id }}, false)">Accept only</x-filament::button>
                                <x-filament::button size="sm" color="danger" wire:click="reject({{ $s->id }})" wire:confirm="Reject {{ $s->code() }}? The customer will be asked to talk to the staff.">Reject</x-filament::button>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif

        @php $recent = $this->getRecent(); @endphp
        @if ($recent->isNotEmpty())
            <x-filament::section style="margin-top:1.5rem">
                <x-slot name="heading">Handled today</x-slot>
                <div style="display:flex; flex-direction:column; gap:.35rem">
                    @foreach ($recent as $s)
                        <div style="display:flex; justify-content:space-between; gap:.75rem; flex-wrap:wrap">
                            <span>{{ $s->label() }} · {{ ucfirst($s->status) }}@if ($s->handler) by {{ $s->handler->name }}@endif</span>
                            @if ($url = $this->orderUrl($s))
                                <a href="{{ $url }}" style="color:#1B27C1">Open order</a>
                            @endif
                        </div>
                    @endforeach
                </div>
            </x-filament::section>
        @endif
    </div>
</x-filament-panels::page>
