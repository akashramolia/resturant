<?php

declare(strict_types=1);

namespace App\Filament\App\Pages;

use App\Domain\DomainException;
use App\Domain\SelfOrderService;
use App\Filament\App\Resources\Orders\OrderResource;
use App\Filament\App\Support\Staff;
use App\Models\DiningTable;
use App\Models\SelfOrder;
use App\Support\Money;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use UnitEnum;

/** Customer orders from table QR codes and the kiosk, waiting for staff. Refreshes every 10 seconds. */
class SelfOrders extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQrCode;

    protected static string|UnitEnum|null $navigationGroup = 'Service';

    protected static ?string $navigationLabel = 'QR & kiosk orders';

    protected static ?string $title = 'QR & kiosk orders';

    protected static ?string $slug = 'qr-orders';

    protected static ?int $navigationSort = 2;

    protected string $view = 'filament.app.pages.self-orders';

    public static function canAccess(): bool
    {
        return Staff::canTakeOrders() && Staff::feature('qr_ordering', 'kiosk');
    }

    public static function getNavigationBadge(): ?string
    {
        if (! Staff::canTakeOrders()) {
            return null;
        }
        $n = SelfOrder::query()->where('status', SelfOrder::STATUS_PENDING)->count();

        return $n > 0 ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    /** @return Collection<int, SelfOrder> */
    public function getPending(): Collection
    {
        return SelfOrder::query()->where('status', SelfOrder::STATUS_PENDING)->with(['diningTable', 'items'])->oldest('id')->limit(50)->get();
    }

    /** @return Collection<int, SelfOrder> */
    public function getRecent(): Collection
    {
        return SelfOrder::query()->where('status', '!=', SelfOrder::STATUS_PENDING)->whereDate('order_date', now()->toDateString())
            ->with(['diningTable', 'handler'])->latest('id')->limit(20)->get();
    }

    public function total(SelfOrder $s): string
    {
        return Money::format($s->itemTotal());
    }

    public function orderUrl(SelfOrder $s): ?string
    {
        return $s->order_id ? OrderResource::getUrl('view', ['record' => $s->order_id]) : null;
    }

    /** @return array{qr: bool, kiosk: bool, kiosk_url: ?string, print_url: string, can_manage: bool} */
    public function getSetup(): array
    {
        $r = Staff::restaurant();

        return [
            'qr' => $r->self_order_enabled,
            'kiosk' => $r->kiosk_enabled,
            'kiosk_url' => $r->kiosk_enabled ? $r->kioskUrl() : null,
            'print_url' => URL::temporarySignedRoute('table-qr.print', now()->addMinutes(30), ['restaurant' => $r->id]),
            'can_manage' => Staff::canManage(),
        ];
    }

    public function accept(int $id, bool $sendToKitchen = true): void
    {
        $user = Staff::user();
        abort_unless($user !== null && $user->canTakeOrders(), 403);
        try {
            $self = SelfOrder::query()->findOrFail($id);
            $order = app(SelfOrderService::class)->accept($self, $user, $sendToKitchen);
            Notification::make()->success()->title($self->code().' accepted as order #'.$order->number.($sendToKitchen ? ' and sent to the kitchen' : ''))->send();
        } catch (DomainException $e) {
            Notification::make()->danger()->title($e->getMessage())->send();
        }
    }

    public function reject(int $id): void
    {
        $user = Staff::user();
        abort_unless($user !== null && $user->canTakeOrders(), 403);
        try {
            $self = SelfOrder::query()->findOrFail($id);
            app(SelfOrderService::class)->reject($self, $user);
            Notification::make()->success()->title($self->code().' rejected')->send();
        } catch (DomainException $e) {
            Notification::make()->danger()->title($e->getMessage())->send();
        }
    }

    /** New QR codes for every table: the printed ones stop working. Owner and manager only. */
    public function newTableCodes(): void
    {
        abort_unless(Staff::canManage(), 403);
        DB::transaction(function (): void {
            DiningTable::query()->select('id')->get()->each(function (DiningTable $t): void {
                DiningTable::query()->whereKey($t->id)->update(['qr_token' => DiningTable::newQrToken()]);
            });
        });
        Notification::make()->success()->title('New QR codes made. Print them again and replace the old ones.')->send();
    }

    /** New kiosk link: the old one stops working. Owner and manager only. */
    public function newKioskLink(): void
    {
        abort_unless(Staff::canManage(), 403);
        Staff::restaurant()->forceFill(['kiosk_token' => null])->save();
        Notification::make()->success()->title('New kiosk link made. Open it again on the kiosk tablet.')->send();
    }
}
