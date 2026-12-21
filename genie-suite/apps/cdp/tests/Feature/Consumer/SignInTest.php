<?php

use App\Customer\Members\Channel;
use App\Customer\Members\ConsentSource;
use App\Customer\Members\Member;
use App\Customer\Members\MemberConsent;
use App\Customer\Messaging\FakeSmsGateway;
use App\Customer\Messaging\SmsGateways;
use App\Customer\Messaging\SmsOtpSender;
use App\Customer\Otp\LogOtpSender;
use App\Customer\Otp\OtpChallenge;
use App\Customer\Otp\OtpPurpose;
use App\Customer\Otp\OtpSender;
use App\Customer\Otp\TestPhones;
use App\Customer\SignIn\MemberTokens;
use App\Tenancy\CurrentTenant;
use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

beforeEach(function () {
    fakeGeniePos();
    $this->travelTo('2026-10-28T04:00:00Z');
    $this->otp = fakeOtpSender();
    $this->ticked = ['outlet_id' => 'OUT-12', 'consent' => ['sms' => true, 'email' => false, 'whatsapp' => true]];
});

/**
 * The Member Token's claims, checked against the CDP's published keys.
 *
 * @return array<string, mixed>
 */
function memberTokenClaims(string $token): array
{
    $keys = JWK::parseKeySet(test()->getJson('/.well-known/jwks.json')->assertOk()->json());

    // At the test's time, not the clock's. The library's clock is shared, so it is put back.
    JWT::$timestamp = now()->getTimestamp();

    try {
        return (array) JWT::decode($token, $keys);
    } finally {
        JWT::$timestamp = null;
    }
}

test('a Member signs in with the code sent to their phone, and gets a Member Token for 12 hours, the mini program\'s longest sign-in', function () {
    enableLoyalty();
    $member = Member::factory()->create(['tenant_id' => 3, 'phone' => '60123456789', 'first_name' => 'Aina']);

    $sent = signInCode('012-345 6789')->assertCreated()->assertJson(['sent_to' => '••• 6789', 'expires_at' => '2026-10-28T04:05:00Z']);
    $challenge = $sent->json('challenge_id');
    expect(array_keys($sent->json()))->toBe(['challenge_id', 'sent_to', 'expires_at'])
        ->and($this->otp->sent[0][0])->toBe('60123456789');

    $response = verifySignIn($challenge, $this->otp->last(), $this->ticked)->assertOk()
        ->assertJson(['token_type' => 'Bearer', 'expires_at' => '2026-10-28T16:00:00Z', 'member' => ['member_id' => $member->id, 'first_name' => 'Aina', 'points_balance' => 0]]);

    expect(memberTokenClaims($response->json('token')))->toBe([
        'iss' => config('app.url'),
        'aud' => 'genie-mini-program',
        'sub' => $member->id,
        'tenant_id' => 3,
        'iat' => 1_793_160_000,
        'exp' => 1_793_203_200,
    ])->and(CurrentTenant::run(3, fn () => $member->fresh()->phone_verified_at?->toIso8601ZuluString()))->toBe('2026-10-28T04:00:00Z');
});

test('the mobile app\'s backend signs its customers in the same way, and gets Member Tokens for itself, for 30 days', function () {
    $member = Member::factory()->create(['tenant_id' => 3, 'phone' => '60123456789']);
    $headers = fn (): array => mobileAppHeaders(headers: ['Idempotency-Key' => (string) Str::uuid(), 'Genie-Device-Id' => 'phone-1']);

    $challenge = $this->postJson('/api/v1/consumer/members/otp', ['phone' => '0123456789'], $headers())->assertCreated()->json('challenge_id');
    $response = $this->postJson('/api/v1/consumer/members/verify', ['challenge_id' => $challenge, 'code' => $this->otp->last(), ...$this->ticked], $headers())
        ->assertOk()->assertJson(['expires_at' => '2026-11-27T04:00:00Z']);

    expect(memberTokenClaims($response->json('token')))->toMatchArray(['aud' => 'genie-mobile-app', 'sub' => $member->id, 'exp' => 1_795_752_000]);
});

