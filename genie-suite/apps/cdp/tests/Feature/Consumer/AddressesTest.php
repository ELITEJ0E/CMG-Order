<?php

use App\Customer\Members\AuditAction;
use App\Customer\Members\Member;
use App\Customer\Members\MemberAddress;
use App\Customer\Members\MemberAddresses;
use App\Customer\Members\MemberAudit;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/*
| A signed-in Member's delivery addresses (CDP HITL 11, group D3): the mobile app keeps them through the consumer API.
*/

beforeEach(function () {
    fakeGeniePos();
    $this->travelTo('2026-11-26T04:00:00Z');
    Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    $this->member = Member::factory()->create(['tenant_id' => 3, 'phone' => '60123456789']);
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function address(array $overrides = []): array
{
    return [
        'label' => 'home',
        'line1' => '12, Jalan Telawi 3',
        'line2' => null,
        'postcode' => '59100',
        'city' => 'Kuala Lumpur',
        'state' => 'kuala_lumpur',
        ...$overrides,
    ];
}

/**
 * @param  array<string, mixed>  $body
 */
function addAddress(array $body, ?string $memberId = null): TestResponse
{
    return test()->postJson('/api/v1/consumer/members/'.($memberId ?? test()->member->id).'/addresses', $body, mobileAppHeaders(headers: ['Idempotency-Key' => (string) Str::uuid()]));
}

/**
 * @return list<array{string, bool}> [line1, primary] of each of the Member's addresses, as the API lists them
 */
function addressList(): array
{
    return collect(appGet('members/'.test()->member->id.'/addresses')->assertOk()->json('data'))
        ->map(fn (array $address): array => [$address['line1'], $address['primary']])->all();
}

test('a Member adds an address: their first is their primary, and the API gives it back as kept', function () {
    $added = addAddress(address(['line2' => '  Unit 3-2 ', 'city' => ' Kuala Lumpur ']))->assertCreated();

    expect($added->json())->toMatchArray([
        'label' => 'home',
        'line1' => '12, Jalan Telawi 3',
        'line2' => 'Unit 3-2',
        'postcode' => '59100',
        'city' => 'Kuala Lumpur',
        'state' => 'kuala_lumpur',
        'primary' => true,
    ])->and($added->json('id'))->toBeUuid()
        ->and(addressList())->toBe([['12, Jalan Telawi 3', true]]);
});

test('a later address is their primary only when they say so, and then the only one', function () {
    addAddress(address(['line1' => 'First']))->assertCreated();
    $this->travel(1)->minutes();
    addAddress(address(['line1' => 'Second', 'label' => 'work']))->assertCreated()->assertJsonPath('primary', false);
    $this->travel(1)->minutes();
    addAddress(address(['line1' => 'Third', 'label' => 'other', 'primary' => true]))->assertCreated()->assertJsonPath('primary', true);

    // The primary first, then the newest.
    expect(addressList())->toBe([['Third', true], ['Second', false], ['First', false]]);
});

test('an address must be whole and in Malaysia: its label, first line, five-digit postcode, city and state, or 400 invalid_request', function () {
    $invalid = fn (array $body): array => array_keys(addAddress($body)->assertBadRequest()->assertJsonPath('code', 'invalid_request')->json('errors'));

    expect($invalid([]))->toEqualCanonicalizing(['label', 'line1', 'postcode', 'city', 'state'])
        ->and($invalid(address(['label' => 'office', 'postcode' => '5910', 'state' => 'singapore', 'line1' => str_repeat('x', 121)])))->toEqualCanonicalizing(['label', 'postcode', 'state', 'line1'])
        ->and($invalid(address(['postcode' => '59 100'])))->toBe(['postcode'])
        ->and(addressList())->toBe([]);
});

test('a Member keeps at most 10 addresses: the 11th is 409 too_many_addresses', function () {
    foreach (range(1, MemberAddresses::MAX) as $n) {
        addAddress(address(['line1' => "Address {$n}"]))->assertCreated();
    }

    addAddress(address(['line1' => 'One too many']))->assertConflict()->assertJsonPath('code', 'too_many_addresses');

    expect(addressList())->toHaveCount(MemberAddresses::MAX);
});

test('a Member changes an address, and makes it their primary', function () {
    addAddress(address());
    $work = addAddress(address(['label' => 'work', 'line1' => 'Menara A']))->json('id');

    $changed = $this->putJson("/api/v1/consumer/members/{$this->member->id}/addresses/{$work}", address(['label' => 'work', 'line1' => 'Menara B', 'line2' => '', 'postcode' => '47500', 'city' => 'Subang Jaya', 'state' => 'selangor', 'primary' => true]), mobileAppHeaders())
        ->assertOk();

    expect($changed->json())->toMatchArray(['id' => $work, 'line1' => 'Menara B', 'line2' => null, 'city' => 'Subang Jaya', 'state' => 'selangor', 'primary' => true])
        ->and(addressList())->toBe([['Menara B', true], ['12, Jalan Telawi 3', false]]);

    // `primary: false` does not take it away: a primary stays one until another is made so.
    $this->putJson("/api/v1/consumer/members/{$this->member->id}/addresses/{$work}", address(['line1' => 'Menara B', 'primary' => false]), mobileAppHeaders())
        ->assertOk()->assertJsonPath('primary', true);
});

test('removing their primary makes their newest other address their primary', function () {
    $first = addAddress(address(['line1' => 'First']))->json('id');
    $this->travel(1)->minutes();
    addAddress(address(['line1' => 'Second']));
    $this->travel(1)->minutes();
    addAddress(address(['line1' => 'Third']));

    $this->deleteJson("/api/v1/consumer/members/{$this->member->id}/addresses/{$first}", [], mobileAppHeaders())->assertNoContent();

    expect(addressList())->toBe([['Third', true], ['Second', false]]);
});

test('a Member reaches only their own addresses: another Member\'s, or an id that is not one, is 404 address_not_found', function () {
    $other = Member::factory()->create(['tenant_id' => 3, 'phone' => '60129876543']);
    $theirs = addAddress(address(), $other->id)->json('id');

    foreach ([$theirs, 'not-a-uuid'] as $id) {
        $this->putJson("/api/v1/consumer/members/{$this->member->id}/addresses/{$id}", address(), mobileAppHeaders())->assertNotFound()->assertJsonPath('code', 'address_not_found');
        $this->deleteJson("/api/v1/consumer/members/{$this->member->id}/addresses/{$id}", [], mobileAppHeaders())->assertNotFound()->assertJsonPath('code', 'address_not_found');
    }

    expect(CurrentTenant::run(3, fn () => MemberAddress::query()->where('member_id', $other->id)->value('line1')))->toBe('12, Jalan Telawi 3');
    appGet('members/not-a-member/addresses')->assertNotFound()->assertJsonPath('code', 'member_not_found');
});

test('addresses are the mobile app\'s only: the mini program gets 403 account_app_only (R1)', function () {
    $id = addAddress(address())->json('id');

    consumerGet("members/{$this->member->id}/addresses")->assertForbidden()->assertJsonPath('code', 'account_app_only');
    $this->postJson("/api/v1/consumer/members/{$this->member->id}/addresses", address(), miniProgramHeaders(headers: ['Idempotency-Key' => (string) Str::uuid()]))->assertForbidden()->assertJsonPath('code', 'account_app_only');
    $this->putJson("/api/v1/consumer/members/{$this->member->id}/addresses/{$id}", address(), miniProgramHeaders())->assertForbidden()->assertJsonPath('code', 'account_app_only');
    $this->deleteJson("/api/v1/consumer/members/{$this->member->id}/addresses/{$id}", [], miniProgramHeaders())->assertForbidden()->assertJsonPath('code', 'account_app_only');

    expect(addressList())->toHaveCount(1);
});

test('each change is on the Member\'s trail as their own edit in the app, without the address; one that changes nothing is not', function () {
    $id = addAddress(address())->json('id');
    $this->putJson("/api/v1/consumer/members/{$this->member->id}/addresses/{$id}", address(['line1' => 'Moved']), mobileAppHeaders())->assertOk();
    $this->putJson("/api/v1/consumer/members/{$this->member->id}/addresses/{$id}", address(['line1' => 'Moved']), mobileAppHeaders())->assertOk();
    $this->deleteJson("/api/v1/consumer/members/{$this->member->id}/addresses/{$id}", [], mobileAppHeaders())->assertNoContent();

    $trail = CurrentTenant::run(3, fn () => MemberAudit::query()->where('member_id', $this->member->id)->orderBy('id')->get());

    expect($trail->map(fn (MemberAudit $audit): array => [$audit->action, $audit->user_id, $audit->changes])->all())->toEqual([
        [AuditAction::SelfEdited, null, ['fields' => ['addresses'], 'address' => 'added', 'source' => 'app']],
        [AuditAction::SelfEdited, null, ['fields' => ['addresses'], 'address' => 'updated', 'source' => 'app']],
        [AuditAction::SelfEdited, null, ['fields' => ['addresses'], 'address' => 'removed', 'source' => 'app']],
    ]);
});
