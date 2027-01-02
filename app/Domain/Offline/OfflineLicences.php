<?php

declare(strict_types=1);

namespace App\Domain\Offline;

use App\Domain\DomainException;
use App\Enums\UserRole;
use App\Models\DiningTable;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\OfflineDevice;
use App\Models\Restaurant;
use App\Models\User;
use App\Support\Features;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Activation of the offline app. A device is activated once, online, with the owner's or manager's login; it gets a
 * licence signed by the server that names this device's fingerprint, so the app refuses to run on any other device.
 *
 * Rules: the admin allows the offline app per restaurant (offline_enabled) with a number of devices
 * (offline_max_devices). One device is the main (counter) device that holds the data; the others are terminals.
 * Activating the same device again reuses its seat. The admin resets a device (revokes it) to free its seat.
 */
final class OfflineLicences
{
    public const LICENCE_VERSION = 1;

    public function __construct(private readonly LicenceSigner $signer) {}

    /**
     * @param  array{email: string, password: string, fingerprint: string, platform: string, role: string, device_name?: string|null, app_version?: string|null}  $data
     * @return array{device: OfflineDevice, licence: string, user: User, restaurant: Restaurant}
     */
    public function activate(array $data): array
    {
        $this->signer->ensureConfigured();
        $login = trim($data['email']);
        $user = User::query()->where('email', $login)->orWhere('mobile', $login)->first();
        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw new DomainException('Email or password is wrong.', 'BAD_LOGIN');
        }
        if (! $user->canUseRestaurant()) {
            throw new DomainException('This login is not linked to an active restaurant.', 'ACCOUNT_INACTIVE');
        }
        if (! in_array($user->role, [UserRole::Owner, UserRole::Manager], true)) {
            throw new DomainException('Only the owner or a manager can activate a device.', 'NOT_ALLOWED');
        }

        $device = DB::transaction(function () use ($user, $data): OfflineDevice {
            $restaurant = Restaurant::query()->whereKey($user->restaurant_id)->lockForUpdate()->firstOrFail();
            if (! $restaurant->offline_enabled) {
                throw new DomainException('The offline app is not switched on for '.$restaurant->name.'. Ask Aristo to switch it on.', 'OFFLINE_NOT_ALLOWED');
            }
            $active = OfflineDevice::query()->where('restaurant_id', $restaurant->id)->whereNull('revoked_at');
            $existing = (clone $active)->where('fingerprint', $data['fingerprint'])->first();
            if ($data['role'] === OfflineDevice::ROLE_MAIN) {
                $otherMain = (clone $active)->where('role', OfflineDevice::ROLE_MAIN)
                    ->when($existing, fn ($q) => $q->whereKeyNot($existing->id))->first();
                if ($otherMain) {
                    throw new DomainException('This restaurant already has a main counter device ('.($otherMain->name ?: $otherMain->platform).'). Activate this one as a waiter or kitchen device, or ask Aristo to reset the old one.', 'MAIN_EXISTS');
                }
            }
            $fields = [
                'platform' => $data['platform'],
                'role' => $data['role'],
                'name' => $data['device_name'] ?? null,
                'app_version' => $data['app_version'] ?? null,
                'last_seen_at' => now(),
            ];
            if ($existing) {
                $existing->update($fields);

                return $existing;
            }
            if ($active->count() >= $restaurant->offline_max_devices) {
                throw new DomainException('All '.$restaurant->offline_max_devices.' device(s) for '.$restaurant->name.' are in use. Ask Aristo to add a device or reset an old one.', 'NO_DEVICES_LEFT');
            }

            return OfflineDevice::query()->create([
                ...$fields,
                'restaurant_id' => $restaurant->id,
                'licence_id' => (string) Str::uuid(),
                'fingerprint' => $data['fingerprint'],
                'activated_by' => $user->id,
                'activated_at' => now(),
            ]);
        });
        $restaurant = $device->restaurant()->firstOrFail();

