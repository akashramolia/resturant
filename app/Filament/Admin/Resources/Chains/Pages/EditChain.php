<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Chains\Pages;

use App\Domain\Chain\ChainMembers;
use App\Filament\Admin\Resources\Chains\ChainResource;
use App\Models\Chain;
use Filament\Resources\Pages\EditRecord;

class EditChain extends EditRecord
{
    protected static string $resource = ChainResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var Chain $chain */
        $chain = $this->getRecord();
        $data['outlet_ids'] = $chain->restaurants()->pluck('id')->map(fn ($id): string => (string) $id)->all();
        $data['user_ids'] = $chain->users()->pluck('id')->map(fn ($id): string => (string) $id)->all();

        return $data;
    }

    protected function afterSave(): void
    {
        /** @var Chain $chain */
        $chain = $this->getRecord();
        $state = $this->form->getRawState();
        app(ChainMembers::class)->sync($chain, array_map('intval', (array) ($state['outlet_ids'] ?? [])), array_map('intval', (array) ($state['user_ids'] ?? [])));
    }
}
