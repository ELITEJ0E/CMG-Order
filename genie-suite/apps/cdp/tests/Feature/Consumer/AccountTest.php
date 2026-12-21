<?php

use App\Customer\CustomerDatabase;
use App\Customer\Loyalty\PointsLedger;
use App\Customer\Members\AnonymiseMember;
use App\Customer\Members\Channel;
use App\Customer\Members\Member;
use App\Customer\Members\MemberAudit;
use App\Customer\Members\MemberConsent;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\CurrentTenant;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\ConsumerContract;

beforeEach(function () {
    fakeGeniePos();
    $this->travelTo('2026-10-29T04:00:00Z');
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    $this->member = Member::factory()->withConsent(['sms' => true, 'whatsapp' => false])->create([
        'tenant_id' => 3, 'phone' => '60123456789', 'first_name' => 'Mei', 'last_name' => 'Tan', 'email' => null,
        'birthday' => '1994-03-08', 'gender' => 'female',
    ]);
});

/**
 * @param  array<string, mixed>  $body
 */
function patchAccount(array $body): TestResponse
{
    return test()->patchJson('/api/v1/consumer/members/'.test()->member->id, $body, mobileAppHeaders());
}

/**
 * @param  array<string, mixed>  $body
 */
function putConsent(array $body): TestResponse
{
    return test()->putJson('/api/v1/consumer/members/'.test()->member->id.'/consent', $body, mobileAppHeaders());
}

/**
 * @return list<array{string, bool, string}> [channel, granted, source] of each consent row, oldest first
 */
function consentRows(): array
{
    return CurrentTenant::run(3, fn (): array => MemberConsent::query()->where('member_id', test()->member->id)->orderBy('id')->get()
        ->map(fn (MemberConsent $row): array => [$row->channel->value, $row->granted, $row->source->value])->all());
}

test('a signed-in Member sees their own account: the profile, consent per channel and their standing', function () {
    enableLoyalty();
    deliver(paid($this->member, 4250));

    $account = appGet("members/{$this->member->id}")->assertOk();

    expect($account->json())->toMatchArray([
        'member_id' => $this->member->id,
        'phone' => '+60123456789',
        'first_name' => 'Mei',
        'last_name' => 'Tan',
        'email' => null,
        'birthday' => '1994-03-08',
        'gender' => 'female',
        'consent' => ['sms' => true, 'email' => false, 'whatsapp' => false, 'push' => false],
    ])->and($account->json('standing'))->toMatchArray(['member_id' => $this->member->id, 'points_balance' => 42, 'points_available' => 42]);
});

test('the account is the mobile app\'s only: the mini program gets 403 account_app_only on every account endpoint (R1)', function () {
    foreach (['', '/points', '/offers'] as $path) {
        consumerGet("members/{$this->member->id}{$path}")->assertForbidden()->assertJsonPath('code', 'account_app_only');
    }

    $this->patchJson("/api/v1/consumer/members/{$this->member->id}", ['first_name' => 'X'], miniProgramHeaders())->assertForbidden()->assertJsonPath('code', 'account_app_only');
    $this->putJson("/api/v1/consumer/members/{$this->member->id}/consent", ['sms' => false], miniProgramHeaders())->assertForbidden()->assertJsonPath('code', 'account_app_only');

    expect(consentRows())->toHaveCount(2)
        ->and(CurrentTenant::run(3, fn () => MemberAudit::query()->count()))->toBe(0);
});

test('a member_id that is not the Tenant\'s live Member is 404 member_not_found on every account endpoint', function (string $memberId) {
    foreach (['', '/points', '/offers', '/standing'] as $path) {
        appGet("members/{$memberId}{$path}")->assertNotFound()->assertJsonPath('code', 'member_not_found');
    }
    consumerGet("members/{$memberId}/standing")->assertNotFound()->assertJsonPath('code', 'member_not_found');

    $this->patchJson("/api/v1/consumer/members/{$memberId}", ['first_name' => 'X'], mobileAppHeaders())->assertNotFound()->assertJsonPath('code', 'member_not_found');
    $this->putJson("/api/v1/consumer/members/{$memberId}/consent", ['sms' => false], mobileAppHeaders())->assertNotFound()->assertJsonPath('code', 'member_not_found');
})->with([
    'unknown' => fn () => (string) Str::uuid(),
    'not a UUID' => 'not-a-member',
    'another Tenant\'s' => fn () => Member::factory()->create(['tenant_id' => Tenant::factory()->create()->id])->id,
]);

test('an anonymised Member\'s account is gone', function () {
    CurrentTenant::run(3, fn () => app(AnonymiseMember::class)->handle($this->member, null, User::factory()->create(['tenant_id' => 3])));

    appGet("members/{$this->member->id}")->assertNotFound()->assertJsonPath('code', 'member_not_found');
    consumerGet("members/{$this->member->id}/standing")->assertNotFound()->assertJsonPath('code', 'member_not_found');
});

