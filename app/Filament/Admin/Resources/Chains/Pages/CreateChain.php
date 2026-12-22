<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Chains\Pages;

use App\Domain\Chain\ChainMembers;
use App\Filament\Admin\Resources\Chains\ChainResource;
use App\Models\Chain;
use Filament\Resources\Pages\CreateRecord;

class CreateChain extends CreateRecord
{
    protected static string $resource = ChainResource::class;

    protected function afterCreate(): void
    {
        /** @var Chain $chain */
        $chain = $this->getRecord();
        $state = $this->form->getRawState();
        app(ChainMembers::class)->sync($chain, array_map('intval', (array) ($state['outlet_ids'] ?? [])), array_map('intval', (array) ($state['user_ids'] ?? [])));
    }
}
