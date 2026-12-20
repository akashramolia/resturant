<?php

declare(strict_types=1);

namespace App\Filament\App\Resources\Staff\Pages;

use App\Filament\App\Resources\Staff\StaffResource;
use App\Filament\App\Support\Staff;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageStaff extends ManageRecords
{
    protected static string $resource = StaffResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Add staff')
                ->mutateDataUsing(fn (array $data): array => [...$data, 'restaurant_id' => Staff::user()?->restaurant_id]),
        ];
    }
}
