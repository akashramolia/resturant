<?php

declare(strict_types=1);

namespace App\Filament\App\Resources\Customers\Pages;

use App\Domain\CustomerLoyalty;
use App\Domain\DomainException;
use App\Filament\App\Resources\Customers\CustomerResource;
use App\Filament\App\Support\Staff;
use App\Models\Customer;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

class ViewCustomer extends ViewRecord
{
    protected static string $resource = CustomerResource::class;

    public function getTitle(): string
    {
        /** @var Customer $c */
        $c = $this->getRecord();

        return $c->label();
    }

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make(),
            Action::make('adjustPoints')->label('Adjust points')->icon(Heroicon::OutlinedAdjustmentsHorizontal)->color('gray')
                ->visible(fn (): bool => Staff::canManage())
                ->schema([
                    TextInput::make('points')->label('Points to add (use minus to remove)')->integer()->required()->notIn(['0']),
                    TextInput::make('note')->label('Reason')->required()->maxLength(200),
                ])
                ->action(function (array $data): void {
                    /** @var Customer $c */
                    $c = $this->getRecord();
                    try {
                        $c = app(CustomerLoyalty::class)->adjust($c, (int) $data['points'], (string) $data['note'], Staff::user() ?? abort(403));
                        Notification::make()->success()->title('New balance: '.$c->points_balance.' points')->send();
                        $this->refreshFormData(['points_balance']);
                    } catch (DomainException $e) {
                        Notification::make()->danger()->title($e->getMessage())->send();
                    }
                }),
        ];
    }
}
