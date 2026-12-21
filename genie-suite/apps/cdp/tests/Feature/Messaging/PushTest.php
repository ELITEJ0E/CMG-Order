<?php

use App\Customer\Members\Member;
use App\Customer\Messaging\FakeSmsGateway;
use App\Customer\Messaging\MessagingRules;
use App\Customer\Messaging\MessagingSettings;
use App\Customer\Messaging\SkipReason;
use App\Customer\Messaging\SmsDeliveries;
use App\Customer\Messaging\SmsDelivery;
use App\Customer\Messaging\TestNotSent;
use App\Customer\Offers\OfferKind;
use App\Customer\Push\ApnsEnvironment;
use App\Customer\Push\ApnsGateway;
use App\Customer\Push\DeliverPush;
use App\Customer\Push\DevicePlatform;
use App\Customer\Push\DeviceProvider;
use App\Customer\Push\FakePushGateway;
use App\Customer\Push\FcmGateway;
use App\Customer\Push\InactiveReason;
use App\Customer\Push\PushDeliveries;
use App\Customer\Push\PushDelivery;
use App\Customer\Push\PushDevice;
use App\Customer\Push\PushDevices;
use App\Customer\Push\PushGateways;
use App\Customer\Push\PushLink;
use App\Customer\Push\PushOutcomeKind;
use App\Customer\Push\PushTarget;
use App\Messaging\PushText;
use App\Messaging\SmsText;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\CurrentTenant;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;

/*
| Push (slice 9c): the phones the mobile app registers (D7, D20), push Deliveries for Broadcasts with the SMS for
| Members push cannot reach (D11), the frequency cap over SMS and push together (D13), and FCM and APNs (D21).
*/

beforeEach(function () {
    fakeGeniePos();
    // Noon in Malaysia, outside the default quiet hours (slice 10, D10).
    $this->travelTo('2026-11-02T04:00:00Z');
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    config(['cdp.sms.gateways' => ['fake'], 'cdp.sms.fake.rate' => '8', 'cdp.push.gateways' => ['fake']]);
    $this->push = new PushText('A treat from Hungry House', 'Show it at the counter by Sunday.');
    $this->sms = SmsText::of('RM0 Hungry House: a treat is waiting.');
});

/**
 * @param  array<string, mixed>  $body
 */
function putDevice(Member $member, string $deviceId, array $body = [], ?array $headers = null): TestResponse
{
    return test()->putJson("/api/v1/consumer/members/{$member->id}/devices/{$deviceId}", [
        'platform' => 'android', 'provider' => 'fcm', 'token' => 'token-'.$deviceId, ...$body,
    ], $headers ?? mobileAppHeaders());
}

function phone(Member $member, string $deviceId, DevicePlatform $platform = DevicePlatform::Android, ?string $token = null): PushDevice
{
    $provider = $platform === DevicePlatform::Android ? DeviceProvider::Fcm : DeviceProvider::Apns;

    return CurrentTenant::run($member->tenant_id, fn () => app(PushDevices::class)->register(
        $member, $deviceId, $platform, $provider, $token ?? 'token-'.$deviceId, $provider === DeviceProvider::Apns ? ApnsEnvironment::Production : null,
    ));
}

/**
 * Queues a Broadcast's push for these Members and runs its job, as the queue would.
 *
 * @param  list<Member>  $members
 */
function pushBroadcast(array $members, ?SmsText $fallback = null, int $broadcastId = 7, int $attempts = 1): DeliverPush
{
    CurrentTenant::run(3, fn () => app(PushDeliveries::class)->broadcast($broadcastId, test()->push, null, array_map(fn (Member $member): string => $member->id, $members), $fallback));
    $ids = CurrentTenant::run(3, fn () => PushDelivery::query()->whereHas('message', fn ($query) => $query->where('broadcast_id', $broadcastId))->pluck('id')->all());
    $job = (new DeliverPush(3, $ids))->withFakeQueueInteractions();
    $job->job->attempts = $attempts;
    app()->call([$job, 'handle']);

    return $job;
}

/**
 * @return array<string, array{string, string|null, bool}> each push Delivery's status, skip reason and SMS fallback, by Member ID
 */
function pushStatuses(): array
{
    return CurrentTenant::run(3, fn (): array => PushDelivery::query()->whereNotNull('member_id')->get()
        ->mapWithKeys(fn (PushDelivery $delivery): array => [$delivery->member_id => [$delivery->status->value, $delivery->skip_reason?->value, $delivery->fallback_sms]])->all());
}

