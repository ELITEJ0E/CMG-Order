<?php

use App\Customer\CustomerDatabase;
use App\Customer\Members\Member;
use App\Models\Tenant;
use Illuminate\Support\Str;

/**
 * Each Member's number and code, as the database reads them.
 *
 * @return array{0: int, 1: string}
 */
function numberOf(Member $member): array
{
    $row = CustomerDatabase::connection()->table('members')->where('id', $member->id)->first(['number', 'code']);

    return [(int) $row->number, $row->code];
}

test('each Tenant numbers its Members from 1 in the order they join, shown as CUS-000001 (HITL 7)', function () {
    [$hungry, $kopi] = Tenant::factory()->count(2)->create();
    $first = Member::factory()->for($hungry)->create();
    $theirs = Member::factory()->for($kopi)->create();
    $second = Member::factory()->for($hungry)->create();

    expect(numberOf($first))->toBe([1, 'CUS-000001'])
        ->and(numberOf($second))->toBe([2, 'CUS-000002'])
        ->and(numberOf($theirs))->toBe([1, 'CUS-000001']);
});

test('a Member inserted in SQL is numbered too, and an anonymised Member\'s number is never given again', function () {
    $tenant = Tenant::factory()->create();
    $deleted = Member::factory()->for($tenant)->create();
    anonymise($deleted);

    $id = (string) Str::uuid7();
    CustomerDatabase::connection()->table('members')->insert([
        'id' => $id, 'tenant_id' => $tenant->id, 'phone' => '60123456789', 'join_source' => 'pos', 'opt_out_code' => 'ABCDEFGHJK',
        'created_at' => now(), 'updated_at' => now(),
    ]);

    expect(CustomerDatabase::connection()->table('members')->where('id', $id)->value('code'))->toBe('CUS-000002')
        ->and(numberOf($deleted))->toBe([1, 'CUS-000001']);
});

test('past six digits the code grows rather than cuts', function () {
    $tenant = Tenant::factory()->create();
    CustomerDatabase::connection()->table('member_numbers')->insert(['tenant_id' => $tenant->id, 'last_number' => 999_999]);

    expect(numberOf(Member::factory()->for($tenant)->create()))->toBe([1_000_000, 'CUS-1000000']);
});
