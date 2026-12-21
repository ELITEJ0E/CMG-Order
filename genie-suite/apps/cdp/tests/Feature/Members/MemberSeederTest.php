<?php

use App\Customer\Members\JoinSource;
use App\Customer\Members\Member;
use App\Customer\Members\MemberConsent;
use App\Customer\Orders\PosOrder;
use App\Tenancy\CurrentTenant;
use Database\Seeders\MemberSeeder;

test('the dev seeder gives Hungry House POS Members with Visits, and Walk-ins, once', function () {
    $this->seed(MemberSeeder::class);
    $this->seed(MemberSeeder::class);

    app(CurrentTenant::class)->run(3, function () {
        expect(Member::query()->count())->toBe(200)
            ->and(Member::query()->where('join_source', JoinSource::Pos)->whereNotNull('joined_outlet_id')->count())->toBe(200)
            ->and(MemberConsent::query()->whereNull('outlet_id')->exists())->toBeFalse()
            ->and(MemberConsent::query()->where('granted', true)->where('channel', 'email')->whereIn('member_id', Member::query()->whereNull('email')->select('id'))->exists())->toBeFalse()
            ->and(PosOrder::query()->whereNull('member_id')->count())->toBe(300)
            ->and(PosOrder::query()->whereNotNull('member_id')->exists())->toBeTrue();
    });
});
