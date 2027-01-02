<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Restaurant;

/**
 * Feature switches the platform admin sets for each restaurant (Admin > Restaurants > edit > Features and menus).
 *
 * A feature that is off hides its menus and pages in the restaurant panel and the app, and its API routes
 * answer 403 FEATURE_OFF. Stored as a list of switched-off keys (restaurants.disabled_features), so every
 * restaurant keeps every feature until the admin turns one off, and a feature added later starts on.
 *
 * The admin switch decides whether a restaurant may use a feature. Some features also have the restaurant's
 * own on/off switch in Settings (QR ordering, kiosk, loyalty, feedback, token numbers): that one decides
 * whether it is in use, and it only counts while the admin switch is on (see Restaurant's accessors).
 */
final class Features
{
    /** @var array<string, array{0: string, 1: string}> key => [label, what it switches] */
    public const LIST = [
        'kitchen' => ['Kitchen screen', 'Web: Service > Kitchen. App: Kitchen tab. KOT printing stays.'],
        'reports' => ['Sales reports', 'Web: Reports > Sales report. App: Reports tab.'],
        'qr_ordering' => ['QR table ordering', 'Web: Service > Self orders and the QR switch in Settings. App: QR orders.'],
        'kiosk' => ['Self-service kiosk', 'Web: the kiosk switch in Settings and its orders in Service > Self orders.'],
        'token_queue' => ['Token numbers and queue screen', 'Web: Service > Token queue and its Settings switch. App: More > Token queue.'],
        'coupons' => ['Coupons', 'Web: Settings > Coupons and the coupon box on bills. App: the coupon box on bills.'],
        'table_merge' => ['Merge and move tables', 'Web and app: Merge tables and Move to another table on an order.'],
        'inventory' => ['Inventory', 'Web: the Inventory menu and the low-stock card. App: More > Inventory.'],
        'customers' => ['Customers', 'Web: Customers > Customers. App: More > Customers and the customer lookup on bills.'],
        'loyalty' => ['Loyalty points', 'Needs Customers. Web: loyalty in Settings > Loyalty & feedback. App: pay with points.'],
        'feedback' => ['Feedback', 'Web: Customers > Feedback, the feedback card and its Settings switch. App: the feedback link after a bill.'],
        'sms_offers' => ['SMS offers', 'Needs Customers. Web: Customers > SMS offers.'],
        'chain' => ['Multi-outlet chain', 'Web: the Chain menu and the outlet switch. App: More > Switch outlet.'],
    ];

    /** A feature that only works while another one is on. */
    public const REQUIRES = ['loyalty' => 'customers', 'sms_offers' => 'customers'];

    private const MEMO = 'restaurant.features.';

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::LIST);
    }

    /** @return array<string, string> key => label, for the admin form */
    public static function options(): array
    {
        return array_map(fn (array $f): string => $f[0], self::LIST);
    }

    /** @return array<string, string> key => what it switches, for the admin form */
    public static function descriptions(): array
    {
        return array_map(fn (array $f): string => $f[1], self::LIST);
    }

    /**
     * Is any of these features on for the restaurant the request works in? (Panel menus, pages and API routes.)
     * The restaurant's switches are read once per request.
     */
    public static function current(string ...$keys): bool
    {
        $id = app(CurrentRestaurant::class)->id();
        if ($id === null) {
            return false;
        }
        $memo = self::MEMO.$id;
        $attributes = request()->attributes;
        if (! $attributes->has($memo)) {
            $attributes->set($memo, Restaurant::query()->find($id));
        }
        $restaurant = $attributes->get($memo);
        if (! $restaurant instanceof Restaurant) {
            return false;
        }
        foreach ($keys as $key) {
            if ($restaurant->hasFeature($key)) {
                return true;
            }
        }

        return false;
    }

    public static function forget(int $restaurantId): void
    {
        request()->attributes->remove(self::MEMO.$restaurantId);
    }
}
