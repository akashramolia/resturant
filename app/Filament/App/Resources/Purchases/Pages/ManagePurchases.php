<?php

declare(strict_types=1);

namespace App\Filament\App\Resources\Purchases\Pages;

use App\Domain\InventoryService;
use App\Filament\App\Resources\Purchases\PurchaseResource;
use App\Filament\App\Support\Attempt;
use App\Filament\App\Support\Staff;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManagePurchases extends ManageRecords
{
    protected static string $resource = PurchaseResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Add purchase')->modalWidth('4xl')
                ->schema(PurchaseResource::purchaseFormSchema())
                ->using(fn (array $data) => Attempt::run(fn () => app(InventoryService::class)->recordPurchase(
                    [
                        'supplier_id' => $data['supplier_id'] ?? null,
                        'purchase_date' => (string) ($data['purchase_date'] ?? now()->toDateString()),
                        'bill_number' => $data['bill_number'] ?? null,
                        'notes' => $data['notes'] ?? null,
                    ],
                    array_values(array_map(fn (array $l): array => [
                        'inventory_item_id' => (int) $l['inventory_item_id'],
                        'quantity' => (string) $l['quantity'],
                        'unit_price' => (string) ($l['unit_price'] ?? '0'),
                    ], $data['lines'] ?? [])),
                    Staff::user(),
                ))),
        ];
    }
}
