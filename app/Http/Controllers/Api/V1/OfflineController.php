<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Offline\OfflineLicences;
use App\Http\Controllers\Controller;
use App\Models\OfflineDevice;
use App\Models\Restaurant;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Activation for the separate offline app. It talks to the server only here: once at install to activate a device,
 * and later, whenever it happens to have internet, to check the device has not been reset and to pick up feature changes.
 */
class OfflineController extends Controller
{
    public function __construct(private readonly OfflineLicences $licences) {}

    public function activate(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'max:190'],
            'password' => ['required', 'string', 'max:190'],
            'fingerprint' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/'],
            'platform' => ['required', Rule::in(['android', 'windows'])],
            'role' => ['required', Rule::in([OfflineDevice::ROLE_MAIN, OfflineDevice::ROLE_TERMINAL])],
            'device_name' => ['nullable', 'string', 'max:100'],
            'app_version' => ['nullable', 'string', 'max:30'],
        ]);
        $out = $this->licences->activate($data);
        $device = $out['device'];
        $restaurant = $out['restaurant'];

        return response()->json([
            'licence' => $out['licence'],
            'device' => ['licence_id' => $device->licence_id, 'role' => $device->role, 'name' => $device->name],
            'user' => ApiPresenter::user($out['user']),
            'restaurant' => self::restaurant($restaurant),
            // The main device starts with the menu and tables already set up on the web.
            'seed' => $device->role === OfflineDevice::ROLE_MAIN ? $this->licences->seed($restaurant) : null,
        ]);
    }

    public function status(Request $request): JsonResponse
    {
        $data = $request->validate([
            'licence_id' => ['required', 'uuid'],
            'fingerprint' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/'],
        ]);
        $out = $this->licences->status($data['licence_id'], $data['fingerprint']);

        return response()->json([
            'active' => $out['active'],
            'reason' => $out['reason'],
            'licence' => $out['licence'],
            'restaurant' => $out['active'] && $out['restaurant'] ? self::restaurant($out['restaurant']) : null,
        ]);
    }

    /** @return array<string, mixed> */
    private static function restaurant(Restaurant $r): array
    {
        return [
            ...ApiPresenter::restaurant($r),
            'legal_name' => $r->legal_name, 'fssai' => $r->fssai, 'pincode' => $r->pincode,
            'invoice_prefix' => $r->invoice_prefix, 'offline_max_devices' => $r->offline_max_devices,
            'default_gst_rate' => Money::str($r->default_gst_rate),
        ];
    }
}