test('the Member edits their profile: only the fields sent change, null clears one, and the edit is audited in the channel', function () {
    patchAccount(['first_name' => 'Mei Ling', 'email' => 'mei@example.my', 'gender' => null])->assertOk()
        ->assertJson(['first_name' => 'Mei Ling', 'last_name' => 'Tan', 'email' => 'mei@example.my', 'gender' => null, 'birthday' => '1994-03-08']);

    CurrentTenant::run(3, function () {
        $audit = MemberAudit::query()->sole();

        expect([$audit->action->value, $audit->user_id, $audit->changes])
            ->toBe(['self_edited', null, ['fields' => ['first_name', 'email', 'gender'], 'source' => 'app']]);
    });

    patchAccount(['first_name' => 'Mei Ling'])->assertOk();
    expect(CurrentTenant::run(3, fn () => MemberAudit::query()->count()))->toBe(1);
});

test('the phone is not the Member\'s to change', function () {
    patchAccount(['phone' => '0198765432', 'last_name' => 'Lim'])->assertOk()->assertJson(['phone' => '+60123456789', 'last_name' => 'Lim']);

    expect(CurrentTenant::run(3, fn () => $this->member->fresh()->phone))->toBe('60123456789');
});

test('a profile edit that is not valid is 400 invalid_request', function (array $body, string $field) {
    patchAccount($body)->assertBadRequest()->assertJsonPath('code', 'invalid_request')->assertJsonStructure(['errors' => [$field]]);
})->with([
    [['email' => 'nope'], 'email'],
    [['birthday' => '2030-01-01'], 'birthday'],
    [['gender' => 'unknown'], 'gender'],
    [['first_name' => str_repeat('a', 101)], 'first_name'],
]);

test('the Member changes their consent: each change is recorded with the channel as its source, and an unchanged one is not', function () {
    putConsent(['sms' => false, 'whatsapp' => false])->assertOk()->assertJsonPath('consent', ['sms' => false, 'email' => false, 'whatsapp' => false, 'push' => false]);
    putConsent(['whatsapp' => true])->assertOk()->assertJsonPath('consent.whatsapp', true);

    expect(consentRows())->toBe([
        ['sms', true, 'pos'],
        ['whatsapp', false, 'pos'],
        ['sms', false, 'app'],
        ['whatsapp', true, 'app'],
    ])->and(CurrentTenant::run(3, fn () => Member::grantedChannels([$this->member->id])->get($this->member->id)))->toEqual([Channel::Whatsapp]);
});

test('email consent is taken before the profile has an email (R4)', function () {
    putConsent(['email' => true])->assertOk()->assertJsonPath('consent.email', true)->assertJsonPath('email', null);

    expect(consentRows())->toBe([['sms', true, 'pos'], ['whatsapp', false, 'pos'], ['email', true, 'app']]);
});

test('a consent change must name a channel, with a true or false', function (array $body) {
    putConsent($body)->assertBadRequest()->assertJsonPath('code', 'invalid_request');
})->with([
    'nothing' => [[]],
    'not a boolean' => [['sms' => 'maybe']],
]);

test('the points history lists every ledger entry, newest first, 20 to a page', function () {
    enableLoyalty();
    $staff = User::factory()->create(['tenant_id' => 3]);

    foreach (range(1, 21) as $i) {
        CurrentTenant::run(3, fn () => CustomerDatabase::transaction(fn () => app(PointsLedger::class)->adjust($this->member->id, $i, $staff, "Goodwill {$i}")));
    }

    $first = appGet("members/{$this->member->id}/points")->assertOk()->assertJsonCount(20, 'data');

    expect($first->json('data.0'))->toMatchArray(['kind' => 'adjust', 'points' => 21, 'balance_after' => 231, 'order_id' => null])
        ->and($first->json('data.0'))->not->toHaveKey('note');

    appGet("members/{$this->member->id}/points", ['cursor' => $first->json('meta.next_cursor')])->assertOk()
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.points', 1)->assertJsonPath('meta.next_cursor', null);
});

test('the Member\'s own edit is kept in the audit trail, in its channel, with no staff user', function () {
    patchAccount(['last_name' => 'Lim'])->assertOk();

    $audit = CurrentTenant::run(3, fn () => $this->member->audits()->sole());

    expect($audit->action->value)->toBe('self_edited')
        ->and($audit->changes['fields'])->toBe(['last_name'])
        ->and($audit->changes['source'])->toBe('app')
        ->and($audit->user_id)->toBeNull();
});

test('either backend reads a signed-in Member\'s standing: their tier and points, and nothing of the account', function () {
    enableLoyalty();
    deliver(paid($this->member, 4250));

    $standing = consumerGet("members/{$this->member->id}/standing")->assertOk();

    expect(ConsumerContract::errors('GET', '/members/{member}/standing', $standing))->toBe([])
        ->and($standing->json())->toMatchArray(['member_id' => $this->member->id, 'first_name' => 'Mei', 'points_balance' => 42, 'points_available' => 42])
        ->and($standing->json())->not->toHaveKeys(['phone', 'email', 'birthday', 'consent'])
        ->and(appGet("members/{$this->member->id}/standing")->assertOk()->json('points_balance'))->toBe(42);

    consumerGet('members/'.Str::uuid().'/standing')->assertNotFound()->assertJsonPath('code', 'member_not_found');
    consumerGet("members/{$this->member->id}/standing", tenantId: 9)->assertForbidden();
});