        return ['device' => $device, 'licence' => $this->licenceFor($device, $restaurant), 'user' => $user, 'restaurant' => $restaurant];
    }

    /**
     * Short device code the app shows when it has no internet: the first 10 bytes of the fingerprint in base32,
     * grouped like ABCD-EFGH-JKLM-NPQR. The licence then names this code instead of the full fingerprint.
     */
    public static function deviceCode(string $fingerprintHex): string
    {
        $bytes = (string) hex2bin(substr($fingerprintHex, 0, 20));
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $bits = '';
        foreach (str_split($bytes) as $c) {
            $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 5) as $chunk) {
            $out .= $alphabet[bindec(str_pad($chunk, 5, '0'))];
        }

        return implode('-', str_split($out, 4));
    }

    public static function normaliseCode(string $code): ?string
    {
        $c = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code) ?? '');

        return preg_match('/^[A-Z2-7]{16}$/', $c) === 1 ? implode('-', str_split($c, 4)) : null;
    }

    /**
     * Admin activates a device that has no internet, from the code it shows. Returns the licence to scan or paste.
     *
     * @return array{device: OfflineDevice, licence: string}
     */
    public function activateByCode(Restaurant $restaurant, string $code, string $role, string $platform, ?string $name, ?User $admin): array
    {
        $this->signer->ensureConfigured();
        $code = self::normaliseCode($code) ?? throw new DomainException('Enter the 16-letter code shown on the device.', 'BAD_CODE');
        $device = DB::transaction(function () use ($restaurant, $code, $role, $platform, $name, $admin): OfflineDevice {
            $restaurant = Restaurant::query()->whereKey($restaurant->id)->lockForUpdate()->firstOrFail();
            $active = OfflineDevice::query()->where('restaurant_id', $restaurant->id)->whereNull('revoked_at');
            $existing = (clone $active)->where('fingerprint', $code)->first();
            if ($role === OfflineDevice::ROLE_MAIN && (clone $active)->where('role', OfflineDevice::ROLE_MAIN)->when($existing, fn ($q) => $q->whereKeyNot($existing->id))->exists()) {
                throw new DomainException('This restaurant already has a main counter device. Reset it first, or activate this one as a waiter or kitchen device.', 'MAIN_EXISTS');
            }
            if ($existing) {
                $existing->update(['role' => $role, 'platform' => $platform, 'name' => $name]);

                return $existing;
            }
            if ($active->count() >= $restaurant->offline_max_devices) {
                throw new DomainException('All '.$restaurant->offline_max_devices.' device(s) are in use. Raise "Devices allowed" or reset an old device.', 'NO_DEVICES_LEFT');
            }

            return OfflineDevice::query()->create([
                'restaurant_id' => $restaurant->id, 'licence_id' => (string) Str::uuid(), 'fingerprint' => $code,
                'platform' => $platform, 'role' => $role, 'name' => $name, 'activated_by' => $admin?->id, 'activated_at' => now(),
            ]);
        });

        return ['device' => $device, 'licence' => $this->licenceFor($device, $restaurant->refresh())];
    }

    /**
     * Called by the app whenever it has internet: is this device still allowed, and what are its features now?
     *
     * @return array{active: bool, reason: string|null, licence: string|null, restaurant: Restaurant|null}
     */
    public function status(string $licenceId, string $fingerprint): array
    {
        // A device activated from its code is stored with the code, not the full fingerprint.
        $device = OfflineDevice::query()->where('licence_id', $licenceId)
            ->whereIn('fingerprint', [$fingerprint, self::deviceCode($fingerprint)])->first();
        if (! $device || ! $device->isActive()) {
            return ['active' => false, 'reason' => 'DEVICE_RESET', 'licence' => null, 'restaurant' => null];
        }
        $restaurant = $device->restaurant()->firstOrFail();
        if (! $restaurant->offline_enabled) {
            return ['active' => false, 'reason' => 'OFFLINE_NOT_ALLOWED', 'licence' => null, 'restaurant' => $restaurant];
        }
        $device->forceFill(['last_seen_at' => now()])->save();

        return ['active' => true, 'reason' => null, 'licence' => $this->licenceFor($device, $restaurant), 'restaurant' => $restaurant];
    }

    public function licenceFor(OfflineDevice $device, Restaurant $restaurant): string
    {
        return $this->signer->sign([
            'v' => self::LICENCE_VERSION,
            'lid' => $device->licence_id,
            'rid' => $restaurant->id,
            'restaurant' => $restaurant->name,
            'gstin' => $restaurant->gstin,
            // Bill details, so a device activated without internet can print GST bills.
            'r' => [
                'name' => $restaurant->name, 'legal_name' => $restaurant->legal_name, 'gstin' => $restaurant->gstin,
                'fssai' => $restaurant->fssai, 'phone' => $restaurant->phone, 'address' => $restaurant->address,
                'city' => $restaurant->city, 'state' => $restaurant->state, 'pincode' => $restaurant->pincode,
                'invoice_prefix' => $restaurant->invoice_prefix, 'prices_include_gst' => (bool) $restaurant->prices_include_gst,
                'default_gst_rate' => Money::str($restaurant->default_gst_rate), 'service_charge_percent' => Money::str($restaurant->service_charge_percent),
                'bill_footer' => $restaurant->bill_footer,
            ],
            'fp' => $device->fingerprint,
            'platform' => $device->platform,
            'role' => $device->role,
            'max_devices' => $restaurant->offline_max_devices,
            'features' => array_combine(Features::keys(), array_map(fn (string $k): bool => $restaurant->hasFeature($k), Features::keys())),
            'iat' => now()->getTimestamp(),
        ]);
    }

    /**
     * Menu and tables already set up on the web, so the main device starts with them (the offline app keeps its own copy).
     *
     * @return array{categories: list<array<string, mixed>>, tables: list<array<string, mixed>>}
     */
    public function seed(Restaurant $restaurant): array
    {
        $categories = MenuCategory::query()->withoutGlobalScopes()->where('restaurant_id', $restaurant->id)->where('is_active', true)->orderBy('sort')->orderBy('id')->get();
        $items = MenuItem::query()->withoutGlobalScopes()->where('restaurant_id', $restaurant->id)->orderBy('sort')->orderBy('id')->get()->groupBy('menu_category_id');
        $tables = DiningTable::query()->withoutGlobalScopes()->where('restaurant_id', $restaurant->id)->where('is_active', true)->orderBy('sort')->orderBy('id')->get();

        return [
            'categories' => $categories->map(fn (MenuCategory $c): array => [
                'name' => $c->name,
                'items' => ($items->get($c->id) ?? collect())->map(fn (MenuItem $m): array => [
                    'name' => $m->name, 'short_code' => $m->short_code, 'food_type' => $m->food_type, 'price' => Money::str($m->price),
                    'gst_rate' => Money::str($m->gst_rate), 'hsn' => $m->hsn, 'station' => $m->station, 'is_available' => (bool) $m->is_available,
                ])->values()->all(),
            ])->values()->all(),
            'tables' => $tables->map(fn (DiningTable $t): array => ['name' => $t->name, 'area' => $t->area, 'seats' => $t->seats])->values()->all(),
        ];
    }
}
