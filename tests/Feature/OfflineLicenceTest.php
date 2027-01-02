<?php

declare(strict_types=1);

use App\Domain\Offline\LicenceSigner;
use App\Domain\Offline\OfflineLicences;
use App\Enums\UserRole;
use App\Filament\Admin\Resources\Restaurants\Pages\EditRestaurant;
use App\Filament\Admin\Resources\Restaurants\RelationManagers\OfflineDevicesRelationManager;
use App\Models\OfflineDevice;
use App\Models\Restaurant;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Tests\Feature\Support;

beforeEach(function () {
    $pair = LicenceSigner::newKeyPair();
    config(['offline.secret_key' => $pair['secret'], 'offline.public_key' => $pair['public']]);
    $this->publicKey = $pair['public'];
});

function fp(string $seed = 'phone-1'): string
{
    return hash('sha256', $seed);
}

/** @return array<string, mixed> */
function activation(string $email, array $extra = []): array
{
    return ['email' => $email, 'password' => 'password', 'fingerprint' => fp(), 'platform' => 'android', 'role' => 'main', 'device_name' => 'Counter', 'app_version' => '1.0.0', ...$extra];
}

function offlineRestaurant(int $devices = 2): array
{
    $s = Support::restaurant('Offline Diner');
    $s['restaurant']->update(['offline_enabled' => true, 'offline_max_devices' => $devices, 'gstin' => '24ABCDE1234F1Z5']);

    return $s;
}

it('activates a device and signs a licence bound to its fingerprint', function () {
    $s = offlineRestaurant();
    $s['restaurant']->forceFill(['disabled_features' => ['inventory']])->save();

    $res = $this->postJson('/api/v1/offline/activate', activation($s['owner']->email))->assertOk();

    $payload = LicenceSigner::verify($res->json('licence'), $this->publicKey);
    expect($payload)->not->toBeNull()
        ->and($payload['fp'])->toBe(fp())
        ->and($payload['rid'])->toBe($s['restaurant']->id)
        ->and($payload['role'])->toBe('main')
        ->and($payload['max_devices'])->toBe(2)
        ->and($payload['features']['inventory'])->toBeFalse()
        ->and($payload['features']['kitchen'])->toBeTrue();
    expect($res->json('restaurant.invoice_prefix'))->toBe('TD')
        ->and($res->json('seed.categories.0.items'))->toHaveCount(2)
        ->and($res->json('seed.tables'))->toHaveCount(2);
    expect(OfflineDevice::query()->count())->toBe(1);
});

it('rejects a licence that was changed or signed with another key', function () {
    $s = offlineRestaurant();
    $token = $this->postJson('/api/v1/offline/activate', activation($s['owner']->email))->json('licence');
    [$body, $sig] = explode('.', $token);
    $json = base64_decode(strtr($body, '-_', '+/'));
    $forged = rtrim(strtr(base64_encode(str_replace(fp(), fp('other-phone'), $json)), '+/', '-_'), '=').'.'.$sig;

    expect(LicenceSigner::verify($forged, $this->publicKey))->toBeNull()
        ->and(LicenceSigner::verify($token, LicenceSigner::newKeyPair()['public']))->toBeNull();
});

it('refuses when the admin has not allowed the offline app', function () {
    $s = Support::restaurant('No Offline');
    $this->postJson('/api/v1/offline/activate', activation($s['owner']->email))
        ->assertStatus(422)->assertJson(['code' => 'OFFLINE_NOT_ALLOWED']);
});

it('refuses a wrong password and staff who are not owner or manager', function () {
    $s = offlineRestaurant();
    $this->postJson('/api/v1/offline/activate', activation($s['owner']->email, ['password' => 'nope']))
        ->assertStatus(422)->assertJson(['code' => 'BAD_LOGIN']);
    $cashier = Support::staff($s['restaurant'], UserRole::Cashier, 'cashier@offline.test');
    $this->postJson('/api/v1/offline/activate', activation($cashier->email))
        ->assertStatus(422)->assertJson(['code' => 'NOT_ALLOWED']);
});

it('counts devices, reuses the seat of the same device and allows one main device', function () {
    $s = offlineRestaurant(2);
    $email = $s['owner']->email;
    $first = $this->postJson('/api/v1/offline/activate', activation($email))->assertOk();
    // Same device again (reinstall): same licence id, no new seat.
    $again = $this->postJson('/api/v1/offline/activate', activation($email))->assertOk();
    expect($again->json('device.licence_id'))->toBe($first->json('device.licence_id'));

    $this->postJson('/api/v1/offline/activate', activation($email, ['fingerprint' => fp('phone-2')]))
        ->assertStatus(422)->assertJson(['code' => 'MAIN_EXISTS']);
    $this->postJson('/api/v1/offline/activate', activation($email, ['fingerprint' => fp('phone-2'), 'role' => 'terminal']))
        ->assertOk()->assertJson(['seed' => null]);
    $this->postJson('/api/v1/offline/activate', activation($email, ['fingerprint' => fp('phone-3'), 'role' => 'terminal']))
        ->assertStatus(422)->assertJson(['code' => 'NO_DEVICES_LEFT']);
    expect(OfflineDevice::query()->whereNull('revoked_at')->count())->toBe(2);
});