test('the right code signs a new phone up, at the outlet, with the consent left ticked', function () {
    $challenge = signInCode('+60198765432')->assertCreated()->json('challenge_id');

    $response = verifySignIn($challenge, $this->otp->last(), [...$this->ticked, 'first_name' => ' Mei '])->assertCreated();

    CurrentTenant::run(3, function () use ($response) {
        $member = Member::query()->sole();

        expect($response->json('member'))->toMatchArray(['member_id' => $member->id, 'first_name' => 'Mei'])
            ->and(memberTokenClaims($response->json('token'))['sub'])->toBe($member->id)
            ->and([$member->phone, $member->join_source->value, $member->joined_outlet_id, $member->phone_verified_at->toIso8601ZuluString()])
            ->toBe(['60198765432', 'mini_program', 'OUT-12', '2026-10-28T04:00:00Z'])
            ->and(MemberConsent::query()->orderBy('channel')->get()->map(fn (MemberConsent $row) => [$row->channel->value, $row->granted, $row->source->value, $row->outlet_id])->all())
            ->toBe([['email', false, 'mini_program', 'OUT-12'], ['sms', true, 'mini_program', 'OUT-12'], ['whatsapp', true, 'mini_program', 'OUT-12']]);
    });
});

test('a phone the mobile app signs up joins in the app, with its consent recorded as the app\'s (slice 13c, R2)', function () {
    $headers = fn (): array => mobileAppHeaders(headers: ['Idempotency-Key' => (string) Str::uuid(), 'Genie-Device-Id' => 'phone-1']);
    $challenge = $this->postJson('/api/v1/consumer/members/otp', ['phone' => '+60198765432'], $headers())->assertCreated()->json('challenge_id');

    $this->postJson('/api/v1/consumer/members/verify', ['challenge_id' => $challenge, 'code' => $this->otp->last(), ...$this->ticked], $headers())->assertCreated();

    CurrentTenant::run(3, function () {
        expect(Member::query()->sole()->join_source->value)->toBe('app')
            ->and(MemberConsent::query()->orderBy('channel')->pluck('source')->map->value->unique()->all())->toBe(['app']);
    });
});

test('push consent is asked by the mobile app only: its sign-up records it, and the mini program sending it is refused (slice 9c)', function () {
    $consent = ['outlet_id' => 'OUT-12', 'consent' => [...$this->ticked['consent'], 'push' => true]];
    $challenge = signInCode('+60123456789')->assertCreated()->json('challenge_id');
    verifySignIn($challenge, $this->otp->last(), $consent)->assertBadRequest()->assertJson(['errors' => ['consent.push' => ['Only the mobile app asks for push consent.']]]);

    $headers = fn (): array => mobileAppHeaders(headers: ['Idempotency-Key' => (string) Str::uuid(), 'Genie-Device-Id' => 'phone-1']);
    $challenge = $this->postJson('/api/v1/consumer/members/otp', ['phone' => '+60198765432'], $headers())->assertCreated()->json('challenge_id');
    $this->postJson('/api/v1/consumer/members/verify', ['challenge_id' => $challenge, 'code' => $this->otp->last(), ...$consent], $headers())->assertCreated();

    CurrentTenant::run(3, fn () => expect(Member::grantedChannels([Member::query()->sole()->id])->first())->toContain(Channel::Push));
});

test('an existing Member\'s profile and consent are left as they are, so signing in never undoes an opt-out', function () {
    $member = Member::factory()->create(['tenant_id' => 3, 'phone' => '60123456789', 'first_name' => 'Aina']);
    CurrentTenant::run(3, fn () => MemberConsent::query()->create(['member_id' => $member->id, 'channel' => Channel::Sms, 'granted' => false, 'source' => ConsentSource::OptOutPage, 'recorded_at' => now()->subDay()]));

    $challenge = signInCode('0123456789')->json('challenge_id');
    verifySignIn($challenge, $this->otp->last(), [...$this->ticked, 'first_name' => 'Someone else'])->assertOk()->assertJsonPath('member.first_name', 'Aina');

    expect(CurrentTenant::run(3, fn () => MemberConsent::query()->get()->map(fn (MemberConsent $row) => [$row->channel->value, $row->granted])->all()))->toBe([['sms', false]]);
});

