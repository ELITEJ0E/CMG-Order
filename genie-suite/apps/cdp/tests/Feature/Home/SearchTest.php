<?php

use App\Campaigns\Campaign;
use App\Customer\Members\Member;
use App\Customer\Orders\PosOrder;
use App\Customer\Vouchers\VoucherStatus;
use App\Home\Search;
use App\Models\Tenant;
use App\Segments\Segment;
use App\Tenancy\CurrentTenant;

/*
| The top bar's search (CDP prototype v1.1 `searchResults`): the current Tenant's Members, orders, Segments, Vouchers,
| Campaigns and Automations whose name or number holds the words, at most five a group with how many in all, each
| group for the staff who may open its records.
*/

beforeEach(function () {
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    Tenant::factory()->create(['id' => 4, 'name' => 'Kopi Corner']);
    $this->travelTo('2026-12-07T02:00:00Z');
});

function searchFor(string $words): array
{
    return test()->getJson('/search?q='.urlencode($words))->assertOk()->json('groups');
}

test('Members are found by name, email, Member ID or mobile number, with their phone, tier and Lifecycle Stage', function () {
    signInToTenant($this->tenant, ['admin']);
    enableLoyalty();
    $aisyah = Member::factory()->create(['tenant_id' => 3, 'first_name' => 'Aisyah', 'last_name' => 'Rahman', 'email' => 'aisyah@example.com', 'phone' => '60123456789'])->fresh();
    Member::factory()->create(['tenant_id' => 3, 'first_name' => 'Ben', 'last_name' => 'Tan', 'email' => 'ben@example.com', 'phone' => '60199999999']);
    Member::factory()->create(['tenant_id' => 4, 'first_name' => 'Aisyah', 'last_name' => 'Other', 'phone' => '60123456780']);
    Member::factory()->anonymised()->create(['tenant_id' => 3]);

    $found = [
        'id' => $aisyah->id,
        'name' => 'Aisyah Rahman',
        'phone' => '60123456789',
        'tier' => 'Bronze',
        'stage' => 'never_visited',
    ];

    expect(searchFor('aisyah'))->toBe([['group' => 'members', 'total' => 1, 'items' => [$found]]])
        ->and(searchFor('AISYAH@EXAMPLE'))->toBe([['group' => 'members', 'total' => 1, 'items' => [$found]]])
        ->and(searchFor($aisyah->code))->toBe([['group' => 'members', 'total' => 1, 'items' => [$found]]])
        // As staff say it, without the country code.
        ->and(collect(searchFor('012-345'))->firstWhere('group', 'members'))->toBe(['group' => 'members', 'total' => 1, 'items' => [$found]]);
});

test('a group holds five, the first by name, and says how many there are in all', function () {
    $user = signInToTenant($this->tenant, ['admin']);

    foreach (['Win Back G', 'Win Back A', 'Win Back F', 'Win Back C', 'Win Back E', 'Win Back B', 'Win Back D'] as $name) {
        CurrentTenant::run(3, fn () => Campaign::query()->create(['name' => $name, 'created_by' => $user->id]));
    }

    $groups = searchFor('win back');

    expect($groups)->toHaveCount(1)
        ->and($groups[0]['group'])->toBe('campaigns')
        ->and($groups[0]['total'])->toBe(7)
        ->and(array_column($groups[0]['items'], 'name'))->toBe(['Win Back A', 'Win Back B', 'Win Back C', 'Win Back D', 'Win Back E'])
        ->and($groups[0]['items'][0])->toHaveKeys(['id', 'name', 'status']);
});

test('orders are found by part of their number, the latest first, naming their Member or none', function () {
    signInToTenant($this->tenant, ['analyst']);
    $member = Member::factory()->create(['tenant_id' => 3])->fresh();
    $older = PosOrder::factory()->visitOf($member)->create(['pos_order_id' => 'ORD-004521', 'completed_at' => '2026-12-01T04:00:00Z', 'business_date' => '2026-12-01', 'outlet_id' => 'HH-SS15', 'collected' => 4250]);
    $guest = PosOrder::factory()->create(['tenant_id' => 3, 'pos_order_id' => 'ORD-004522', 'completed_at' => '2026-12-02T04:00:00Z', 'business_date' => '2026-12-02', 'outlet_id' => 'HH-BANGSAR', 'collected' => 1800]);
    PosOrder::factory()->create(['tenant_id' => 4, 'pos_order_id' => 'ORD-004523']);

    expect(searchFor('00452'))->toBe([['group' => 'orders', 'total' => 2, 'items' => [
        ['id' => $guest->id, 'order' => 'ORD-004522', 'date' => '2026-12-02', 'outlet' => 'HH-BANGSAR', 'total' => 1800, 'currency' => 'MYR', 'member' => null],
        ['id' => $older->id, 'order' => 'ORD-004521', 'date' => '2026-12-01', 'outlet' => 'HH-SS15', 'total' => 4250, 'currency' => 'MYR', 'member' => $member->code],
    ]]])
        // Words without a digit are no order number.
        ->and(searchFor('ord-'))->toBe([]);
});

