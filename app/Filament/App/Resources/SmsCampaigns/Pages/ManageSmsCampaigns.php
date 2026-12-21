<?php

declare(strict_types=1);

namespace App\Filament\App\Resources\SmsCampaigns\Pages;

use App\Filament\App\Resources\SmsCampaigns\SmsCampaignResource;
use App\Filament\App\Support\Staff;
use App\Sms\SmsSender;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageSmsCampaigns extends ManageRecords
{
    protected static string $resource = SmsCampaignResource::class;

    public function getSubheading(): ?string
    {
        return app(SmsSender::class)->isLive()
            ? null
            : 'No SMS provider is connected yet. You can prepare offers; sending only writes them to the log until Aristo connects a provider.';
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('New offer')
                ->mutateDataUsing(fn (array $data): array => [...$data, 'status' => 'draft', 'created_by' => Staff::user()?->id]),
        ];
    }
}
