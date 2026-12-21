<?php

declare(strict_types=1);

namespace App\Filament\App\Resources\Feedback\Pages;

use App\Filament\App\Resources\Feedback\FeedbackResource;
use App\Filament\App\Widgets\FeedbackStats;
use Filament\Resources\Pages\ListRecords;

class ListFeedback extends ListRecords
{
    protected static string $resource = FeedbackResource::class;

    protected function getHeaderWidgets(): array
    {
        return [FeedbackStats::class];
    }
}