test('a wrong code takes a try, and a used code signs nobody in again', function () {
    $challenge = signInCode('0198765432')->json('challenge_id');
    $code = $this->otp->last();

    verifySignIn($challenge, $code === '000000' ? '111111' : '000000', $this->ticked)->assertStatus(422)->assertJson(['code' => 'otp_invalid', 'attempts_left' => 4]);
    verifySignIn($challenge, $code, $this->ticked)->assertCreated();
    verifySignIn($challenge, $code, $this->ticked)->assertStatus(409)->assertJsonPath('code', 'otp_expired');
});

test('a new code for the phone ends the one before, and a code expires after five minutes', function () {
    $first = signInCode('0198765432')->json('challenge_id');
    $firstCode = $this->otp->last();
    $second = signInCode('0198765432')->assertCreated()->json('challenge_id');

    verifySignIn($first, $firstCode, $this->ticked)->assertStatus(409)->assertJsonPath('code', 'otp_expired');

    $this->travel(5)->minutes();
    verifySignIn($second, $this->otp->last(), $this->ticked)->assertStatus(409)->assertJsonPath('code', 'otp_expired');
});

test('after five wrong tries the code is no use', function () {
    $challenge = signInCode('0198765432')->json('challenge_id');
    $wrong = $this->otp->last() === '000000' ? '111111' : '000000';

    foreach ([4, 3, 2, 1, 0] as $left) {
        verifySignIn($challenge, $wrong, $this->ticked)->assertStatus(422)
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJson(['code' => 'otp_invalid', 'attempts_left' => $left]);
    }

    verifySignIn($challenge, $this->otp->last(), $this->ticked)->assertStatus(409)->assertJsonPath('code', 'otp_expired');
    expect(CurrentTenant::run(3, fn () => Member::query()->count()))->toBe(0);
});

test('only the code\'s HMAC is kept, with the phone it went to, and codes are pruned after a day', function () {
    signInCode('0198765432')->assertCreated();
    $challenge = CurrentTenant::run(3, fn () => OtpChallenge::query()->sole());

    expect($challenge->code_hash)->toHaveLength(64)->not->toContain($this->otp->last())
        ->and($challenge->getAttributes())->not->toHaveKey('code')
        ->and([$challenge->phone, $challenge->member_id, $challenge->purpose])->toBe(['60198765432', null, OtpPurpose::SignIn]);

    CurrentTenant::run(3, fn () => OtpChallenge::query()->update(['created_at' => now()->subHours(25)]));
    $this->artisan('model:prune', ['--model' => [OtpChallenge::class]]);
    expect(CurrentTenant::run(3, fn () => OtpChallenge::query()->count()))->toBe(0);
});

test('codes are limited per phone and per device', function () {
    foreach (range(1, 3) as $sent) {
        signInCode('0198765432', "device-{$sent}")->assertCreated();
    }

    signInCode('0198765432', 'device-4')->assertStatus(429)->assertJsonPath('code', 'rate_limited')->assertHeader('Retry-After');
    signInCode('0198765433', 'device-4')->assertCreated();

    // Ten codes from one device, to four phones, then no more.
    foreach ([1, 1, 1, 2, 2, 2, 3, 3, 3, 4] as $n) {
        signInCode("011234500{$n}", 'shared-device')->assertCreated();
    }

    signInCode('0112345004', 'shared-device')->assertStatus(429)->assertJsonPath('code', 'rate_limited');
});

test('checking codes is limited per device', function () {
    $challenge = signInCode('0198765432')->json('challenge_id');
    $wrong = $this->otp->last() === '999999' ? '888888' : '999999';

    // Five wrong tries, then a code with none left.
    foreach (range(1, 20) as $try) {
        verifySignIn($challenge, $wrong, $this->ticked, 'guessing-device')->assertStatus($try <= 5 ? 422 : 409);
    }

    verifySignIn($challenge, $wrong, $this->ticked, 'guessing-device')->assertStatus(429)->assertJsonPath('code', 'rate_limited');
});

