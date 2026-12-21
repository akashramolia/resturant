<x-filament-widgets::widget>
    <x-filament::section icon="heroicon-o-exclamation-triangle" icon-color="danger">
        <x-slot name="heading">Low on stock</x-slot>
        <div style="display:flex; flex-wrap:wrap; gap:.5rem; align-items:center">
            @foreach ($this->getItems() as $item)
                <x-filament::badge color="danger">{{ $item['name'] }}: {{ $item['stock'] }} (alert at {{ $item['level'] }})</x-filament::badge>
            @endforeach
            <a href="{{ $this->getUrl() }}" style="font-size:.85rem; text-decoration:underline; margin-left:.5rem">See raw materials</a>
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
