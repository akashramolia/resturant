<?php

declare(strict_types=1);

namespace App\Filament\App\Resources\Orders\Pages;

use App\Domain\DomainException;
use App\Domain\OrderService;
use App\Filament\App\Resources\Orders\OrderResource;
use App\Filament\App\Support\Staff;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

class CreateOrder extends CreateRecord
{
    protected static string $resource = OrderResource::class;

    protected static ?string $title = 'New order';

    /** @param  array<string, mixed>  $data */
    protected function handleRecordCreation(array $data): Model
    {
        $user = Staff::user();
        abort_unless($user !== null, 403);
        $lines = array_values(array_map(fn (array $l): array => [
            'menu_item_id' => (int) $l['menu_item_id'], 'quantity' => (string) $l['quantity'], 'notes' => $l['notes'] ?? null,
        ], $data['lines'] ?? []));
        try {
            return app(OrderService::class)->create(Staff::restaurant(), $user, $data, $lines, (bool) ($data['send_to_kitchen'] ?? false));
        } catch (DomainException $e) {
            Notification::make()->danger()->title($e->getMessage())->send();
            throw new Halt;
        }
    }

    protected function getRedirectUrl(): string
    {
        return OrderResource::getUrl('view', ['record' => $this->getRecord()]);
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Order created';
    }
}
