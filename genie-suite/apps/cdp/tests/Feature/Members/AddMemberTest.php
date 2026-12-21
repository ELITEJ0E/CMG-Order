<?php

use App\Customer\Members\AuditAction;
use App\Customer\Members\Member;
use App\Customer\Members\MemberAudit;
use App\Customer\Members\MemberConsent;
use App\Customer\Moments\MemberMoment;
use App\Customer\Otp\OtpChallenges;
use App\Customer\Otp\OtpPurpose;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Tests\Support\WarehouseMarts;

/*
| Add Member (CDP HITL 61): staff add a customer on All Members. An SMS code the customer reads out proves the number;
| the Member joins at no outlet, join source Added by staff, with each channel's consent as staff ticked it.
*/

beforeEach(function () {
    fakeGeniePos();
    WarehouseMarts::fresh();
    $this->travelTo('2026-11-26T04:00:00Z');
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    $this->otp = fakeOtpSender();
});

/**
 * @param  array<string, mixed>  $details
 */
function sendAddMemberCode(array $details): string
{
    return test()->postJson('/members/add/code', $details)->assertOk()->json('challenge');
}

function addedMember(string $phone): ?Member
{
    return CurrentTenant::run(3, fn (): ?Member => Member::query()->where('phone', $phone)->first());
}

test('support staff add a Member: a code to the mobile, read out, then the Member at no outlet with each channel as ticked', function () {
    $user = signInToTenant($this->tenant, ['support']);
    $details = ['phone' => '012-884 1920', 'name' => 'Siti Nurhaliza', 'email' => 'siti@example.com', 'birthday' => '1994-05-14', 'consent' => ['sms']];

    $sent = $this->postJson('/members/add/code', $details)->assertOk();
    $challenge = $sent->json('challenge');

    expect($this->otp->sent)->toHaveCount(1)
        ->and($this->otp->sent[0][0])->toBe('60128841920')
        ->and($sent->json('phone'))->toBe('60128841920')
        ->and($sent->json('minutes'))->toBe(OtpChallenges::TTL_MINUTES)
        ->and(addedMember('60128841920'))->toBeNull();

    $this->from('/members')->post('/members/add', [...$details, 'challenge' => $challenge, 'code' => $this->otp->last()])
        ->assertSessionHasNoErrors()
        ->assertRedirect('/members')
        ->assertSessionHas('status', 'Member added: Siti Nurhaliza. They start with no points.');

    $member = addedMember('60128841920');
    expect($member->join_source->value)->toBe('staff')
        ->and($member->joined_outlet_id)->toBeNull()
        ->and($member->first_name)->toBe('Siti Nurhaliza')
        ->and($member->last_name)->toBeNull()
        ->and($member->email)->toBe('siti@example.com')
        ->and($member->birthday->toDateString())->toBe('1994-05-14')
        ->and($member->phone_verified_at)->not->toBeNull();

    $consents = CurrentTenant::run(3, fn () => MemberConsent::query()->where('member_id', $member->id)->orderBy('channel')->get()
        ->map(fn (MemberConsent $row): array => [$row->channel->value, $row->granted, $row->source->value, $row->user_id, $row->outlet_id])->all());
    expect($consents)->toBe([
        ['email', false, 'staff', $user->id, null],
        ['sms', true, 'staff', $user->id, null],
        ['whatsapp', false, 'staff', $user->id, null],
    ]);

    $audit = CurrentTenant::run(3, fn () => MemberAudit::query()->where('member_id', $member->id)->sole());
    expect($audit->action)->toBe(AuditAction::Added)
        ->and($audit->user_id)->toBe($user->id)
        ->and($audit->changes)->toBe(['fields' => ['phone', 'first_name', 'email', 'birthday']]);

    expect(CurrentTenant::run(3, fn () => MemberMoment::query()->where('member_id', $member->id)->pluck('kind')->map->value->all()))->toBe(['joined']);
});

test('a number already on file sends no code and names whose it is', function () {
    signInToTenant($this->tenant, ['support']);
    $member = Member::factory()->for($this->tenant)->create(['phone' => '60128841920', 'first_name' => 'Mei', 'last_name' => 'Ling']);

    $this->postJson('/members/add/code', ['phone' => '+60 12-884 1920', 'consent' => []])
        ->assertExactJson(['existing' => ['id' => $member->id, 'name' => 'Mei Ling']]);

    expect($this->otp->sent)->toBe([]);
});

