<?php

use App\Models\Tenant;
use App\Models\User;
use App\Services\Members\MemberMeasure;
use App\Services\Menu\MenuMeasure;
use App\Services\Operations\OperationsMeasure;
use App\Services\Rewards\RewardMeasure;
use App\Services\Sales\SalesMeasure;
use App\Services\Sales\SalesMixLens;
use App\Services\Warehouse\Warehouses;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Once;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/ScanCountFixture.php';

/*
 * How many times each standard page scans each analytics table (a mart or a
 * core dimension), counted over the page and every deferred group it then
 * loads, one request per group as the browser makes them. Step 10 (Customise
 * and the card registry) must leave these as they are: My Dashboard and the
 * rail pages are no slower for it (card-registry.md, Loading it, 4).
 *
 * The counts are recorded in scan-counts.json. A change that alters one on
 * purpose (memoization that saves a scan, a page that reads a new mart)
 * records them again with RECORD_SCAN_COUNTS=1 and commits the file, so the
 * diff shows which scans moved.
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    resetAnalyticsFixtures();
    config(['dashboard.local_cdp' => true]);
    // 10:00 on Monday 1 June 2026 in Kuala Lumpur: the default period is the
    // 28 days to 31 May, and today has traded since 9.
    $this->travelTo(Carbon::parse('2026-06-01 02:00:00', 'UTC'));
});

const SCAN_COUNTS_FILE = __DIR__.'/scan-counts.json';

/**
 * The standard pages: My Dashboard and every rail page the card library
 * draws from, by route name and parameters.
 *
 * @return array<string, array{0: string, 1: array<string, string>}>
 */
function scanCountPages(): array
{
    $pages = [
        'home' => ['home', []],
        'sales' => ['sales', []],
        'operations' => ['operations', []],
        'operations.fulfillment' => ['operations.fulfillment', []],
        'outlets.index' => ['outlets.index', []],
        'outlets.growth' => ['outlets.growth', []],
        'outlets.same-store-growth' => ['outlets.same-store-growth', []],
        'outlets.sales-per-outlet' => ['outlets.sales-per-outlet', []],
        'outlets.new-outlet-performance' => ['outlets.new-outlet-performance', []],
        'menu.margin' => ['menu.margin', []],
        'menu.popularity' => ['menu.popularity', []],
        'menu.top-items-share' => ['menu.top-items-share', []],
        'menu.items.index' => ['menu.items.index', []],
        'members' => ['members', []],
        'rewards' => ['rewards', []],
    ];

    foreach (SalesMixLens::cases() as $lens) {
        $pages["sales/{$lens->path()}"] = ['sales.mix', ['mix' => $lens->path()]];
    }

    $measures = [
        'sales.measure' => SalesMeasure::cases(),
        'operations.measure' => OperationsMeasure::cases(),
        'menu.measure' => MenuMeasure::cases(),
        'members.measure' => MemberMeasure::cases(),
        'rewards.measure' => RewardMeasure::cases(),
    ];

    foreach ($measures as $route => $cases) {
        foreach ($cases as $measure) {
            $pages["{$route}/{$measure->value}"] = [$route, ['measure' => $measure->value]];
        }
    }

    ksort($pages);

    return $pages;
}

/**
 * The periods the pages are counted under: a whole month (the monthly marts)
 * and the default Last 28 Days (the daily ones).
 *
 * @return array<string, array<string, string>>
 */
function scanCountPeriods(): array
{
    return [
        'month' => ['period' => '2026-05'],
        'last-28-days' => [],
    ];
}

/**
 * The analytics tables a query reads, once for each time it names one.
 *
 * @return list<string>
 */
function tablesRead(string $sql): array
{
    preg_match_all('/"?\b(marts|core)"?\."?([a-z0-9_]+)"?/i', $sql, $matches, PREG_SET_ORDER);

    return array_map(fn (array $match) => strtolower("{$match[1]}.{$match[2]}"), $matches);
}

/** @return array<string, array<string, array<string, int>>> */
function recordedScanCounts(): array
{
    return is_file(SCAN_COUNTS_FILE)
        ? json_decode((string) file_get_contents(SCAN_COUNTS_FILE), true, flags: JSON_THROW_ON_ERROR)
        : [];
}

/**
 * A fresh request, as each one is in production: no scoped instance or
 * `once()` result carries over from the request before it, which a test's
 * requests would otherwise share.
 */
function freshRequest(): void
{
    app()->forgetScopedInstances();
    Once::flush();
}

test('the standard pages scan each table as many times as recorded', function (string $period, array $query) {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    seedScanCountFixture($tenant->id);

    /** @var array<string, array<string, int>> $counts */
    $counts = [];
    $counting = null;

    DB::listen(function (QueryExecuted $query) use (&$counts, &$counting) {
        if ($counting === null || $query->connectionName !== Warehouses::connectionName(TEST_WAREHOUSE)) {
            return;
        }

        foreach (tablesRead($query->sql) as $table) {
            $counts[$counting][$table] = ($counts[$counting][$table] ?? 0) + 1;
        }
    });

    foreach (scanCountPages() as $name => [$route, $parameters]) {
        $counting = $name;
        $counts[$name] = [];

        // Each page from a cold cache, so its count doesn't hang on the page
        // before it (DataHorizon caches the Tenant's first day).
        Cache::flush();
        freshRequest();
        $response = $this->actingAs($user)
            ->get(route($route, [...$parameters, ...$query]))
            ->assertSuccessful();

        // One request per deferred group, as the browser loads them.
        foreach (array_keys($response->viewData('page')['deferredProps'] ?? []) as $group) {
            freshRequest();
            $response->assertInertia(fn (Assert $page) => $page->loadDeferredProps([$group], fn (Assert $loaded) => $loaded));
        }

        $counting = null;
        ksort($counts[$name]);
        expect($counts[$name])->not->toBeEmpty("{$name} read no analytics table");
    }

    if (env('RECORD_SCAN_COUNTS')) {
        $recorded = recordedScanCounts();
        $recorded[$period] = $counts;
        ksort($recorded);
        file_put_contents(SCAN_COUNTS_FILE, json_encode($recorded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");
    }

    expect($counts)->toBe(recordedScanCounts()[$period] ?? null);
})->with(array_combine(
    array_keys(scanCountPeriods()),
    array_map(fn (string $period, array $query) => [$period, $query], array_keys(scanCountPeriods()), scanCountPeriods()),
));
