<?php

declare(strict_types=1);

namespace App\Filament\App\Resources\InventoryItems\Pages;

use App\Domain\InventoryService;
use App\Filament\App\Resources\InventoryItems\InventoryItemResource;
use App\Filament\App\Support\Attempt;
use App\Filament\App\Support\Staff;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageInventoryItems extends ManageRecords
{
    protected static string $resource = InventoryItemResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Add raw material')
                ->using(fn (array $data) => Attempt::run(fn () => app(InventoryService::class)->createItem([
                    'name' => (string) $data['name'],
                    'unit' => $data['unit'] ?? 'kg',
                    'low_stock_level' => (string) ($data['low_stock_level'] ?? '0'),
                    'cost_price' => (string) ($data['cost_price'] ?? '0'),
                    'opening_stock' => (string) ($data['opening_stock'] ?? '0'),
                ], Staff::user()))),
        ];
    }
}