test('too many codes to one number are refused with when to try again', function () {
    signInToTenant($this->tenant, ['support']);

    foreach (range(1, 3) as $ignored) {
        sendAddMemberCode(['phone' => '0128841920', 'consent' => []]);
    }

    $this->postJson('/members/add/code', ['phone' => '0128841920', 'consent' => []])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['phone' => 'Too many codes were sent to this number or by you. Try again in 10 minutes.']);

    expect($this->otp->sent)->toHaveCount(3);
});

test('one staff user sends at most 10 codes an hour, to any numbers; another staff user is not held back by it', function () {
    $first = signInToTenant($this->tenant, ['support']);

    foreach (range(1, 10) as $n) {
        sendAddMemberCode(['phone' => sprintf('01288419%02d', $n), 'consent' => []]);
    }

    $this->postJson('/members/add/code', ['phone' => '0128841999', 'consent' => []])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['phone' => 'Too many codes were sent to this number or by you. Try again in 60 minutes.']);
    expect($this->otp->sent)->toHaveCount(10);

    signInToTenant($this->tenant, ['support']);
    sendAddMemberCode(['phone' => '0128841999', 'consent' => []]);

    // An hour on, the first user may send again.
    $this->travel(61)->minutes();
    signInWithRoles($first, ['support']);
    sendAddMemberCode(['phone' => '0128841998', 'consent' => []]);
    expect($this->otp->sent)->toHaveCount(12);
});

test('a wrong code adds no one and says so; a code is good only for the number it went to and for adding', function () {
    $user = signInToTenant($this->tenant, ['support']);
    $details = ['phone' => '0128841920', 'consent' => []];
    $challenge = sendAddMemberCode($details);
    $wrong = $this->otp->last() === '000000' ? '111111' : '000000';

    $this->post('/members/add', [...$details, 'challenge' => $challenge, 'code' => $wrong])
        ->assertSessionHasErrors(['code' => "That code doesn't match. Check the latest SMS."]);
    expect(addedMember('60128841920'))->toBeNull();

    // The mobile changed after the code went out.
    $this->post('/members/add', ['phone' => '0128841921', 'consent' => [], 'challenge' => $challenge, 'code' => $this->otp->last()])
        ->assertSessionHasErrors(['code' => 'This code expired or was replaced. Send a new code.']);
    expect(addedMember('60128841921'))->toBeNull();

    // A code to sign in, as the app asks for, never adds a Member.
    $signIn = CurrentTenant::run(3, fn () => app(OtpChallenges::class)->issue('60128841922', null, OtpPurpose::SignIn, "staff:{$user->id}"));
    $this->post('/members/add', ['phone' => '0128841922', 'consent' => [], 'challenge' => $signIn->id, 'code' => $this->otp->last()])
        ->assertSessionHasErrors(['code' => 'This code expired or was replaced. Send a new code.']);
    expect(addedMember('60128841922'))->toBeNull();
});

test('resending replaces the code before', function () {
    signInToTenant($this->tenant, ['support']);
    $details = ['phone' => '0128841920', 'consent' => ['email', 'whatsapp']];
    $first = sendAddMemberCode($details);
    $firstCode = $this->otp->last();
    $second = sendAddMemberCode($details);

    $this->post('/members/add', [...$details, 'challenge' => $first, 'code' => $firstCode])->assertSessionHasErrors('code');
    $this->post('/members/add', [...$details, 'challenge' => $second, 'code' => $this->otp->last()])->assertSessionHasNoErrors();

    expect(addedMember('60128841920')->join_source->value)->toBe('staff');
});

test('the details are checked before a code is sent', function () {
    signInToTenant($this->tenant, ['support']);

    $this->postJson('/members/add/code', ['phone' => '03-7890 1234', 'email' => 'not an email', 'birthday' => '2030-01-01', 'consent' => ['push']])
        ->assertJsonValidationErrors(['phone', 'email', 'birthday', 'consent.0']);

    expect($this->otp->sent)->toBe([]);
});

test('only staff who edit Members may add one; All Members offers it to them', function () {
    signInToTenant($this->tenant, ['analyst']);
    $this->postJson('/members/add/code', ['phone' => '0128841920', 'consent' => []])->assertForbidden();
    $this->get('/members')->assertInertia(fn ($page) => $page->where('can.addMember', false));

    signInToTenant($this->tenant, ['support']);
    $this->get('/members')->assertInertia(fn ($page) => $page->where('can.addMember', true));
});