test('Segments, Vouchers, Campaigns and Automations are found by name, the Tenant\'s own only', function () {
    $this->user = signInToTenant($this->tenant, ['admin']);
    $segment = CurrentTenant::run(3, fn () => Segment::query()->create(['name' => 'Teh Lovers']));
    CurrentTenant::run(4, fn () => Segment::query()->create(['name' => 'Teh Lovers too']));
    $voucher = makeVoucher(['name' => 'Free Teh Tarik', 'status' => VoucherStatus::Active]);
    $campaign = CurrentTenant::run(3, fn () => Campaign::query()->create(['name' => 'Teh Time', 'created_by' => $this->user->id]));
    $automation = automation('welcome', ['name' => 'Teh Welcome']);

    expect(searchFor('teh'))->toBe([
        ['group' => 'segments', 'total' => 1, 'items' => [['id' => $segment->id, 'name' => 'Teh Lovers', 'family' => 'custom', 'archived' => false]]],
        ['group' => 'vouchers', 'total' => 1, 'items' => [['id' => $voucher->id, 'name' => 'Free Teh Tarik', 'kind' => 'discount', 'status' => 'active']]],
        ['group' => 'campaigns', 'total' => 1, 'items' => [['id' => $campaign->id, 'name' => 'Teh Time', 'status' => 'draft']]],
        ['group' => 'automations', 'total' => 1, 'items' => [['id' => $automation->id, 'name' => 'Teh Welcome', 'trigger' => 'welcome']]],
    ]);
});

test('each group is for the staff who may open its records, and Vouchers for Tenants with the Mobile App', function () {
    $this->user = signInToTenant($this->tenant, ['analyst'], ['cdp']);
    Member::factory()->create(['tenant_id' => 3, 'first_name' => 'Teh', 'last_name' => 'Ais']);
    CurrentTenant::run(3, fn () => Segment::query()->create(['name' => 'Teh Lovers']));
    makeVoucher(['name' => 'Free Teh Tarik']);
    CurrentTenant::run(3, fn () => Campaign::query()->create(['name' => 'Teh Time', 'created_by' => $this->user->id]));

    // An analyst sees no personal data and builds no Segments; without the Mobile App there are no Vouchers.
    expect(array_column(searchFor('teh'), 'group'))->toBe(['campaigns']);

    signInWithRoles($this->user, ['support'], ['cdp', 'mobile_app']);
    expect(array_column(searchFor('teh'), 'group'))->toBe(['members', 'vouchers', 'campaigns']);

    signInWithRoles($this->user, ['marketer'], ['cdp', 'mobile_app']);
    expect(array_column(searchFor('teh'), 'group'))->toBe(['segments', 'vouchers', 'campaigns']);
});

test('one letter, or none, finds nothing; words past the limit are cut; a deleted draft is gone', function () {
    $this->user = signInToTenant($this->tenant, ['admin']);
    $draft = CurrentTenant::run(3, fn () => Campaign::query()->create(['name' => 'Teh Time', 'created_by' => $this->user->id]));
    CurrentTenant::run(3, fn () => $draft->delete());

    expect(searchFor('t'))->toBe([])
        ->and(searchFor(''))->toBe([])
        ->and(searchFor('teh'))->toBe([])
        ->and(searchFor(str_repeat('x', Search::MAX_LENGTH + 50)))->toBe([]);

    $this->getJson('/search?q[]=teh')->assertOk()->assertExactJson(['groups' => []]);
});

test('the search is for staff signed in to the CDP', function () {
    $this->getJson('/search?q=teh')->assertUnauthorized();
});
