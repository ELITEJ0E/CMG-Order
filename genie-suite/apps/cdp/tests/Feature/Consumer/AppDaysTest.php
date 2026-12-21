<?php

use App\Customer\Consumer\AppDays;
use App\Customer\Consumer\ConsumerClient;
use App\Customer\CustomerDatabase;
use App\Customer\Members\Member;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Illuminate\Support\Str;

/*
| The days Members use the app (HITL 14, group D2), for the Acquisition Funnel's App Users: a sign-in through either
| backend counts the day in that app, and so does the mobile app's backend calling for a Member by their ID, once a
| business day per app. A refused call or sign-in counts nothing.
*/

beforeEach(function () {
    fakeGeniePos();
    $this->travelTo('2026-10-28T04:00:00Z');
    $this->otp = fakeOtpSender();
    Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    $this->member = Member::factory()->create(['tenant_id' => 3, 'phone' => '60123456789']);
    $this->ticked = ['outlet_id' => 'OUT-12', 'consent' => ['sms' => true, 'email' => false, 'whatsapp' => true]];
});

/**
 * @return list<array{string, string}> [client, used_on] of the Member's app days, oldest first
 */
function appDays(string $memberId): array
{
    return CustomerDatabase::connection()->table('member_app_days')->where('tenant_id', 3)->where('member_id', $memberId)->orderBy('used_on')->orderBy('client')->get()
        ->map(fn (object $row): array => [$row->client, (string) $row->used_on])->all();
}

test('a sign-in counts the day in the app the Member signed in to', function () {
    verifySignIn(signInCode('0123456789')->json('challenge_id'), $this->otp->last(), $this->ticked)->assertOk();

    $headers = fn (): array => mobileAppHeaders(headers: ['Idempotency-Key' => (string) Str::uuid(), 'Genie-Device-Id' => 'phone-1']);
    $challenge = $this->postJson('/api/v1/consumer/members/otp', ['phone' => '0123456789'], $headers())->assertCreated()->json('challenge_id');
    $this->postJson('/api/v1/consumer/members/verify', ['challenge_id' => $challenge, 'code' => $this->otp->last(), ...$this->ticked], $headers())->assertOk();

    expect(appDays($this->member->id))->toBe([['genie-mini-program', '2026-10-28'], ['genie-mobile-app', '2026-10-28']]);
});

test('a wrong code counts nothing', function () {
    verifySignIn(signInCode('0123456789')->json('challenge_id'), '000000', $this->ticked)->assertStatus(422);

    expect(appDays($this->member->id))->toBe([]);
});

test('the app\'s backend calling for a Member counts their day once a business day', function () {
    appGet("members/{$this->member->id}")->assertOk();
    appGet("members/{$this->member->id}/points")->assertOk();
    appGet("members/{$this->member->id}/vouchers")->assertOk();
    // 00:30 on 29 Oct in Kuala Lumpur is the next business day, which counts again. (Recorded directly: a request
    // this late would read Keycloak's keys again.)
    $this->travelTo('2026-10-28T16:30:00Z');
    CurrentTenant::run(3, fn () => app(AppDays::class)->record($this->member->id, ConsumerClient::MobileApp));

    expect(appDays($this->member->id))->toBe([['genie-mobile-app', '2026-10-28'], ['genie-mobile-app', '2026-10-29']]);
});

test('a call that is refused counts nothing, nor one for another Tenant\'s Member', function () {
    $theirs = Member::factory()->create(['tenant_id' => 4, 'phone' => '60111111111']);

    appGet("members/{$theirs->id}")->assertNotFound();
    $this->patchJson("/api/v1/consumer/members/{$this->member->id}", ['email' => 'not an email'], mobileAppHeaders())->assertStatus(400);

    expect(appDays($this->member->id))->toBe([])
        ->and(CustomerDatabase::connection()->table('member_app_days')->count())->toBe(0);
});