test('a signed-in Member earns on the order the mini program reports completed', function () {
    enableLoyalty();
    $challenge = signInCode('0198765432')->json('challenge_id');
    $token = verifySignIn($challenge, $this->otp->last(), $this->ticked)->assertCreated()->json('token');

    deliverFromMiniProgram(miniProgramOrder(['member' => ['member_id' => memberTokenClaims($token)['sub']], 'totals' => ['gross' => 2320, 'collected' => 2320, 'currency' => 'MYR']]));

    expect(CurrentTenant::run(3, fn () => Member::query()->sole()->id))->toBe(memberTokenClaims($token)['sub'])
        ->and(collect(ledger(CurrentTenant::run(3, fn () => Member::query()->sole())))->sum(1))->toBe(23);
});

test('lookup and sign-up without a code are not on the consumer API', function () {
    // `members/lookup` reads as an account's member_id, which is the app's only (R1).
    expect(consumerGet('members/lookup', ['phone' => '0123456789'])->status())->toBeIn([403, 404, 405])
        ->and(consumerPost('members', ['phone' => '0123456789', ...$this->ticked])->status())->toBeIn([404, 405]);
});

test('a phone that is not a Malaysian mobile is 422 invalid_phone, and nothing is sent', function () {
    signInCode('03-1234 5678')->assertStatus(422)->assertJsonPath('code', 'invalid_phone');

    expect($this->otp->sent)->toBe([]);
});

test('a sign-in that breaks the contract is 400 with what is wrong', function (array $change, string $field) {
    $challenge = signInCode('0198765432')->json('challenge_id');
    $response = verifySignIn($challenge, test()->otp->last(), [...test()->ticked, ...$change])->assertStatus(400)->assertJsonPath('code', 'invalid_request');

    expect($response->json('errors'))->toHaveKey($field);
})->with([
    'no consent' => [['consent' => null], 'consent'],
    'a channel missing' => [['consent' => ['sms' => true, 'email' => false]], 'consent.whatsapp'],
    'no outlet' => [['outlet_id' => null], 'outlet_id'],
    'a code that is not 6 digits' => [['code' => '12345'], 'code'],
]);

test('the sign-in endpoints need the customer\'s device', function () {
    $this->postJson('/api/v1/consumer/members/otp', ['phone' => '0198765432'], miniProgramHeaders(headers: ['Idempotency-Key' => (string) Str::uuid()]))
        ->assertStatus(400)->assertJsonPath('code', 'invalid_request');

    expect($this->otp->sent)->toBe([]);
});

test('a Test Phone signs in with its fixed code, sends nothing, and is not rate limited', function () {
    config(['cdp.otp.test_phones' => ['+60100000001' => '123456']]);

    foreach (range(1, 5) as $try) {
        $challenge = signInCode('010-000 0001', 'device-1')->assertCreated()->json('challenge_id');
    }

    verifySignIn($challenge, '123456', $this->ticked)->assertCreated();
    expect($this->otp->sent)->toBe([]);
});

test('the CDP refuses to start in production with a Test Phone', function () {
    config(['cdp.otp.test_phones' => ['+60100000001' => '123456']]);
    $this->app->detectEnvironment(fn () => 'production');

    expect(fn () => TestPhones::ensureAllowed($this->app))->toThrow(LogicException::class, 'Test Phones are never allowed in production');

    config(['cdp.otp.test_phones' => []]);
    TestPhones::ensureAllowed($this->app);
});

test('Test Phones must be Malaysian mobiles with 6-digit codes', function (array $phones) {
    config(['cdp.otp.test_phones' => $phones]);

    expect(fn () => TestPhones::ensureAllowed($this->app))->toThrow(LogicException::class);
})->with([
    'a landline' => [['+60312345678' => '123456']],
    'a short code' => [['+60100000001' => '1234']],
]);