/**
 * @return list<string> the phones the fake SMS gateway took an SMS for
 */
function smsPhones(): array
{
    return collect(app(FakeSmsGateway::class)->all())->pluck('phone')->sort()->values()->all();
}

test('the mobile app registers the phone a Member signs in on; it moves to whoever signs in on it last, and a sign-out sets it inactive', function () {
    $mei = Member::factory()->for($this->tenant)->create();
    $ali = Member::factory()->for($this->tenant)->create();

    putDevice($mei, 'pixel-1')->assertNoContent();
    putDevice($mei, 'iphone-1', ['platform' => 'ios', 'provider' => 'apns', 'token' => 'apns-token', 'environment' => 'sandbox'])->assertNoContent();

    $devices = fn () => CurrentTenant::run(3, fn () => PushDevice::query()->orderBy('device_id')->get()
        ->map(fn (PushDevice $device): array => [$device->device_id, $device->member_id, $device->provider->value, $device->environment?->value, $device->isActive()])->all());
    expect($devices())->toBe([['iphone-1', $mei->id, 'apns', 'sandbox', true], ['pixel-1', $mei->id, 'fcm', null, true]]);

    // Ali signs in on Mei's Pixel: it is his now.
    putDevice($ali, 'pixel-1')->assertNoContent();
    // The app replaced the iPhone's ID: the same token under the new ID is the same phone.
    putDevice($mei, 'iphone-2', ['platform' => 'ios', 'provider' => 'apns', 'token' => 'apns-token', 'environment' => 'production'])->assertNoContent();
    expect($devices())->toBe([['iphone-2', $mei->id, 'apns', 'production', true], ['pixel-1', $ali->id, 'fcm', null, true]]);

    // Mei cannot sign out Ali's phone; Ali can.
    $this->deleteJson("/api/v1/consumer/members/{$mei->id}/devices/pixel-1", [], mobileAppHeaders())->assertNoContent();
    expect($devices()[1][4])->toBeTrue();
    $this->deleteJson("/api/v1/consumer/members/{$ali->id}/devices/pixel-1", [], mobileAppHeaders())->assertNoContent();
    expect($devices()[1][4])->toBeFalse()
        ->and(CurrentTenant::run(3, fn () => PushDevice::query()->where('device_id', 'pixel-1')->first()->inactive_reason))->toBe(InactiveReason::SignedOut);

    // Signing in again makes it active.
    putDevice($ali, 'pixel-1')->assertNoContent();
    expect($devices()[1][4])->toBeTrue();
});

test('only the mobile app registers phones, with a device ID, platform, provider and environment that fit', function () {
    $member = Member::factory()->for($this->tenant)->create();
    $theirs = Member::factory()->for(Tenant::factory()->create(['id' => 4]))->create();

    putDevice($member, 'pixel-1', headers: miniProgramHeaders())->assertForbidden()->assertJsonPath('code', 'devices_app_only');
    $this->deleteJson("/api/v1/consumer/members/{$member->id}/devices/pixel-1", [], miniProgramHeaders())->assertForbidden()->assertJsonPath('code', 'devices_app_only');
    putDevice($member, str_repeat('x', 101))->assertBadRequest()->assertJsonPath('detail', 'The device ID is 1 to 100 visible ASCII characters.');
    putDevice($member, 'pixel-1', ['provider' => 'apns', 'environment' => 'production'])->assertBadRequest()->assertJsonPath('errors.provider.0', 'An Android phone\'s token is always fcm.');
    putDevice($member, 'iphone-1', ['platform' => 'ios', 'provider' => 'apns'])->assertBadRequest()->assertJsonPath('errors.environment.0', 'An APNs token needs its environment: production or sandbox.');
    putDevice($member, 'iphone-1', ['platform' => 'ios', 'environment' => 'sandbox'])->assertBadRequest()->assertJsonPath('errors.environment.0', 'Only an APNs token has an environment.');
    putDevice($theirs, 'pixel-1')->assertNotFound();

    expect(CurrentTenant::run(3, fn () => PushDevice::query()->count()))->toBe(0);
});

