<?php

use App\Customer\Members\AuditAction;
use App\Customer\Members\Member;
use App\Customer\Members\MemberAudit;
use App\Customer\Members\MemberConsent;
use App\Customer\Otp\OtpChallenge;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Illuminate\Testing\TestResponse;
use Tests\Support\WarehouseMarts;

/*
| Replace Mobile Number (CDP v1.1 `member.html`, gaps W6 MB-20): staff who edit Members send a code to the new number;
| the Member reads it out, and only then does the number change, verified and audited. A number another Member holds
| is never used: this does not combine two accounts.
*/

beforeEach(function () {
    fakeGeniePos();
    WarehouseMarts::fresh();
    $this->travelTo('2026-12-07T04:00:00Z');
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    $this->otp = fakeOtpSender();
    $this->member = Member::factory()->for($this->tenant)->withConsent(['sms' => true])->create(['phone' => '60123456789', 'phone_verified_at' => null]);
});

function sendReplaceCode(Member $member, string $phone): TestResponse
{
    return test()->postJson("/members/{$member->id}/phone/code", ['phone' => $phone]);
}

function phoneOf(Member $member): Member
{
    return CurrentTenant::run($member->tenant_id, fn (): Member => $member->fresh());
}

test('a code goes to the new number, nothing changes until it is confirmed, then the number is replaced, verified and audited', function () {
    $user = signInToTenant($this->tenant, ['support']);

    $sent = sendReplaceCode($this->member, '019-876 5432')->assertOk();

    expect($this->otp->sent)->toHaveCount(1)
        ->and($this->otp->sent[0][0])->toBe('60198765432')
        ->and($sent->json('phone'))->toBe('60198765432')
        ->and(phoneOf($this->member)->phone)->toBe('60123456789')
        ->and(CurrentTenant::run(3, fn () => OtpChallenge::query()->sole()->member_id))->toBe($this->member->id);

    $this->from("/members/{$this->member->id}")
        ->put("/members/{$this->member->id}/phone", ['phone' => '0198765432', 'challenge' => $sent->json('challenge'), 'code' => $this->otp->last()])
        ->assertSessionHasNoErrors()
        ->assertRedirect("/members/{$this->member->id}")
        ->assertSessionHas('status', 'Mobile number replaced. The old number is released.');

    $member = phoneOf($this->member);
    expect($member->phone)->toBe('60198765432')
        ->and($member->phone_verified_at)->not->toBeNull();

    $audit = CurrentTenant::run(3, fn () => MemberAudit::query()->sole());
    expect($audit->action)->toBe(AuditAction::Edited)
        ->and($audit->user_id)->toBe($user->id)
        ->and($audit->changes)->toEqual(['fields' => ['phone'], 'phone' => ['from' => '60123456789', 'to' => '60198765432']]);

    // Consent follows the Member, not the number; the old number is free to join with.
    expect(CurrentTenant::run(3, fn () => MemberConsent::query()->sole()->granted))->toBeTrue()
        ->and(CurrentTenant::run(3, fn () => Member::query()->where('phone', '60123456789')->exists()))->toBeFalse();
});

test('a wrong code changes nothing', function () {
    signInToTenant($this->tenant, ['support']);
    $challenge = sendReplaceCode($this->member, '0198765432')->json('challenge');
    $wrong = $this->otp->last() === '000000' ? '111111' : '000000';

    $this->put("/members/{$this->member->id}/phone", ['phone' => '0198765432', 'challenge' => $challenge, 'code' => $wrong])->assertSessionHasErrors('code');

    expect(phoneOf($this->member)->phone)->toBe('60123456789')
        ->and(CurrentTenant::run(3, fn () => MemberAudit::query()->count()))->toBe(0);
});

test('a code proves only the number it was sent to, for the Member it was sent for', function () {
    signInToTenant($this->tenant, ['support']);
    $other = Member::factory()->for($this->tenant)->create(['phone' => '60111111111']);
    $challenge = sendReplaceCode($this->member, '0198765432')->json('challenge');
    $code = $this->otp->last();

    $this->put("/members/{$this->member->id}/phone", ['phone' => '0177777777', 'challenge' => $challenge, 'code' => $code])->assertSessionHasErrors('code');
    $this->put("/members/{$other->id}/phone", ['phone' => '0198765432', 'challenge' => $challenge, 'code' => $code])->assertSessionHasErrors('code');

    expect(phoneOf($this->member)->phone)->toBe('60123456789')
        ->and(phoneOf($other)->phone)->toBe('60111111111');
});

test('a number another Member holds is refused before a code is sent, and on confirming if taken meanwhile', function () {
    signInToTenant($this->tenant, ['support']);
    Member::factory()->for($this->tenant)->create(['phone' => '60198765432']);
    Member::factory()->for(Tenant::factory()->create(['id' => 4]))->create(['phone' => '60177777777']);

    sendReplaceCode($this->member, '0198765432')
        ->assertJsonValidationErrors(['phone' => 'This number belongs to another member, so it cannot be used. Replace Mobile Number does not combine two accounts.']);
    expect($this->otp->sent)->toBe([]);

    // Another Tenant's Member is not this Tenant's.
    $challenge = sendReplaceCode($this->member, '0177777777')->assertOk()->json('challenge');
    $code = $this->otp->last();

    // Taken by a Member who joined between the code and now.
    Member::factory()->for($this->tenant)->create(['phone' => '60177777777']);
    $this->put("/members/{$this->member->id}/phone", ['phone' => '0177777777', 'challenge' => $challenge, 'code' => $code])
        ->assertSessionHasErrors(['code' => 'This number belongs to another member, so it cannot be used. Replace Mobile Number does not combine two accounts.']);

    expect(phoneOf($this->member)->phone)->toBe('60123456789');
});

test('the number must be a Malaysian mobile other than the one on the account', function (string $phone, string $error) {
    signInToTenant($this->tenant, ['support']);

    sendReplaceCode($this->member, $phone)->assertJsonValidationErrors(['phone' => $error]);
    expect($this->otp->sent)->toBe([]);
})->with([
    'a landline' => ['03-7890 1234', 'Enter a Malaysian mobile number, such as 012-345 6789.'],
    'its own' => ['012-345 6789', 'This is the number on the account now. Enter the new one.'],
]);

test('a Test Phone gets its fixed code and nothing is sent', function () {
    config(['cdp.otp.test_phones' => ['+60100000008' => '135790']]);
    signInToTenant($this->tenant, ['support']);

    $challenge = sendReplaceCode($this->member, '010-000 0008')->assertOk()->json('challenge');
    $this->put("/members/{$this->member->id}/phone", ['phone' => '0100000008', 'challenge' => $challenge, 'code' => '135790'])->assertSessionHasNoErrors();

    expect($this->otp->sent)->toBe([])
        ->and(phoneOf($this->member)->phone)->toBe('60100000008');
});

test('only staff who edit Members and see their personal data may replace a number', function () {
    signInToTenant($this->tenant, ['analyst']);
    sendReplaceCode($this->member, '0198765432')->assertForbidden();
    $this->put("/members/{$this->member->id}/phone", ['phone' => '0198765432', 'challenge' => (string) str()->uuid(), 'code' => '123456'])->assertForbidden();

    expect($this->otp->sent)->toBe([]);
});

test('another Tenant\'s Member is not found', function () {
    $theirs = Member::factory()->for(Tenant::factory()->create(['id' => 4]))->create();
    signInToTenant($this->tenant, ['support']);

    sendReplaceCode($theirs, '0198765432')->assertNotFound();
});
