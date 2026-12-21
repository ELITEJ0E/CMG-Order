<?php

use App\Data\Cards\CardId;
use App\Models\DashboardLayout;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Cards\Adapters\BreakdownCards;
use App\Services\Cards\Adapters\KpiCards;
use App\Services\Cards\Adapters\MixCards;
use App\Services\Cards\Adapters\OneOffCards;
use App\Services\Cards\Adapters\TableCards;
use App\Services\Cards\Adapters\TrendCards;
use App\Services\Cards\CardAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

/*
 * A saved board of each family's cards: My Dashboard loads every card's
 * figures in its area's deferred prop, as it loads the standard board's.
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    resetAnalyticsFixtures();
    $this->travelTo(Carbon::parse('2026-06-01 02:00:00', 'UTC'));
});

test('a board of a family\'s cards loads each one\'s figures in its area\'s prop', function (string $family) {
    /** @var class-string<CardAdapter> $family */
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    seedDimOutlets($tenant->id, [['source_outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A']]);
    seedMonthlySalesRows($tenant->id, [['month' => '2026-05-01', 'outlet_id' => 'outlet-a', 'total_orders' => 2, 'net_sales' => 300]]);
    DashboardLayout::store($user, $family::cards());

    $byArea = [];
    foreach ($family::cards() as $card) {
        $byArea["{$card->area()->value}Cards"][] = $card->value;
    }

    $this->actingAs($user)
        ->get(route('home', may2026PeriodQueryParams()))
        ->assertInertia(fn ($page) => $page
            ->where('layout', array_map(fn (CardId $id) => $id->value, $family::cards()))
            ->missingAll(array_keys($byArea))
            ->loadDeferredProps(function ($cards) use ($byArea) {
                foreach ($byArea as $prop => $ids) {
                    $cards->where($prop, fn ($figures) => array_keys($figures->all()) === $ids
                        && ! in_array(null, $figures->all(), true));
                }
            }));
})->with([
    'KPI cards' => KpiCards::class,
    'trend cards' => TrendCards::class,
    'breakdown cards' => BreakdownCards::class,
    'mix cards' => MixCards::class,
    'table cards' => TableCards::class,
    'one-off cards' => OneOffCards::class,
]);
