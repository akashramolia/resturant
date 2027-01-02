@php
    $u = auth()->user();
    $links = [];
    if ($u?->canTakeOrders()) {
        $links[] = ['New order', \App\Filament\App\Resources\Orders\OrderResource::getUrl('create'), 'heroicon-o-plus-circle', 'primary'];
        $links[] = ['Tables', \App\Filament\App\Pages\TableBoard::getUrl(), 'heroicon-o-squares-plus', 'info'];
    }
    if ($u?->canUseKitchen() && \App\Support\Features::current('kitchen')) {
        $links[] = ['Kitchen', \App\Filament\App\Pages\Kitchen::getUrl(), 'heroicon-o-fire', 'warning'];
    }
    if ($u?->canBill()) {
        $links[] = ['Bills', \App\Filament\App\Resources\Invoices\InvoiceResource::getUrl(), 'heroicon-o-receipt-percent', 'success'];
        if (\App\Support\Features::current('reports')) {
            $links[] = ['Sales report', \App\Filament\App\Pages\SalesReport::getUrl(), 'heroicon-o-chart-bar', 'gray'];
        }
    }
@endphp
<x-filament-widgets::widget>
    <x-filament::section>
        <div style="display:flex; flex-wrap:wrap; gap:.75rem; align-items:center">
            <div style="font-weight:600; margin-right:.5rem">{{ app(\App\Support\CurrentRestaurant::class)->get()?->name ?? $u?->restaurant?->name }}</div>
            @foreach ($links as [$label, $url, $icon, $color])
                <x-filament::button tag="a" :href="$url" :icon="$icon" :color="$color">{{ $label }}</x-filament::button>
            @endforeach
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
