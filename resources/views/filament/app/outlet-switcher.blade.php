@php
    $user = auth()->user();
    $access = app(\App\Support\Outlets::class);
    $show = $user instanceof \App\Models\User && $user->canManage() && $access->isChainUser($user);
    $outlet = $show ? app(\App\Support\CurrentRestaurant::class)->get() : null;
@endphp
@if ($show && $outlet)
    <a href="{{ \App\Filament\App\Pages\Outlets::getUrl() }}" style="display:inline-flex; align-items:center; gap:.35rem; font-size:.85rem; padding:.3rem .65rem; border:1px solid #cbd5e1; border-radius:999px; margin-right:.5rem" title="Switch outlet">
        <x-filament::icon icon="heroicon-o-building-storefront" style="width:1rem; height:1rem" />
        <span>{{ $outlet->name }}</span>
    </a>
@endif
