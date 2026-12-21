<?php

use App\Cdp\LoyaltyProgrammeCache;
use App\Http\Terminal\MembersController;
use App\Models\IdempotencyKey;
use Genie\Auth\Testing\FakeOrganizations;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\FakeCdp;

/*
 * Members at the till through the CDP (B11): GET /members/lookup, POST /members and GET /loyalty/programme pass the
 * CDP's answers on, with the device's outlet, the Tenant and the request ID; the POS stores none of them.
 */

beforeEach(function () {
    fakeBackOffice([
        FakeOrganizations::organization(3, 'Hungry House', ['pos', 'cdp']),
        FakeOrganizations::organization(4, 'Kopi Lane', ['pos']),
    ]);
    $this->cdp = fakeCdp();
    $this->outlet = outlet();
    $this->counter = counter($this->outlet);
    [$this->device, $this->token] = pairedDevice($this->counter);
    $this->aisyah = staffMember($this->outlet);
});

/** POST /members as the till sends it, Aisyah asking. */
function signUp(array $more = [], ?string $key = null): TestResponse
{
    return terminal('POST', 'members', test()->token, [
        'phone' => '012-345 6789',
        'first_name' => 'Aina',
        'email' => 'aina@example.com',
        'consent' => ['sms' => true, 'email' => false, 'whatsapp' => true],
        'staff_id' => test()->aisyah->id,
        ...$more,
    ], ['Idempotency-Key' => $key ?? (string) Str::uuid7()]);
}

test('a member is found by number, at the device\'s outlet, and nothing of them is stored', function () {
    $requestId = (string) Str::uuid7();

    terminal('GET', 'members/lookup?phone='.urlencode('+60123456789'), $this->token, headers: ['Genie-Request-Id' => $requestId])
        ->assertOk()
        ->assertExactJson(FakeCdp::member());

    [$call] = $this->cdp->calls('members/lookup');
    parse_str((string) parse_url($call->url(), PHP_URL_QUERY), $query);
    expect($query)->toBe(['phone' => '+60123456789', 'outlet_id' => $this->outlet->id])
        ->and($call->method())->toBe('GET')
        ->and($call->header('Authorization'))->toBe(['Bearer cdp-token-1'])
        ->and($call->header('Genie-Tenant-Id'))->toBe(['3'])
        ->and($call->header('Genie-Request-Id'))->toBe([$requestId])
        ->and(DB::table('member_captures')->count())->toBe(0)
        ->and(DB::table('cdp_outbox')->count())->toBe(0);
});

test('a number with no member is member_not_found, and one that is no mobile invalid_phone', function () {
    $this->cdp->notFound();
    assertProblem(terminal('GET', 'members/lookup?phone=0123456789', $this->token), 404, 'member_not_found');

    $this->cdp->invalidPhone();
    assertProblem(terminal('GET', 'members/lookup?phone=12', $this->token), 422, 'invalid_phone')
        ->assertJsonPath('errors.phone.0', 'The phone must be a Malaysian mobile number.');
});

test('a lookup needs a number', function () {
    assertProblem(terminal('GET', 'members/lookup', $this->token), 422, 'validation_failed')
        ->assertJsonValidationErrors('phone');

    expect($this->cdp->calls())->toBe([]);
});

test('a customer is signed up with the consent they gave, asked by the staff member, under a key of the device\'s own', function () {
    $key = (string) Str::uuid7();

    signUp(key: $key)->assertCreated()->assertExactJson(FakeCdp::member(['first_name' => 'Aina']));

    [$call] = $this->cdp->calls('members');
    expect($call->method())->toBe('POST')
        ->and($call->data())->toBe([
            'phone' => '012-345 6789',
            'first_name' => 'Aina',
            'email' => 'aina@example.com',
            'outlet_id' => $this->outlet->id,
            'consent' => ['sms' => true, 'email' => false, 'whatsapp' => true],
            'asked_by' => ['pos_staff_id' => $this->aisyah->id],
        ])
        ->and($call->header('Idempotency-Key'))->toBe([MembersController::cdpKey($this->device->id, $key)])
        ->and($call->header('Idempotency-Key')[0])->not->toContain($key)
        ->and(IdempotencyKey::query()->withoutGlobalScopes()->count())->toBe(0);
});

