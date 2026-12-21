<?php

use App\Models\Tenant;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Dashboard\Mart\Mart;
use App\Services\Dashboard\TrendSeries;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(fn () => resetAnalyticsFixtures());

function snapshotWeek(int $tenantId): DashboardFilters
{
    return new DashboardFilters(
        period: 'custom',
        startDate: '2026-08-09',
        endDate: '2026-08-15',
        compareStartDate: '2026-08-02',
        compareEndDate: '2026-08-08',
        tenantId: $tenantId,
    );
}

test('a snapshot carries the latest value into each day instead of summing days', function () {
    $tenant = Tenant::factory()->create();

    seedDailyActiveMembersRows($tenant->id, [
        ['business_date' => '2026-08-01', 'active_members' => 40],
        ['business_date' => '2026-08-05', 'active_members' => 45],
        ['business_date' => '2026-08-11', 'active_members' => 50],
        ['business_date' => '2026-08-13', 'active_members' => 48],
    ]);

    $series = app(TrendSeries::class);
    $snapshots = $series->snapshots($series->daily(snapshotWeek($tenant->id)), Mart::DailyActiveMembers, snapshotWeek($tenant->id), [
        'active' => 'COALESCE(SUM(active_members), 0)',
    ]);

    // Keyed by day of the range. The first days carry 08-05 from before the
    // range; days without a row carry the one before.
    expect($snapshots['current']['active'])->toBe([45.0, 45.0, 50.0, 50.0, 48.0, 48.0, 48.0])
        ->and($snapshots['previous']['active'])->toBe([40.0, 40.0, 40.0, 45.0, 45.0, 45.0, 45.0]);
});

test('a snapshot with no rows up to the end of the range is empty', function () {
    $tenant = Tenant::factory()->create();

    seedDailyActiveMembersRows($tenant->id, [
        ['business_date' => '2026-08-20', 'active_members' => 40],
    ]);

    $series = app(TrendSeries::class);
    $snapshots = $series->snapshots($series->daily(snapshotWeek($tenant->id)), Mart::DailyActiveMembers, snapshotWeek($tenant->id), [
        'active' => 'COALESCE(SUM(active_members), 0)',
    ]);

    expect($snapshots['current']['active'])->toBe([])
        ->and($snapshots['previous']['active'])->toBe([]);
});

test('a snapshot needs a daily mart', function () {
    $series = app(TrendSeries::class);

    $series->snapshots($series->daily(snapshotWeek(1)), Mart::MonthlyActiveMembers, snapshotWeek(1), [
        'active' => 'COALESCE(SUM(active_members), 0)',
    ]);
})->throws(LogicException::class);

test('a snapshot needs daily points, as a level has no sum over a week', function () {
    $series = app(TrendSeries::class);
    $filters = new DashboardFilters(period: 'custom', startDate: '2026-06-01', endDate: '2026-08-15', tenantId: 1);

    $series->snapshots($series->points($filters), Mart::DailyActiveMembers, $filters, [
        'active' => 'COALESCE(SUM(active_members), 0)',
    ]);
})->throws(LogicException::class);