test('the weekly job sets inactive the phones not heard from for 60 days, at every Tenant, and the app sending its token makes one active again', function () {
    $member = Member::factory()->for($this->tenant)->create();
    $theirs = Member::factory()->for(Tenant::factory()->create(['id' => 4]))->create();
    $this->travelTo(now()->subDays(60));
    phone($member, 'sixty');
    phone($theirs, 'theirs');
    $this->travel(1)->day();
    phone($member, 'fifty-nine');
    $this->travelTo('2026-11-02T04:00:00Z');

    $this->artisan('push:inactivate-stale')->assertSuccessful();

    $inactive = PushDevice::query()->withoutGlobalScope('tenant')->whereNotNull('inactive_at')->orderBy('device_id')->get(['device_id', 'inactive_reason']);
    expect($inactive->map(fn (PushDevice $device): array => [$device->device_id, $device->inactive_reason->value])->all())->toBe([['sixty', 'stale'], ['theirs', 'stale']]);

    putDevice($member, 'sixty')->assertNoContent();
    expect(CurrentTenant::run(3, fn () => PushDevice::query()->where('device_id', 'sixty')->first()->isActive()))->toBeTrue();
});

test('a Broadcast\'s push goes to each consenting Member\'s every active phone, FCM and APNs alike, with where it leads', function () {
    $twoPhones = Member::factory()->for($this->tenant)->withConsent(['push' => true])->create();
    phone($twoPhones, 'pixel', DevicePlatform::Android);
    phone($twoPhones, 'iphone', DevicePlatform::Ios);
    $signedOut = phone($twoPhones, 'old-pixel');
    CurrentTenant::run(3, fn () => app(PushDevices::class)->signOut($twoPhones, 'old-pixel'));

    pushBroadcast([$twoPhones]);

    $delivery = CurrentTenant::run(3, fn () => PushDelivery::query()->firstOrFail());
    expect([$delivery->status->value, $delivery->devices, $delivery->accepted, $delivery->sent_at?->isToday()])->toBe(['sent', 2, 2, true]);
    $pushes = app(FakePushGateway::class)->all();
    expect(collect($pushes)->pluck('token')->sort()->values()->all())->toBe(['token-iphone', 'token-pixel'])
        ->and(collect($pushes)->pluck('provider')->sort()->values()->all())->toBe(['apns', 'fcm'])
        ->and($pushes[0])->toMatchArray(['title' => 'A treat from Hungry House', 'body' => 'Show it at the counter by Sunday.', 'data' => ['genie_open' => 'home', 'tenant_id' => '3']])
        ->and(collect($pushes)->pluck('token'))->not->toContain($signedOut->token);

    expect(CurrentTenant::run(3, fn () => app(PushDeliveries::class)->summaries([7, 8])))->toBe([
        7 => ['queued' => 0, 'sent' => 1, 'failed' => 0, 'skipped' => 0, 'capped' => 0, 'fallback' => 0],
        8 => null,
    ]);
});

test('Members push cannot reach get the Broadcast\'s SMS instead, if they consent to it: no push consent, no phone, or every phone refused it', function () {
    $reached = Member::factory()->for($this->tenant)->withConsent(['push' => true, 'sms' => true])->create();
    phone($reached, 'reached');
    $noConsent = Member::factory()->for($this->tenant)->withConsent(['push' => false, 'sms' => true])->create();
    phone($noConsent, 'no-consent');
    $noPhone = Member::factory()->for($this->tenant)->withConsent(['push' => true, 'sms' => true])->create();
    $uninstalled = Member::factory()->for($this->tenant)->withConsent(['push' => true, 'sms' => true])->create();
    phone($uninstalled, 'uninstalled');
    app(FakePushGateway::class)->reject('token-uninstalled');
    $noSms = Member::factory()->for($this->tenant)->withConsent(['push' => false, 'sms' => false])->create();

    pushBroadcast([$reached, $noConsent, $noPhone, $uninstalled, $noSms], $this->sms);

    expect(pushStatuses())->toEqual([
        $reached->id => ['sent', null, false],
        $noConsent->id => ['skipped', 'no_consent', true],
        $noPhone->id => ['skipped', 'no_device', true],
        $uninstalled->id => ['failed', null, true],
        $noSms->id => ['skipped', 'no_consent', true],
    ]);
    // The SMS goes to those who consent to it; the refused phone is set inactive.
    expect(smsPhones())->toBe(collect([$noConsent->phone, $noPhone->phone, $uninstalled->phone])->sort()->values()->all())
        ->and(CurrentTenant::run(3, fn () => PushDevice::query()->where('device_id', 'uninstalled')->first()->inactive_reason))->toBe(InactiveReason::Rejected)
        ->and(CurrentTenant::run(3, fn () => SmsDelivery::query()->where('member_id', $noSms->id)->first()->status->value))->toBe('skipped')
        ->and(CurrentTenant::run(3, fn () => app(PushDeliveries::class)->summaries([7])[7]))
        ->toBe(['queued' => 0, 'sent' => 1, 'failed' => 1, 'skipped' => 3, 'capped' => 0, 'fallback' => 4]);
});

