<?php

use App\Customer\Members\Channel;
use App\Customer\Members\Member;
use App\Customer\Members\MemberConsent;
use App\Customer\SignIn\MemberTokens;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Firebase\JWT\JWT;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    Tenant::factory()->create(['id' => 4, 'name' => 'Kopi Corner']);
    $this->travelTo('2026-10-30T04:00:00Z');
    $this->member = Member::factory()->for(Tenant::find(3))->withConsent(['sms' => true, 'email' => true, 'whatsapp' => true])->create(['phone' => '60123456789']);
});

function optOutToken(Member $member, string $audience = 'genie-mini-program'): string
{
    return app(MemberTokens::class)->issue($member, $audience)[0];
}

/**
 * @return list<array{string, bool, string}> the Member's consent rows, oldest first: channel, granted, source
 */
function consentHistory(Member $member): array
{
    return CurrentTenant::run($member->tenant_id, fn () => MemberConsent::query()->where('member_id', $member->id)->orderBy('id')->get()
        ->map(fn (MemberConsent $row): array => [$row->channel->value, $row->granted, $row->source->value])->all());
}

test('a Member Token posted to the page stops marketing on every channel at the Member\'s Tenant, and says so (slice 9b)', function () {
    $elsewhere = Member::factory()->for(Tenant::find(4))->withConsent(['sms' => true])->create(['phone' => '60123456789']);
    $before = consentHistory($this->member);

    $this->post('/o', ['member_token' => optOutToken($this->member)])
        ->assertOk()
        ->assertSee('Hungry House will no longer send you marketing messages.')
        ->assertDontSee($this->member->phone)
        ->assertHeader('Referrer-Policy', 'no-referrer')
        ->assertHeader('X-Robots-Tag', 'noindex')
        ->assertCookieMissing(config('session.cookie'));

    $withdrawn = [['sms', false, 'opt_out_page'], ['email', false, 'opt_out_page'], ['whatsapp', false, 'opt_out_page']];
    expect(consentHistory($this->member))->toBe([...$before, ...$withdrawn])
        // The same phone at another Tenant is another Member, untouched.
        ->and(consentHistory($elsewhere))->toBe([['sms', true, 'pos']]);

    // The app's token works too, and posting again changes nothing.
    $this->post('/o', ['member_token' => optOutToken($this->member, 'genie-mobile-app')])->assertOk()->assertSee('You are opted out');
    expect(consentHistory($this->member))->toBe([...$before, ...$withdrawn]);
});

test('without a good Member Token in the body, the page says the link no longer works and nothing changes', function (Closure $request) {
    $before = consentHistory($this->member);

    $request($this)->assertForbidden()->assertSee('This link no longer works')->assertDontSee('Hungry House');

    expect(consentHistory($this->member))->toBe($before);
})->with([
    'no token' => fn ($test) => $test->post('/o'),
    'a GET, even with the token in the URL' => fn ($test) => $test->get('/o?member_token='.optOutToken($test->member)),
    'not a token' => fn ($test) => $test->post('/o', ['member_token' => 'not-a-token']),
    'expired' => fn ($test) => $test->post('/o', ['member_token' => tap(optOutToken($test->member), fn () => $test->travel(31)->days())]),
    'issued to another client' => fn ($test) => $test->post('/o', ['member_token' => optOutToken($test->member, 'genie-pos')]),
    'signed with another key' => fn ($test) => $test->post('/o', ['member_token' => JWT::encode(
        ['iss' => config('app.url'), 'aud' => 'genie-mini-program', 'sub' => $test->member->id, 'tenant_id' => 3, 'iat' => now()->getTimestamp(), 'exp' => now()->addDay()->getTimestamp()],
        openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']), 'ES256',
    )]),
]);

test('a Member anonymised since gets the same page, with nothing left to withdraw', function () {
    $token = optOutToken($this->member);
    anonymise($this->member);
    $before = consentHistory($this->member);

    $this->post('/o', ['member_token' => $token])->assertOk()->assertSee('You are opted out');

    expect(consentHistory($this->member))->toBe($before);
});

test('the page is limited to 30 posts a minute from one address', function () {
    $token = optOutToken($this->member);

    foreach (range(1, 30) as $ignored) {
        $this->post('/o', ['member_token' => $token])->assertOk();
    }

    $this->post('/o', ['member_token' => $token])->assertTooManyRequests();
});

// Slice 9d: the link in every marketing SMS, and opting back in.

test('every Member gets their own 10-character code, kept out of what the Member serialises to', function () {
    $other = Member::factory()->for(Tenant::find(4))->create();

    expect($this->member->opt_out_code)->toMatch('/^[0-9A-Za-z]{10}$/')
        ->and($other->opt_out_code)->not->toBe($this->member->opt_out_code)
        ->and($this->member->toArray())->not->toHaveKey('opt_out_code');
});

test('opening the link changes nothing: its page asks, and only its button opts out, so a link preview or scanner opts no one out', function () {
    $before = consentHistory($this->member);

    $this->get("/o/{$this->member->opt_out_code}")
        ->assertOk()
        ->assertSee('Opt out of Hungry House&#039;s marketing messages?', escape: false)
        ->assertSee('action="'.route('opt-out.link.opt-out', $this->member->opt_out_code).'"', escape: false)
        ->assertSee('data-test="opt-out-submit"', escape: false)
        // Nothing submits the form but the Member: a scanner that runs scripts opts no one out either.
        ->assertDontSee('<script', escape: false)
        ->assertDontSee($this->member->phone)
        ->assertHeader('Referrer-Policy', 'no-referrer')
        ->assertHeader('X-Robots-Tag', 'noindex')
        ->assertCookieMissing(config('session.cookie'));

    expect(consentHistory($this->member))->toBe($before);
});

