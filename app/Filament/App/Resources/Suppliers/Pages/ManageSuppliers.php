<?php

declare(strict_types=1);

namespace App\Filament\App\Resources\Suppliers\Pages;

use App\Filament\App\Resources\Suppliers\SupplierResource;
use App\Filament\App\Support\Staff;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageSuppliers extends ManageRecords
{
    protected static string $resource = SupplierResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Add supplier')
                ->mutateDataUsing(fn (array $data): array => [...$data, 'restaurant_id' => Staff::user()?->restaurant_id]),
        ];
    }
}