test('a Tenant without the mobile app pushes to no one, and its Members get the SMS instead', function () {
    fakeOrganizations([organization(3, 'Hungry House', ['dashboard', 'cdp'])]);
    $member = Member::factory()->for($this->tenant)->withConsent(['push' => true, 'sms' => true])->create();
    phone($member, 'pixel');

    pushBroadcast([$member], $this->sms);

    expect(pushStatuses())->toEqual([$member->id => ['skipped', 'no_mobile_app', true]])
        ->and(app(FakePushGateway::class)->all())->toBe([])
        ->and(smsPhones())->toBe([$member->phone]);
});

test('the frequency cap counts SMS and push together, and a capped Member gets no SMS instead', function () {
    $user = User::factory()->create();
    CurrentTenant::run(3, fn () => app(MessagingSettings::class)->save(new MessagingRules('22:00', '09:00', 1, 3), $user->id));
    $hadSms = Member::factory()->for($this->tenant)->withConsent(['push' => true, 'sms' => true])->create();
    phone($hadSms, 'had-sms');
    $fresh = Member::factory()->for($this->tenant)->withConsent(['push' => true, 'sms' => true])->create();
    phone($fresh, 'fresh');
    CurrentTenant::run(3, fn () => app(SmsDeliveries::class)->broadcast(6, $this->sms, [$hadSms->id]));

    pushBroadcast([$hadSms, $fresh], $this->sms);

    expect(pushStatuses())->toEqual([$hadSms->id => ['skipped', 'capped', false], $fresh->id => ['sent', null, false]])
        ->and(smsPhones())->toBe([$hadSms->phone]);

    // A push counts towards the cap for the next SMS.
    CurrentTenant::run(3, fn () => app(SmsDeliveries::class)->broadcast(8, $this->sms, [$fresh->id]));
    expect(CurrentTenant::run(3, fn () => SmsDelivery::query()->where('member_id', $fresh->id)->first()->skip_reason))->toBe(SkipReason::Capped);
});

test('a push due in the quiet hours waits for them to end, without spending a try', function () {
    $member = Member::factory()->for($this->tenant)->withConsent(['push' => true])->create();
    phone($member, 'pixel');
    // 23:00 in Malaysia.
    $this->travelTo('2026-11-02T15:00:00Z');

    pushBroadcast([$member]);

    $delivery = CurrentTenant::run(3, fn () => PushDelivery::query()->firstOrFail());
    expect([$delivery->status->value, $delivery->held_until?->toIso8601String()])->toBe(['queued', '2026-11-03T01:00:00+00:00'])
        ->and(app(FakePushGateway::class)->all())->toBe([]);

    $this->travelTo('2026-11-03T01:00:00Z');
    $this->artisan('push:release-held')->assertSuccessful();

    expect(CurrentTenant::run(3, fn () => PushDelivery::query()->firstOrFail()->status->value))->toBe('sent')
        ->and(app(FakePushGateway::class)->all())->toHaveCount(1);
});

test('while a provider does not answer, the Member\'s push goes back to the queue, and on the last try it fails and the SMS goes instead', function () {
    app()->instance(PushGateways::class, new PushGateways([]));
    $member = Member::factory()->for($this->tenant)->withConsent(['push' => true, 'sms' => true])->create();
    phone($member, 'pixel');

    pushBroadcast([$member], $this->sms)->assertReleased(30);
    expect(pushStatuses())->toEqual([$member->id => ['queued', null, false]])->and(smsPhones())->toBe([]);

    $ids = CurrentTenant::run(3, fn () => PushDelivery::query()->pluck('id')->all());
    $last = (new DeliverPush(3, $ids))->withFakeQueueInteractions();
    $last->job->attempts = 6;
    app()->call([$last, 'handle']);

    expect(pushStatuses())->toEqual([$member->id => ['failed', null, true]])
        ->and(CurrentTenant::run(3, fn () => PushDelivery::query()->value('failure')))->toBe('No push gateway is set up for fcm.')
        ->and(smsPhones())->toBe([$member->phone]);
});

