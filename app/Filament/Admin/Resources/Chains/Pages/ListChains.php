<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Chains\Pages;

use App\Filament\Admin\Resources\Chains\ChainResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListChains extends ListRecords
{
    protected static string $resource = ChainResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