it('reports a reset device as inactive and frees its place', function () {
    $s = offlineRestaurant(1);
    $email = $s['owner']->email;
    $lid = $this->postJson('/api/v1/offline/activate', activation($email))->json('device.licence_id');

    $this->postJson('/api/v1/offline/status', ['licence_id' => $lid, 'fingerprint' => fp()])
        ->assertOk()->assertJson(['active' => true])->assertJsonPath('restaurant.name', 'Offline Diner');
    // The licence id alone is not enough: the fingerprint must match.
    $this->postJson('/api/v1/offline/status', ['licence_id' => $lid, 'fingerprint' => fp('copy')])
        ->assertOk()->assertJson(['active' => false, 'reason' => 'DEVICE_RESET']);

    OfflineDevice::query()->where('licence_id', $lid)->update(['revoked_at' => now()]);
    $this->postJson('/api/v1/offline/status', ['licence_id' => $lid, 'fingerprint' => fp()])
        ->assertOk()->assertJson(['active' => false, 'reason' => 'DEVICE_RESET', 'licence' => null]);
    $this->postJson('/api/v1/offline/activate', activation($email, ['fingerprint' => fp('new-phone')]))->assertOk();
});

it('says so when the server has no licence key yet', function () {
    config(['offline.secret_key' => null]);
    $s = offlineRestaurant();
    $this->postJson('/api/v1/offline/activate', activation($s['owner']->email))
        ->assertStatus(422)->assertJson(['code' => 'OFFLINE_NOT_CONFIGURED']);
    expect(OfflineDevice::query()->count())->toBe(0);
});

it('lets the platform admin allow the offline app and reset a device', function () {
    $s = offlineRestaurant(3);
    $this->postJson('/api/v1/offline/activate', activation($s['owner']->email))->assertOk();
    $admin = new User(['name' => 'Admin', 'email' => 'offline-admin@test.local', 'password' => 'password']);
    $admin->is_platform_admin = true;
    $admin->save();
    $this->actingAs($admin);
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    Livewire::test(EditRestaurant::class, ['record' => $s['restaurant']->getRouteKey()])
        ->fillForm(['offline_enabled' => true, 'offline_max_devices' => 5])
        ->call('save')->assertHasNoFormErrors();
    expect(Restaurant::query()->find($s['restaurant']->id)->offline_max_devices)->toBe(5);

    $device = OfflineDevice::query()->firstOrFail();
    Livewire::test(OfflineDevicesRelationManager::class, ['ownerRecord' => $s['restaurant']->refresh(), 'pageClass' => EditRestaurant::class])
        ->assertCanSeeTableRecords([$device])
        ->callTableAction('reset', $device);
    expect($device->refresh()->revoked_at)->not->toBeNull();
});

it('makes the short device code the app shows', function () {
    $fp = fp();
    $code = OfflineLicences::deviceCode($fp);
    expect($code)->toMatch('/^[A-Z2-7]{4}(-[A-Z2-7]{4}){3}$/')
        ->and(OfflineLicences::normaliseCode(strtolower(str_replace('-', ' ', $code))))->toBe($code)
        ->and(OfflineLicences::normaliseCode('nope'))->toBeNull();
    // Known answer shared with the app's test: sha256("phone-1").
    expect(OfflineLicences::deviceCode(hash('sha256', 'phone-1')))->toBe($code);
});

it('lets the admin activate a device that has no internet from its code', function () {
    $s = offlineRestaurant(2);
    $admin = new User(['name' => 'Admin', 'email' => 'code-admin@test.local', 'password' => 'password']);
    $admin->is_platform_admin = true;
    $admin->save();
    $this->actingAs($admin);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $code = OfflineLicences::deviceCode(fp('pc'));

    Livewire::test(OfflineDevicesRelationManager::class, ['ownerRecord' => $s['restaurant'], 'pageClass' => EditRestaurant::class])
        ->callTableAction('activateByCode', data: ['code' => strtolower($code), 'role' => 'main', 'platform' => 'windows', 'name' => 'Counter PC'])
        ->assertHasNoTableActionErrors()
        ->assertSet('activationKey', fn (?string $k): bool => $k !== null && str_contains($k, '.'))
        ->assertActionMounted(TestAction::make('showKey')->table());

    $device = OfflineDevice::query()->firstOrFail();
    expect($device->fingerprint)->toBe($code)->and($device->platform)->toBe('windows');
    // The device later reports in with its full fingerprint and is recognised.
    $this->postJson('/api/v1/offline/status', ['licence_id' => $device->licence_id, 'fingerprint' => fp('pc')])
        ->assertOk()->assertJson(['active' => true]);
    $payload = LicenceSigner::verify(app(OfflineLicences::class)->licenceFor($device, $s['restaurant']->refresh()), $this->publicKey);
    expect($payload['fp'])->toBe($code)->and($payload['r']['invoice_prefix'])->toBe('TD');
});