test('a push test goes to the active phones of the Member with the Test Phone and opens the kind of offer, giving nothing', function () {
    $account = Member::factory()->for($this->tenant)->create(['phone' => '60123456789']);
    phone($account, 'pixel');
    $noPhone = Member::factory()->for($this->tenant)->create();

    $accepted = CurrentTenant::run(3, fn () => app(PushDeliveries::class)->test($account, $this->push, PushLink::of(OfferKind::Voucher, 12), 42));

    expect($accepted)->toBe(1)
        ->and(app(FakePushGateway::class)->all()[0]['data'])->toBe(['genie_open' => 'voucher', 'voucher_id' => '12', 'tenant_id' => '3'])
        ->and(CurrentTenant::run(3, fn () => PushDelivery::query()->first()->only(['member_id', 'sent_to', 'status'])))
        ->toMatchArray(['member_id' => null, 'sent_to' => '••• 6789']);
    expect(fn () => CurrentTenant::run(3, fn () => app(PushDeliveries::class)->test($noPhone, $this->push, PushLink::of(null, null), 42)))
        ->toThrow(TestNotSent::class, 'The Member with this phone has not signed in to the app.');
});

test('FCM is called with a signed-in access token, one request per phone, and its errors say whether the phone is gone, the request refused, or FCM down', function () {
    $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
    openssl_pkey_export($key, $pem);
    Http::fake([
        'oauth2.googleapis.com/token' => Http::response(['access_token' => 'fcm-access', 'expires_in' => 3600]),
        'fcm.googleapis.com/*' => function (Request $request) {
            return match ($request['message']['token']) {
                'ok' => Http::response(['name' => 'projects/genie/messages/1']),
                'gone' => Http::response(['error' => ['status' => 'NOT_FOUND', 'message' => 'Requested entity was not found.', 'details' => [['errorCode' => 'UNREGISTERED']]]], 404),
                'bad' => Http::response(['error' => ['status' => 'INVALID_ARGUMENT', 'message' => 'Message too big', 'details' => [['errorCode' => 'INVALID_ARGUMENT']]]], 400),
                default => Http::response(['error' => ['status' => 'UNAVAILABLE', 'message' => 'Try later']], 503),
            };
        },
    ]);
    $gateway = new FcmGateway(app(Factory::class), Cache::store(), 'genie', ['client_email' => 'cdp@genie.iam.gserviceaccount.com', 'private_key' => $pem]);
    $target = fn (string $token, DevicePlatform $platform = DevicePlatform::Android) => new PushTarget(DeviceProvider::Fcm, $platform, $token);

    $outcomes = $gateway->send($this->push, ['genie_open' => 'home', 'tenant_id' => '3'], [
        'a' => $target('ok'), 'b' => $target('gone'), 'c' => $target('bad'), 'd' => $target('down', DevicePlatform::Ios),
    ]);

    expect(array_map(fn ($outcome) => $outcome->kind, $outcomes))->toBe([
        'a' => PushOutcomeKind::Accepted, 'b' => PushOutcomeKind::Rejected, 'c' => PushOutcomeKind::Refused, 'd' => PushOutcomeKind::Unavailable,
    ])->and($outcomes['b']->failure)->toBe('FCM 404 UNREGISTERED: Requested entity was not found.');

    $sends = Http::recorded(fn (Request $request) => str_contains($request->url(), 'fcm.googleapis.com'));
    expect($sends)->toHaveCount(4);
    [$android] = $sends->first(fn ($pair) => $pair[0]['message']['token'] === 'ok');
    [$iphone] = $sends->first(fn ($pair) => $pair[0]['message']['token'] === 'down');
    expect($android->url())->toBe('https://fcm.googleapis.com/v1/projects/genie/messages:send')
        ->and($android->header('Authorization'))->toBe(['Bearer fcm-access'])
        ->and($android['message'])->toMatchArray([
            'notification' => ['title' => 'A treat from Hungry House', 'body' => 'Show it at the counter by Sunday.'],
            'android' => ['priority' => 'high', 'ttl' => '86400s'],
        ])
        // An object even when empty, as FCM requires.
        ->and(json_decode($android->body(), true)['message']['data'])->toBe(['genie_open' => 'home', 'tenant_id' => '3'])
        ->and($iphone['message']['apns']['headers'])->toMatchArray(['apns-priority' => '10', 'apns-push-type' => 'alert']);
});

