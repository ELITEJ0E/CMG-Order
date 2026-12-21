<?php

use App\Customer\Members\Channel;
use App\Customer\Members\Member;
use App\Customer\Members\MemberConsent;
use App\Customer\Members\SignUpMember;
use App\Customer\Members\SignUpOrigin;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->tenant = Tenant::factory()->create();
    $this->signUp = fn (...$arguments) => CurrentTenant::run($this->tenant->id, fn () => app(SignUpMember::class)->handle(...$arguments));
});

test('signing up records the outlet, and consent on every channel from the POS staff member who asked', function () {
    $result = ($this->signUp)('60123456789', ['first_name' => 'Aishah', 'email' => 'aishah@example.my'], [Channel::Sms, Channel::Email], SignUpOrigin::pos('OUT-12', 'STF-4'));

    CurrentTenant::run($this->tenant->id, function () use ($result) {
        expect($result->created)->toBeTrue()
            ->and($result->member->only(['phone', 'first_name', 'email', 'joined_outlet_id']))
            ->toBe(['phone' => '60123456789', 'first_name' => 'Aishah', 'email' => 'aishah@example.my', 'joined_outlet_id' => 'OUT-12'])
            ->and($result->member->join_source->value)->toBe('pos');

        expect(MemberConsent::query()->orderBy('channel')->get()->map(fn (MemberConsent $row) => [
            $row->channel->value, $row->granted, $row->source->value, $row->outlet_id, $row->pos_staff_id,
        ])->all())->toBe([
            ['email', true, 'pos', 'OUT-12', 'STF-4'],
            ['sms', true, 'pos', 'OUT-12', 'STF-4'],
            ['whatsapp', false, 'pos', 'OUT-12', 'STF-4'],
        ]);
    });
});

test('without consent asked, no consent is recorded', function () {
    ($this->signUp)('60123456789', ['first_name' => 'Aishah'], null, SignUpOrigin::pos('OUT-12', null));

    expect(MemberConsent::query()->withoutGlobalScope('tenant')->count())->toBe(0);
});

test('an order captured offline signs the Member up when it was completed', function () {
    $at = CarbonImmutable::parse('2026-10-20T04:16:00Z');
    $member = ($this->signUp)('60123456789', [], [Channel::Whatsapp], SignUpOrigin::pos('OUT-12', 'STF-4'), $at)->member;

    expect($member->created_at->equalTo($at))->toBeTrue()
        ->and(MemberConsent::query()->withoutGlobalScope('tenant')->pluck('recorded_at')->every(fn ($recorded) => $at->equalTo($recorded)))->toBeTrue();
});

test('signing up is idempotent on the phone, and leaves the Member and their consent unchanged', function () {
    $first = ($this->signUp)('60123456789', ['first_name' => 'Aishah'], [Channel::Sms], SignUpOrigin::pos('OUT-1', 'STF-1'));
    $second = ($this->signUp)('60123456789', ['first_name' => 'Other'], [], SignUpOrigin::pos('OUT-2', 'STF-2'));

    expect($first->created)->toBeTrue()
        ->and($second->created)->toBeFalse()
        ->and($second->member->id)->toBe($first->member->id)
        ->and($second->member->first_name)->toBe('Aishah')
        ->and(MemberConsent::query()->withoutGlobalScope('tenant')->count())->toBe(3);
});

test('the same phone can be a Member of two Tenants', function () {
    Member::factory()->create(['phone' => '60123456789']);

    expect(($this->signUp)('60123456789', [], null, SignUpOrigin::pos('OUT-1', null))->created)->toBeTrue();
});

test('the phone must be normalised', function () {
    ($this->signUp)('012-345 6789', [], [], SignUpOrigin::pos('OUT-1', null));
})->throws(InvalidArgumentException::class);

test('email consent is recorded with no email given: it covers the details given (R4)', function () {
    $member = ($this->signUp)('60123456789', [], [Channel::Email], SignUpOrigin::pos('OUT-1', null))->member;

    expect(CurrentTenant::run($member->tenant_id, fn () => Member::grantedChannels([$member->id])->get($member->id)))->toEqual([Channel::Email]);
});
