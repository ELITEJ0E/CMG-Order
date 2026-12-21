<?php

use App\Models\Tenant;
use Tests\Support\WarehouseMarts;

/*
| The Recency Distribution (slice 12): the Tenant's Members by days since their last Visit, or by that as a multiple of
| their stage gap, stacked by Lifecycle Stage, for every Member or one Rhythm (D9).
*/

beforeEach(function () {
    WarehouseMarts::fresh();
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    Tenant::factory()->create(['id' => 4, 'name' => 'Kopi Corner']);
    $this->travelTo('2026-10-29T02:00:00Z');
    signInToTenant($this->tenant, ['analyst']);
    WarehouseMarts::refresh('2026-10-28');
    WarehouseMarts::firstOrder(3, '2026-01-01');
    // 3, 20 and 210 days quiet.
    WarehouseMarts::profile(['tenant_id' => 3, 'lifecycle_stage' => 'active', 'last_visit_on' => '2026-10-25', 'usual_gap_days' => 7, 'stage_gap_days' => 7]);
    WarehouseMarts::profile(['tenant_id' => 3, 'lifecycle_stage' => 'lapsing', 'last_visit_on' => '2026-10-08', 'usual_gap_days' => 8, 'stage_gap_days' => 8]);
    WarehouseMarts::profile(['tenant_id' => 3, 'lifecycle_stage' => 'dormant', 'last_visit_on' => '2026-04-01', 'usual_gap_days' => 30, 'stage_gap_days' => 30]);
    WarehouseMarts::profile(['tenant_id' => 3, 'joined_on' => '2026-10-01']);
    // Joined after the as-of date, and another Tenant's.
    WarehouseMarts::profile(['tenant_id' => 3, 'joined_on' => '2026-10-29']);
    WarehouseMarts::profile(['tenant_id' => 4, 'lifecycle_stage' => 'active', 'last_visit_on' => '2026-10-27', 'usual_gap_days' => 7, 'stage_gap_days' => 7]);
});

/**
 * @return list<int> zeros, with 1 at each bin given
 */
function binsWith(int $count, int ...$ones): array
{
    $bins = array_fill(0, $count, 0);

    foreach ($ones as $one) {
        $bins[$one]++;
    }

    return $bins;
}

test('by days, Members fall in 7-day bins up to 180, then one bin for the rest, with who never visited counted apart', function () {
    $this->get('/lifecycle/recency?axis=days&bin=7')->assertOk()->assertInertia(fn ($page) => $page->component('Lifecycle/Recency')
        ->where('filters', ['rhythm' => null, 'axis' => 'days', 'bin' => 7])
        ->where('distribution.bins', fn ($bins) => count($bins) === 27 && $bins[0] === ['from' => 0, 'to' => 6] && $bins[2] === ['from' => 14, 'to' => 20]
            && $bins[25] === ['from' => 175, 'to' => 179] && $bins[26] === ['from' => 180, 'to' => null])
        ->where('distribution.stages', [
            'active' => binsWith(27, 0),
            'lapsing' => binsWith(27, 2),
            'at_risk' => binsWith(27),
            'dormant' => binsWith(27, 26),
        ])
        ->where('distribution.neverVisited', 1));
});

test('the bins are 3 days wide unless 1 or 7 is asked for (v1.1 opens on 3)', function () {
    $this->get('/lifecycle/recency?axis=days')->assertInertia(fn ($page) => $page->where('filters.bin', 3)
        ->where('distribution.bins', fn ($bins) => count($bins) === 61));
    $this->get('/lifecycle/recency?axis=days&bin=1')->assertInertia(fn ($page) => $page->where('filters.bin', 1)
        ->where('distribution.bins', fn ($bins) => count($bins) === 181 && $bins[3] === ['from' => 3, 'to' => 3])
        ->where('distribution.stages.active', binsWith(181, 3)));
    $this->get('/lifecycle/recency?axis=days&bin=3')->assertInertia(fn ($page) => $page->where('filters.bin', 3)
        ->where('distribution.stages.lapsing', binsWith(61, 6)));
    $this->get('/lifecycle/recency?axis=days&bin=5')->assertInertia(fn ($page) => $page->where('filters.bin', 3)
        ->where('distribution.bins', fn ($bins) => count($bins) === 61));
    $this->get('/lifecycle/recency?axis=days&bin=7')->assertInertia(fn ($page) => $page->where('filters.bin', 7));
});

