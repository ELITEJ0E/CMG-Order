<?php

use App\Customer\Members\Member;
use App\Customer\Members\MemberConsent;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;

beforeEach(function () {
    fakeGeniePos([organization(3, 'Hungry House'), organization(4, 'Kopi Corner')]);
    Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    $this->signUp = ['phone' => '+60123456789', 'first_name' => ' Aina ', 'email' => 'aina@example.my', 'outlet_id' => 'OUT-12', 'consent' => ['sms' => true, 'email' => true, 'whatsapp' => false], 'asked_by' => ['pos_staff_id' => 'STF-4']];
});

test('a Member is found by phone, however the cashier typed it, and POS sees only their first name and standing', function (string $phone) {
    $member = Member::factory()->create(['tenant_id' => 3, 'phone' => '60123456789', 'first_name' => 'Aina']);

    posGet('members/lookup', ['phone' => $phone, 'outlet_id' => 'OUT-12'])
        ->assertOk()
        ->assertExactJson(['member_id' => $member->id, 'first_name' => 'Aina', 'tier' => null, 'points_balance' => 0, 'points_held' => 0, 'points_available' => 0, 'points_expiring' => null, 'points_name' => ['one' => 'point', 'many' => 'points'], 'next_tier' => null]);
})->with(['E.164' => ['+60123456789'], 'local' => ['012-345 6789'], 'without the plus' => ['60123456789']]);

test('a phone with no Member is 404 member_not_found, even when another Tenant has one', function () {
    Member::factory()->create(['phone' => '60123456789']);

    posGet('members/lookup', ['phone' => '0123456789', 'outlet_id' => 'OUT-12'])
        ->assertNotFound()
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJson(['status' => 404, 'code' => 'member_not_found']);
});

test('a phone that is not a Malaysian mobile is 422 invalid_phone', function (string $uri, string $method) {
    $response = $method === 'GET'
        ? posGet($uri, ['phone' => '03-1234 5678', 'outlet_id' => 'OUT-12'])
        : posPost($uri, [...test()->signUp, 'phone' => '03-1234 5678']);

    $response->assertStatus(422)->assertJson(['code' => 'invalid_phone']);
})->with(['lookup' => ['members/lookup', 'GET'], 'sign-up' => ['members', 'POST']]);

test('a lookup without a phone or outlet is 400', function (array $query) {
    posGet('members/lookup', $query)->assertStatus(400)->assertJson(['code' => 'invalid_request']);
})->with(['no phone' => [['outlet_id' => 'OUT-12']], 'no outlet' => [['phone' => '0123456789']]]);

test('signing up creates a Member who joined at the outlet, with consent on every channel', function () {
    $response = posPost('members', $this->signUp)->assertCreated();

    CurrentTenant::run(3, function () use ($response) {
        $member = Member::query()->sole();

        expect($response->json())->toBe(['member_id' => $member->id, 'first_name' => 'Aina', 'tier' => null, 'points_balance' => 0, 'points_held' => 0, 'points_available' => 0, 'points_expiring' => null, 'points_name' => ['one' => 'point', 'many' => 'points'], 'next_tier' => null])
            ->and($member->only(['phone', 'first_name', 'email', 'joined_outlet_id']))->toBe(['phone' => '60123456789', 'first_name' => 'Aina', 'email' => 'aina@example.my', 'joined_outlet_id' => 'OUT-12'])
            ->and($member->join_source->value)->toBe('pos')
            ->and(MemberConsent::query()->orderBy('channel')->get()->map(fn (MemberConsent $row) => [$row->channel->value, $row->granted, $row->outlet_id, $row->pos_staff_id])->all())
            ->toBe([['email', true, 'OUT-12', 'STF-4'], ['sms', true, 'OUT-12', 'STF-4'], ['whatsapp', false, 'OUT-12', 'STF-4']]);
    });
});

test('signing up a phone that is already a Member returns them unchanged with 200', function () {
    $member = Member::factory()->create(['tenant_id' => 3, 'phone' => '60123456789', 'first_name' => 'Nur']);

    posPost('members', $this->signUp)->assertOk()->assertJson(['member_id' => $member->id, 'first_name' => 'Nur']);

    CurrentTenant::run(3, fn () => expect(Member::query()->count())->toBe(1)->and(MemberConsent::query()->count())->toBe(0));
});

test('a sign-up that breaks the contract is 400 with what is wrong', function (array $change, string $field) {
    $response = posPost('members', [...test()->signUp, ...$change])->assertStatus(400)->assertJson(['code' => 'invalid_request']);

    expect($response->json('errors'))->toHaveKey($field);
})->with([
    'a channel missing' => [['consent' => ['sms' => true, 'email' => false]], 'consent.whatsapp'],
    'no cashier' => [['asked_by' => []], 'asked_by'],
    'a bad email' => [['email' => 'not-an-email'], 'email'],
]);
