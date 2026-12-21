<?php

use App\Tenancy\CurrentTenant;
use App\Tenancy\TenantNotSet;
use App\Warehouse\FactsAsOf;
use App\Warehouse\LifecycleHistory;
use App\Warehouse\LoyaltyHistory;
use App\Warehouse\MemberFacts;
use App\Warehouse\WarehouseDatabase;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\WarehouseMarts;

beforeEach(fn () => WarehouseMarts::fresh());

test('MemberFacts refuses to query the marts without a current Tenant', function (string $mart) {
    expect(fn () => app(MemberFacts::class)->{$mart}())->toThrow(TenantNotSet::class);
})->with(['profiles', 'daily', 'pointsDaily', 'pointsExpiring']);

test('MemberFacts never returns another Tenant\'s rows, whatever conditions are added', function () {
    $ours = WarehouseMarts::profile(['tenant_id' => 3]);
    $theirs = WarehouseMarts::profile(['tenant_id' => 4]);
    WarehouseMarts::daily(['tenant_id' => 3, 'member_id' => $ours['member_id'], 'business_date' => '2026-10-20']);
    WarehouseMarts::daily(['tenant_id' => 4, 'member_id' => $theirs['member_id'], 'business_date' => '2026-10-20']);

    CurrentTenant::run(3, function () use ($ours, $theirs) {
        $facts = app(MemberFacts::class);

        expect($facts->profiles()->pluck('member_id')->all())->toBe([$ours['member_id']])
            ->and($facts->profiles()->where('visits_total', 0)->orWhere('tenant_id', 4)->pluck('member_id')->all())->toBe([$ours['member_id']])
            ->and($facts->daily()->where('visits', 1)->orWhere('member_id', $theirs['member_id'])->pluck('member_id')->all())->toBe([$ours['member_id']]);

        $visits = $facts->profiles()
            ->joinSub($facts->daily()->selectRaw('member_id, sum(visits) as visits')->groupBy('member_id'), 'window', 'window.member_id', '=', 'cdp_member_profile.member_id')
            ->pluck('window.visits', 'cdp_member_profile.member_id')
            ->all();

        expect($visits)->toBe([$ours['member_id'] => 1]);
    });
});

test('LifecycleHistory refuses to query without a current Tenant, and never returns another Tenant\'s rows (slice 12)', function () {
    expect(fn () => app(LifecycleHistory::class)->daily())->toThrow(TenantNotSet::class);

    WarehouseMarts::firstOrder(3, '2026-01-01');
    WarehouseMarts::firstOrder(4, '2025-01-01');
    WarehouseMarts::lifecycleDaily(3, ['2026-10-20' => ['active' => 2]]);
    WarehouseMarts::lifecycleDaily(4, ['2026-10-20' => ['active' => 9]]);
    WarehouseMarts::stageMove(['tenant_id' => 4, 'business_date' => '2026-10-20', 'from_stage' => null, 'to_stage' => 'never_visited', 'members' => 9]);
    WarehouseMarts::joinCohort(['tenant_id' => 4, 'joined_month' => '2026-10-01', 'months_after' => 0, 'members' => 9, 'visited' => 9]);

    CurrentTenant::run(3, function () {
        $history = app(LifecycleHistory::class);

        expect($history->firstOrderOn()?->toDateString())->toBe('2026-01-01')
            ->and($history->daily()->where('stage', 'active')->orWhere('tenant_id', 4)->pluck('members')->all())->toBe([2])
            ->and($history->moves()->count())->toBe(0)
            ->and($history->cohorts()->count())->toBe(0);
    });

    CurrentTenant::run(5, fn () => expect(app(LifecycleHistory::class)->firstOrderOn())->toBeNull());
});

test('LoyaltyHistory refuses to query without a current Tenant, and never returns another Tenant\'s rows (slice 12)', function () {
    expect(fn () => app(LoyaltyHistory::class)->points())->toThrow(TenantNotSet::class);

    foreach ([3 => 40, 4 => 900] as $tenantId => $points) {
        WarehouseMarts::pointsDay(['tenant_id' => $tenantId, 'business_date' => '2026-10-20', 'points_earned' => $points, 'points_outstanding' => $points]);
        WarehouseMarts::tierMove(['tenant_id' => $tenantId, 'business_date' => '2026-10-20', 'from_tier' => null, 'to_tier' => 'BRONZE', 'reason' => 'reached', 'members' => $points]);
    }

    CurrentTenant::run(3, function () {
        $history = app(LoyaltyHistory::class);

        expect($history->points()->where('points_earned', '>', 0)->orWhere('tenant_id', 4)->pluck('points_outstanding')->all())->toBe([40])
            ->and($history->tierMoves()->whereNull('from_tier')->orWhere('tenant_id', 4)->pluck('members')->all())->toBe([40]);
    });
});

test('MemberFacts never returns another Tenant\'s points', function () {
    $ours = WarehouseMarts::profile(['tenant_id' => 3, 'tier' => 'gold', 'points_balance' => 420]);
    $theirs = WarehouseMarts::profile(['tenant_id' => 4, 'tier' => 'gold', 'points_balance' => 420]);

    foreach ([[3, $ours], [4, $theirs]] as [$tenantId, $member]) {
        WarehouseMarts::pointsDaily(['tenant_id' => $tenantId, 'member_id' => $member['member_id'], 'business_date' => '2026-10-20', 'points_earned' => 50]);
        WarehouseMarts::pointsExpiring(['tenant_id' => $tenantId, 'member_id' => $member['member_id'], 'expires_on' => '2026-11-01', 'points' => 30]);
    }

    CurrentTenant::run(3, function () use ($ours, $theirs) {
        $facts = app(MemberFacts::class);

        expect($facts->profiles()->where('tier', 'gold')->pluck('points_balance', 'member_id')->all())->toBe([$ours['member_id'] => 420])
            ->and((int) $facts->pointsDaily()->where('points_earned', '>', 0)->orWhere('member_id', $theirs['member_id'])->sum('points_earned'))->toBe(50)
            ->and((int) $facts->pointsExpiring()->where('points', '>', 0)->orWhere('member_id', $theirs['member_id'])->sum('points'))->toBe(30);
    });
});

test('FactsAsOf reads the as-of date and the build time, and is null before a build', function () {
    expect(FactsAsOf::latest())->toBeNull();

    WarehouseMarts::refresh('2026-10-26', '2026-10-27 02:00:00+08');
    $asOf = FactsAsOf::latest();

    expect($asOf->date->toDateString())->toBe('2026-10-26')
        ->and($asOf->builtAt->utc()->toIso8601String())->toBe('2026-10-26T18:00:00+00:00');
});

test('the warehouse connection cannot write, even after a reconnect, and cancels a slow query', function () {
    $write = fn () => WarehouseDatabase::connection()->table(FactsAsOf::REFRESH)->insert(['as_of_date' => '2026-10-26', 'built_at' => now()]);

    expect($write)->toThrow(fn (QueryException $e) => expect($e->getCode())->toBe('25006'));

    DB::reconnect(WarehouseDatabase::CONNECTION);

    expect($write)->toThrow(fn (QueryException $e) => expect($e->getCode())->toBe('25006'))
        ->and(WarehouseDatabase::connection()->scalar('show statement_timeout'))->toBe(WarehouseDatabase::STATEMENT_TIMEOUT)
        ->and(FactsAsOf::latest())->toBeNull();
});