test('the page opens against the stage gap (as the prototype), Members in quarters up to 6 times it, then one bin for the rest', function () {
    $this->get('/lifecycle/recency')->assertInertia(fn ($page) => $page->where('filters.axis', 'gap')
        ->where('distribution.bins', fn ($bins) => count($bins) === 25 && $bins[1] === ['from' => 0.25, 'to' => 0.5] && $bins[24] === ['from' => 6, 'to' => null])
        ->where('distribution.stages', [
            // 3 / 7 = 0.43, 20 / 8 = 2.5 and 210 / 30 = 7.
            'active' => binsWith(25, 1),
            'lapsing' => binsWith(25, 10),
            'at_risk' => binsWith(25),
            'dormant' => binsWith(25, 24),
        ]));
});

test('a Rhythm shows only its Members, the same as its Prebuilt Segment, and an unknown one is every Member', function () {
    $this->get('/lifecycle/recency?axis=days&bin=7&rhythm=weekly')->assertInertia(fn ($page) => $page->where('filters.rhythm', 'weekly')
        ->where('distribution.stages.active', binsWith(27, 0))
        ->where('distribution.stages.lapsing', binsWith(27))
        ->where('distribution.neverVisited', 0)
        ->where('options.rhythms.0', ['key' => 'weekly', 'label' => 'Weekly'])
        // Each Rhythm's Members who have visited (v1.1 "Weekly, 1"): every visited Member is in one.
        ->where('rhythmCounts.weekly', 1)
        ->where('rhythmCounts', fn ($counts) => array_sum($counts->all()) === 3));
    $this->get('/lifecycle/recency?axis=days&bin=7&rhythm=not_known_yet')->assertInertia(fn ($page) => $page
        ->where('distribution.stages.active', binsWith(27))
        ->where('distribution.neverVisited', 1));
    $this->get('/lifecycle/recency?axis=days&bin=7&rhythm=yearly')->assertInertia(fn ($page) => $page->where('filters.rhythm', null)
        ->where('distribution.stages.dormant', binsWith(27, 26)));
});

test('with segments.build, the Rhythm on its own opens its Prebuilt Segment; a band\'s Save as Segment is in its drawer', function () {
    signInToTenant($this->tenant, ['marketer']);
    lapsingSegment();

    // Each band's Save as Segment moved into its drawer (v1.1 gaps W20; RecencyBandTest), on the whole base.
    $this->get('/lifecycle/recency')->assertInertia(fn ($page) => $page
        ->missing('segments')
        ->where('rhythmSegment', null));
    $this->get('/lifecycle/recency?rhythm=monthly')->assertInertia(fn ($page) => $page
        ->missing('segments')
        ->where('rhythmSegment.existing', true));
});

test('both pages name the tiers by the programme\'s names, for a band\'s drawer', function () {
    enableLoyalty();

    $this->get('/lifecycle/recency')->assertOk()->assertInertia(fn ($page) => $page->where('tierNames.BRONZE', 'Bronze'));
    $this->get('/lifecycle')->assertOk()->assertInertia(fn ($page) => $page->where('tierNames.BRONZE', 'Bronze'));
});

test('the bands are the stages over the period, against the day before it', function () {
    WarehouseMarts::lifecycleDaily(3, [
        '2026-09-30' => ['active' => 2, 'lapsing' => 1],
        '2026-10-28' => ['active' => 1, 'lapsing' => 1, 'dormant' => 1, 'never_visited' => 1],
    ]);

    $this->get('/lifecycle/recency?period=28&rhythm=weekly')->assertOk()->assertInertia(fn ($page) => $page
        ->where('period.days', 28)
        ->where('stages.0', fn ($row) => $row->except('trend')->all() === ['key' => 'active', 'members' => 1, 'share' => 0.25, 'previous' => 2]
            && count($row['trend']) === 28 && $row['trend'][27] === 1)
        ->where('stages.3.key', 'dormant'));
});
