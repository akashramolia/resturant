<x-filament-panels::page>
    @php $setup = $this->getSetup(); @endphp

    @if (! $setup['enabled'])
        <x-filament::section>
            Token numbers are switched off.
            @if ($setup['can_manage'])
                Turn them on in Settings → Restaurant &amp; bill, under "Token numbers and queue screen".
            @else
                The owner or a manager can turn them on.
            @endif
        </x-filament::section>
    @else
        <div style="display:flex; gap:.75rem; flex-wrap:wrap; align-items:center">
            <x-filament::button tag="a" :href="$setup['display_url']" target="_blank" icon="heroicon-o-tv" color="gray">Open customer screen</x-filament::button>
            @if ($setup['can_manage'])
                <x-filament::button color="gray" size="sm" wire:click="newDisplayLink" wire:confirm="Make a new customer screen link? The screen must open the new link.">New screen link</x-filament::button>
            @endif
        </div>
    @endif

    <div wire:poll.5s>
        @php $board = $this->getBoard(); $collected = $this->getCollected(); @endphp
        <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(300px, 1fr)); gap:1rem">
            @foreach (['preparing' => ['Preparing', '#f59e0b'], 'ready' => ['Ready to collect', '#16a34a']] as $key => [$heading, $color])
                <x-filament::section :heading="$heading.' ('.$board[$key]->count().')'">
                    @if ($board[$key]->isEmpty())
                        <div style="color:#64748b">No tokens.</div>
                    @else
                        <div style="display:grid; grid-template-columns:repeat(auto-fill, minmax(130px, 1fr)); gap:.75rem">
                            @foreach ($board[$key] as $o)
                                @php $mins = (int) ($key === 'ready' ? $o->token_ready_at : $o->created_at)?->diffInMinutes(now()); @endphp
                                <div style="border:2px solid {{ $color }}; border-radius:12px; padding:.6rem; text-align:center; background:white; color:#0f172a">
                                    <div style="font-size:2rem; font-weight:800; color:{{ $color }}; line-height:1.1">{{ $o->token_number }}</div>
                                    <div style="font-size:.75rem; color:#64748b">Order #{{ $o->number }}{{ $o->customer_name ? ' · '.$o->customer_name : '' }} · {{ $mins }} min</div>
                                    <div style="display:flex; flex-direction:column; gap:.35rem; margin-top:.5rem">
                                        @if ($key === 'preparing')
                                            <x-filament::button size="sm" color="success" wire:click="setToken({{ $o->id }}, 'ready')">Ready</x-filament::button>
                                        @else
                                            <x-filament::button size="sm" color="primary" wire:click="setToken({{ $o->id }}, 'collected')">Collected</x-filament::button>
                                            <x-filament::button size="sm" color="gray" wire:click="setToken({{ $o->id }}, 'preparing')">Back to preparing</x-filament::button>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </x-filament::section>
            @endforeach
        </div>

        @if ($collected->isNotEmpty())
            <x-filament::section heading="Collected recently" style="margin-top:1rem">
                <div style="display:flex; gap:.5rem; flex-wrap:wrap">
                    @foreach ($collected as $o)
                        <x-filament::button size="sm" color="gray" wire:click="setToken({{ $o->id }}, 'ready')" tooltip="Put back on the screen as ready">Token {{ $o->token_number }} · undo</x-filament::button>
                    @endforeach
                </div>
            </x-filament::section>
        @endif
    </div>
</x-filament-panels::page>