test('APNs is called on the phone\'s environment with a signed JWT, and a gone token is told from a refused push and from Apple being down', function () {
    $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
    openssl_pkey_export($key, $pem);
    Http::fake([
        'api.push.apple.com/3/device/ok' => Http::response('', 200, ['apns-id' => 'apns-1']),
        'api.sandbox.push.apple.com/3/device/gone' => Http::response(['reason' => 'Unregistered'], 410),
        'api.push.apple.com/3/device/big' => Http::response(['reason' => 'PayloadTooLarge'], 413),
        'api.push.apple.com/3/device/down' => Http::response(['reason' => 'ServiceUnavailable'], 503),
    ]);
    $gateway = new ApnsGateway(app(Factory::class), Cache::store(), 'KEY123', 'TEAM123', $pem, 'my.genie.app');
    $target = fn (string $token, ApnsEnvironment $environment = ApnsEnvironment::Production) => new PushTarget(DeviceProvider::Apns, DevicePlatform::Ios, $token, $environment);

    $outcomes = $gateway->send($this->push, ['genie_open' => 'profile', 'tenant_id' => '3'], [
        'a' => $target('ok'), 'b' => $target('gone', ApnsEnvironment::Sandbox), 'c' => $target('big'), 'd' => $target('down'),
    ]);

    expect(array_map(fn ($outcome) => $outcome->kind, $outcomes))->toBe([
        'a' => PushOutcomeKind::Accepted, 'b' => PushOutcomeKind::Rejected, 'c' => PushOutcomeKind::Refused, 'd' => PushOutcomeKind::Unavailable,
    ])->and($outcomes['a']->messageId)->toBe('apns-1');

    [$request] = Http::recorded(fn (Request $request) => str_ends_with($request->url(), '/3/device/ok'))->first();
    expect($request->header('apns-topic'))->toBe(['my.genie.app'])
        ->and($request->header('authorization')[0])->toStartWith('bearer ')
        ->and($request->data())->toBe(['aps' => ['alert' => ['title' => 'A treat from Hungry House', 'body' => 'Show it at the counter by Sunday.'], 'sound' => 'default'], 'genie_open' => 'profile', 'tenant_id' => '3']);
});

test('staff add, preselect and remove Test Phones, a Member\'s or not, and the Fake phone shows each device\'s pushes and can reject its token', function () {
    signInToTenant($this->tenant, ['marketer']);
    $member = Member::factory()->for($this->tenant)->withConsent(['push' => true])->create(['phone' => '60123456789']);
    phone($member, 'pixel');

    $this->post('/messaging/test-phones', ['phone' => '03-2222 3333'])->assertSessionHasErrors(['phone' => 'Enter a Malaysian mobile number, for example 12-345 6789.']);
    $this->post('/messaging/test-phones', ['phone' => '012-345 6789'])->assertSessionHasNoErrors();
    $this->post('/messaging/test-phones', ['phone' => '+60 12 345 6789'])->assertSessionHasErrors(['phone' => 'That number is already on the list.']);
    $this->post('/messaging/test-phones', ['phone' => '019-999 9999', 'name' => '  Ops phone  '])->assertSessionHasNoErrors();
    $this->get('/messaging/test-phones')->assertInertia(fn ($page) => $page->component('Messaging/TestPhones')
        ->where('testPhones.0', ['id' => $page->toArray()['props']['testPhones'][0]['id'], 'name' => null, 'phone' => '+60 12-345 6789', 'preselected' => true, 'member' => true, 'devices' => 1])
        ->where('testPhones.1.name', 'Ops phone')->where('testPhones.1.member', false)->where('testPhones.1.devices', 0));

    pushBroadcast([$member]);
    $this->get('/dev/fake-phone')->assertInertia(fn ($page) => $page->where('devices.0.token', 'token-pixel')
        ->where('devices.0.member', '+60123456789')->where('devices.0.rejected', false)->where('devices.0.pushes.0.opens', 'home'));
    $this->post('/dev/fake-phone/reject', ['token' => 'token-pixel'])->assertRedirect('/dev/fake-phone');
    $this->get('/dev/fake-phone')->assertInertia(fn ($page) => $page->where('devices.0.rejected', true));

    [$id, $ops] = array_column($this->get('/messaging/test-phones')->viewData('page')['props']['testPhones'], 'id');
    $this->patch("/messaging/test-phones/{$ops}", ['preselected' => false]);
    $this->from('/messaging/test-phones')->delete("/messaging/test-phones/{$id}")->assertRedirect('/messaging/test-phones');
    $this->get('/messaging/test-phones')->assertInertia(fn ($page) => $page->has('testPhones', 1)->where('testPhones.0.preselected', false));
});