test('a customer who is a member already is 200 with them, and the name and email may be left out', function () {
    $this->cdp->existing();

    signUp(['first_name' => null, 'email' => null])->assertOk()->assertJsonPath('member_id', FakeCdp::MEMBER_ID);

    expect($this->cdp->calls('members')[0]->data())->toMatchArray(['first_name' => null, 'email' => null]);
});

test('a sign-up retried with its key sends the CDP the same key', function () {
    $key = (string) Str::uuid7();
    signUp(key: $key)->assertCreated();
    signUp(key: $key)->assertCreated();

    $keys = array_map(fn (Request $call) => $call->header('Idempotency-Key')[0], $this->cdp->calls('members'));
    expect($keys)->toHaveCount(2)->and($keys[0])->toBe($keys[1]);
});

test('a sign-up asked by someone not on the outlet\'s active staff is refused before the CDP', function (Closure $staffId) {
    assertProblem(signUp(['staff_id' => $staffId()]), 422, 'validation_failed')->assertJsonValidationErrors('staff_id');

    expect($this->cdp->calls())->toBe([]);
})->with([
    'unknown' => [fn () => (string) Str::uuid7()],
    'inactive' => [fn () => staffMember(test()->outlet, ['code' => 'HH-0150', 'active' => false])->id],
    'of another outlet' => [fn () => staffMember(outlet(attributes: ['code' => 'KLCC', 'name' => 'Suria KLCC']), ['code' => 'HH-0151'])->id],
]);

test('a sign-up needs its Idempotency-Key and the consent on every channel', function () {
    assertProblem(terminal('POST', 'members', $this->token, ['phone' => '0123456789']), 400, 'invalid_request');
    assertProblem(signUp(['consent' => ['sms' => true]]), 422, 'validation_failed')
        ->assertJsonValidationErrors(['consent.email', 'consent.whatsapp']);

    expect($this->cdp->calls())->toBe([]);
});

test('the CDP out of reach is cdp_unavailable, for the till to capture the customer on the order', function (Closure $cdp) {
    Sleep::fake();
    $cdp($this->cdp);

    assertProblem(terminal('GET', 'members/lookup?phone=0123456789', $this->token), 503, 'cdp_unavailable');
    assertProblem(signUp(), 503, 'cdp_unavailable');
})->with([
    'unreachable' => [fn (FakeCdp $cdp) => $cdp->unreachable()],
    'a server error' => [fn (FakeCdp $cdp) => $cdp->refuse(500, 'server_error')],
    'down for maintenance' => [fn (FakeCdp $cdp) => $cdp->refuse(503, 'unavailable')],
    'rate limited, still after waiting once' => [fn (FakeCdp $cdp) => $cdp->refuse(429, 'too_many_requests', ['Retry-After' => '1'])],
    'rate limited for longer than the call may take' => [fn (FakeCdp $cdp) => $cdp->refuse(429, 'too_many_requests', ['Retry-After' => '30'])],
]);

test('a rate limit within the call\'s time is waited out once', function () {
    Sleep::fake();
    $this->cdp->then(429, FakeCdp::problem(429, 'too_many_requests'), ['Retry-After' => '2']);

    terminal('GET', 'members/lookup?phone=0123456789', $this->token)->assertOk();

    Sleep::assertSleptTimes(1);
    Sleep::assertSequence([Sleep::for(2)->seconds()]);
    expect($this->cdp->calls('members/lookup'))->toHaveCount(2);
});

test('a token the CDP turns away is fetched again once', function () {
    terminal('GET', 'members/lookup?phone=0123456789', $this->token)->assertOk();
    $this->cdp->then(401, FakeCdp::problem(401, 'unauthenticated'));

    terminal('GET', 'members/lookup?phone=0123456789', $this->token)->assertOk();

    expect($this->cdp->tokens())->toBe(2)
        ->and(array_map(fn (Request $call) => $call->header('Authorization')[0], $this->cdp->calls('members/lookup')))
        ->toBe(['Bearer cdp-token-1', 'Bearer cdp-token-1', 'Bearer cdp-token-2']);
});

test('a call the CDP refuses for the POS\'s own fault is cdp_error, logged', function () {
    Log::spy();
    $this->cdp->refuse(400, 'invalid_request');

    assertProblem(terminal('GET', 'members/lookup?phone=0123456789', $this->token), 502, 'cdp_error');

    Log::shouldHaveReceived('error')->withArgs(fn (string $message, array $context) => $context['cdp_code'] === 'invalid_request')->once();
});