test('the link\'s post opts out of every channel, offers to opt back in, and changes nothing the second time', function () {
    $before = consentHistory($this->member);
    $code = $this->member->opt_out_code;

    $this->post("/o/{$code}")
        ->assertOk()
        ->assertSee('Hungry House will no longer send you marketing messages.')
        ->assertSee('action="'.route('opt-out.link.opt-in', $code).'"', escape: false)
        ->assertSee('Opt in again')
        ->assertCookieMissing(config('session.cookie'));
    $this->post("/o/{$code}")->assertOk()->assertSee('You are opted out');

    expect(consentHistory($this->member))->toBe([...$before, ['sms', false, 'opt_out_page'], ['email', false, 'opt_out_page'], ['whatsapp', false, 'opt_out_page']]);
});

test('opting back in turns on exactly what the page turned off, and nothing turned off elsewhere', function () {
    // Email was withdrawn in the app before, after it was given at POS; push was never given.
    CurrentTenant::run(3, fn () => MemberConsent::query()->create(['member_id' => $this->member->id, 'channel' => 'email', 'granted' => false, 'source' => 'app', 'recorded_at' => now()]));
    $code = $this->member->opt_out_code;
    $this->post("/o/{$code}")->assertOk();
    $optedOut = consentHistory($this->member);

    $this->post("/o/{$code}/opt-in")
        ->assertOk()
        ->assertSee('Hungry House may send you marketing messages again.')
        ->assertSee('action="'.route('opt-out.link.opt-out', $code).'"', escape: false);
    $this->post("/o/{$code}/opt-in")->assertOk()->assertSee('There was nothing to turn back on');

    expect(consentHistory($this->member))->toBe([...$optedOut, ['sms', true, 'opt_in_page'], ['whatsapp', true, 'opt_in_page']])
        ->and(CurrentTenant::run(3, fn () => Member::grantedChannels([$this->member->id])->get($this->member->id)))->toEqualCanonicalizing([Channel::Sms, Channel::Whatsapp]);

    // A channel withdrawn in the app after the opt-out stays withdrawn when the Member opts in again.
    $this->post("/o/{$code}")->assertOk();
    CurrentTenant::run(3, fn () => MemberConsent::query()->create(['member_id' => $this->member->id, 'channel' => 'whatsapp', 'granted' => false, 'source' => 'app', 'recorded_at' => now()->addMinute()]));
    $this->travel(2)->minutes();
    $this->post("/o/{$code}/opt-in")->assertOk();

    expect(CurrentTenant::run(3, fn () => Member::grantedChannels([$this->member->id])->get($this->member->id)))->toBe([Channel::Sms]);
});

test('the Member Token\'s page offers to opt back in too, with the code in the form, not the address', function () {
    $this->post('/o', ['member_token' => optOutToken($this->member)])
        ->assertOk()
        ->assertSee('action="'.route('opt-out.link.opt-in', $this->member->opt_out_code).'"', escape: false);
});

test('an unknown or cut-short code changes nothing and says the link no longer works', function (string $method, string $uri) {
    $before = consentHistory($this->member);

    $this->call($method, $uri)->assertNotFound()->assertSee('This link no longer works')->assertSee('Check that you opened the whole link from your SMS.')->assertDontSee('Hungry House');

    expect(consentHistory($this->member))->toBe($before);
})->with([
    'unknown' => ['GET', '/o/ZZZZZZZZZZ'],
    'unknown, posted' => ['POST', '/o/ZZZZZZZZZZ'],
    'unknown, opting in' => ['POST', '/o/ZZZZZZZZZZ/opt-in'],
    'cut short' => ['GET', '/o/Ab3xK'],
    'not a code' => ['GET', '/o/Ab3xK9mQ2p%27'],
]);

test('an anonymised Member\'s link opts nothing out and offers nothing to opt back into', function () {
    $code = $this->member->opt_out_code;
    anonymise($this->member);
    $before = consentHistory($this->member);

    $this->post("/o/{$code}")->assertOk()->assertSee('You are opted out')->assertDontSee('Opt in again');
    $this->post("/o/{$code}/opt-in")->assertOk()->assertSee('You are opted out')->assertDontSee('Opt in again');

    expect(consentHistory($this->member))->toBe($before);
});

test('the migration gives every Member already there a code of their own', function () {
    $members = Member::factory()->for(Tenant::find(3))->count(3)->create();
    DB::connection('customer')->statement('alter table members drop column opt_out_code');
    // As the migrator runs it: on its own connection.
    $default = DB::getDefaultConnection();
    DB::setDefaultConnection('customer');

    try {
        (require database_path('migrations/customer/2026_11_10_000000_add_opt_out_codes_to_members.php'))->up();
    } finally {
        DB::setDefaultConnection($default);
    }

    $codes = DB::connection('customer')->table('members')->pluck('opt_out_code');

    expect($codes)->toHaveCount(4)
        ->and($codes->unique())->toHaveCount(4)
        ->and($codes->every(fn (string $code): bool => preg_match('/^[0-9A-Za-z]{10}$/', $code) === 1))->toBeTrue()
        ->and(fn () => DB::connection('customer')->table('members')->whereKey($members[0]->id)->update(['opt_out_code' => null]))->toThrow(QueryException::class);
});