test('the CDP publishes its public keys, with the previous key while one is rotated', function () {
    $jwks = $this->getJson('/.well-known/jwks.json')->assertOk()->assertHeader('Cache-Control', 'max-age=3600, public');

    expect($jwks->json('keys'))->toHaveCount(1)
        ->and($jwks->json('keys.0'))->toHaveKeys(['kid', 'kty', 'crv', 'x', 'y', 'alg', 'use'])
        ->and($jwks->json('keys.0'))->toMatchArray(['kty' => 'EC', 'crv' => 'P-256', 'alg' => 'ES256', 'use' => 'sig'])
        ->and($jwks->json('keys.0'))->not->toHaveKey('d');

    $previous = openssl_pkey_get_details(openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']))['key'];
    config(['cdp.member_tokens.previous_public_key' => $previous]);

    expect($this->getJson('/.well-known/jwks.json')->json('keys'))->toHaveCount(2);
});

test('member-tokens:key writes a signing key once, and keeps it after', function () {
    $path = storage_path('framework/testing/member-token-'.Str::random(8).'.pem');
    config(['cdp.member_tokens.private_key' => null, 'cdp.member_tokens.private_key_path' => $path]);

    $this->artisan('member-tokens:key')->assertSuccessful();
    $key = File::get($path);
    $this->artisan('member-tokens:key')->assertSuccessful();

    expect(File::get($path))->toBe($key)
        ->and(openssl_pkey_get_details(openssl_pkey_get_private($key))['ec']['curve_name'])->toBe('prime256v1')
        ->and(substr(sprintf('%o', fileperms($path)), -3))->toBe('600');

    $this->getJson('/.well-known/jwks.json')->assertOk()->assertJsonCount(1, 'keys');
    File::delete($path);
});

test('in dev the code goes to the otp log and the Fake phone, on staging through the fake gateway, and in production through the SMS gateways', function () {
    Log::shouldReceive('channel')->twice()->with('otp')->andReturnSelf();
    Log::shouldReceive('info')->twice()->withArgs(fn (string $message, array $context) => preg_match('/^OTP \d{6} for challenge [0-9a-f-]{36}$/', $message) === 1
        && $context['sent_to'] === '••• 6789' && $context['purpose'] === 'sign_in');

    $challenge = new OtpChallenge(['tenant_id' => 3, 'purpose' => 'sign_in']);
    $challenge->id = (string) Str::uuid();
    (new LogOtpSender)->send('60123456789', '123456', $challenge);

    $this->app->forgetInstance(OtpSender::class);
    $this->app->detectEnvironment(fn () => 'local');
    CurrentTenant::run(3, fn () => app(OtpSender::class)->send('60123456789', '654321', $challenge));

    expect(app(FakeSmsGateway::class)->all()[0])->toMatchArray(['tenantId' => 3, 'phone' => '60123456789'])
        ->and(app(FakeSmsGateway::class)->all()[0]['text'])->toContain('654321');

    $this->app->forgetInstance(SmsGateways::class);
    $this->app->detectEnvironment(fn () => 'staging');

    expect(app(OtpSender::class))->toBeInstanceOf(SmsOtpSender::class)
        ->and(app(SmsGateways::class)->names())->toBe(['fake']);

    $this->app->forgetInstance(SmsGateways::class);
    $this->app->detectEnvironment(fn () => 'production');

    expect(fn () => app(OtpSender::class))->toThrow(LogicException::class, 'The fake SMS gateway only keeps messages for the Fake phone');

    config(['cdp.sms.gateways' => ['isms']]);
    $this->app->forgetInstance(SmsGateways::class);

    expect(app(OtpSender::class))->toBeInstanceOf(SmsOtpSender::class)
        ->and(app(SmsGateways::class)->names())->toBe(['isms']);
});

test('a token lasts as long as its client\'s setting says, and never less than one hour or one day', function (array $settings, string $audience, string $expires) {
    config(['cdp.member_tokens.mini_program_hours' => $settings[0], 'cdp.member_tokens.mobile_app_days' => $settings[1]]);
    $member = Member::factory()->create(['tenant_id' => 3]);

    [, $expiresAt] = app(MemberTokens::class)->issue($member, $audience);

    expect($expiresAt->toIso8601ZuluString())->toBe($expires);
})->with([
    'the mini program, set to 6 hours' => [[6, 30], 'genie-mini-program', '2026-10-28T10:00:00Z'],
    'the app, set to 7 days' => [[12, 7], 'genie-mobile-app', '2026-11-04T04:00:00Z'],
    'the mini program, set empty' => [['', 30], 'genie-mini-program', '2026-10-28T05:00:00Z'],
    'the app, set to 0' => [[12, 0], 'genie-mobile-app', '2026-10-29T04:00:00Z'],
]);
