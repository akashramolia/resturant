<?php

declare(strict_types=1);

namespace App\Filament\App\Resources\Coupons\Pages;

use App\Filament\App\Resources\Coupons\CouponResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageCoupons extends ManageRecords
{
    protected static string $resource = CouponResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Add coupon')];
    }
}