test('a Tenant with the POS and no CDP has no members: cdp_not_entitled, no call to the CDP', function () {
    $counter = counter(outlet(4));
    [, $token] = pairedDevice($counter);

    assertProblem(terminal('GET', 'members/lookup?phone=0123456789', $token), 403, 'cdp_not_entitled');
    assertProblem(terminal('POST', 'members', $token, [], ['Idempotency-Key' => (string) Str::uuid7()]), 403, 'cdp_not_entitled');
    assertProblem(terminal('GET', 'loyalty/programme', $token), 403, 'cdp_not_entitled');

    expect($this->cdp->calls())->toBe([])
        ->and(terminal('GET', 'device', $token)->json('members'))->toBeFalse()
        ->and(terminal('GET', 'device', $this->token)->json('members'))->toBeTrue();
});

test('a Tenant the CDP says lost it is cdp_not_entitled', function () {
    $this->cdp->refuse(403, 'cdp_not_entitled');

    assertProblem(terminal('GET', 'members/lookup?phone=0123456789', $this->token), 403, 'cdp_not_entitled');
});

test('the programme is passed on with its ETag, and kept for five minutes', function () {
    terminal('GET', 'loyalty/programme', $this->token)
        ->assertOk()
        ->assertHeader('ETag', '"programme-3"')
        ->assertExactJson(FakeCdp::programme());
    terminal('GET', 'loyalty/programme', $this->token)->assertOk();

    expect($this->cdp->calls('loyalty/programme'))->toHaveCount(1);
});

test('the programme is asked again after five minutes, with its ETag, and a change is passed on', function () {
    terminal('GET', 'loyalty/programme', $this->token)->assertOk();
    $this->travel(LoyaltyProgrammeCache::FRESH_SECONDS + 1)->seconds();

    terminal('GET', 'loyalty/programme', $this->token)->assertOk()->assertJsonPath('version', 3);
    $this->travel(LoyaltyProgrammeCache::FRESH_SECONDS + 1)->seconds();
    $this->cdp->programmeChanged(4);
    terminal('GET', 'loyalty/programme', $this->token)->assertOk()->assertHeader('ETag', '"programme-4"')->assertJsonPath('version', 4);

    $calls = $this->cdp->calls('loyalty/programme');
    expect($calls)->toHaveCount(3)
        ->and($calls[1]->header('If-None-Match'))->toBe(['"programme-3"'])
        ->and($this->cdp->calls('loyalty/programme'))->toHaveCount(3);
});

test('a device with the programme\'s ETag is answered 304', function () {
    terminal('GET', 'loyalty/programme', $this->token, headers: ['If-None-Match' => '"programme-3"'])
        ->assertStatus(304)
        ->assertHeader('ETag', '"programme-3"')
        ->assertNoContent(304);
    terminal('GET', 'loyalty/programme', $this->token, headers: ['If-None-Match' => '"programme-2"'])->assertOk();
});

test('the programme is served from the POS\'s copy while the CDP is down, for up to 7 days', function () {
    terminal('GET', 'loyalty/programme', $this->token)->assertOk();
    $this->cdp->unreachable();

    $this->travel(6)->days();
    terminal('GET', 'loyalty/programme', $this->token)->assertOk()->assertJsonPath('version', 3);

    $this->travel(2)->days();
    assertProblem(terminal('GET', 'loyalty/programme', $this->token), 503, 'cdp_unavailable');
});

test('the programme of a Tenant the CDP says lost it is forgotten', function () {
    terminal('GET', 'loyalty/programme', $this->token)->assertOk();
    $this->travel(LoyaltyProgrammeCache::FRESH_SECONDS + 1)->seconds();
    $this->cdp->refuse(403, 'cdp_not_entitled');

    assertProblem(terminal('GET', 'loyalty/programme', $this->token), 403, 'cdp_not_entitled');
    $this->cdp->unreachable();
    assertProblem(terminal('GET', 'loyalty/programme', $this->token), 503, 'cdp_unavailable');
});

test('a CDP with no URL configured is cdp_unavailable, and nothing is sent', function () {
    config(['cdp.url' => null]);

    assertProblem(terminal('GET', 'members/lookup?phone=0123456789', $this->token), 503, 'cdp_unavailable');

    expect($this->cdp->calls())->toBe([]);
});
