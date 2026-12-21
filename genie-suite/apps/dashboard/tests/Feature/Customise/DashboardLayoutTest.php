<?php

use App\Data\Cards\CardDefinitionData;
use App\Data\Cards\CardFilter;
use App\Data\Cards\CardId;
use App\Data\Cards\CardKind;
use App\Data\Shared\Coverage;
use App\Models\DashboardLayout;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Cards\CardRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(fn () => resetAnalyticsFixtures());

function layoutUser(): User
{
    $tenant = Tenant::factory()->create();

    return User::factory()->create(['tenant_id' => $tenant->id]);
}

/** @return list<string> */
function standardIds(): array
{
    return array_map(fn (CardId $id) => $id->value, CardRegistry::STANDARD_BOARD);
}

/** An available Members or Loyalty card, once Cards has built one. */
function cdpCard(): ?CardId
{
    foreach (app(CardRegistry::class)->available() as $card) {
        if ($card->area->needsCdp()) {
            return $card->id;
        }
    }

    return null;
}

/** A chart's definition, as offered, for the checks alone. */
function chartCard(CardId $id, bool $wide = false, int $rows = 2): CardDefinitionData
{
    return new CardDefinitionData(
        id: $id,
        kind: CardKind::Chart,
        title: $id->value,
        tooltip: null,
        area: $id->area(),
        section: null,
        wide: $wide,
        rows: $rows,
        filters: [CardFilter::Period],
        coverage: Coverage::LastSync,
        available: true,
    );
}

test('a user who never customised sees the standard board', function () {
    $this->actingAs(layoutUser())
        ->get(route('home'))
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page->where('layout', standardIds()));

    expect(DashboardLayout::count())->toBe(0);
});

test('Done saves the board in order, and My Dashboard draws it with only its areas\' props', function () {
    $user = layoutUser();
    $cards = ['menu.movers', 'sales.aov', 'today.live-updates', 'sales.net-sales'];

    $this->actingAs($user)
        ->from(route('home', ['period' => '2026-05']))
        ->put(route('dashboard.layout'), ['cards' => $cards])
        ->assertRedirect(route('home', ['period' => '2026-05']))
        ->assertSessionHasNoErrors();

    $row = DashboardLayout::sole();

    expect($row->tenant_id)->toBe($user->tenant_id)
        ->and($row->user_id)->toBe($user->id)
        ->and($row->cards)->toBe($cards)
        ->and($row->version)->toBe(DashboardLayout::VERSION);

    $this->actingAs($user)
        ->get(route('home'))
        ->assertInertia(fn ($page) => $page
            ->where('layout', $cards)
            ->where('brief', null)
            ->missing('outletsCards')
            ->loadDeferredProps(fn ($reload) => $reload
                ->has('todayCards', 1)
                ->has('salesCards', 2)
                ->has('menuCards', 1)
                ->missing('outletsCards')));
});

test('a layout is the user\'s own', function () {
    $user = layoutUser();
    $colleague = User::factory()->create(['tenant_id' => $user->tenant_id]);

    $this->actingAs($user)->put(route('dashboard.layout'), ['cards' => ['sales.net-sales']]);

    $this->actingAs($colleague)
        ->get(route('home'))
        ->assertInertia(fn ($page) => $page->where('layout', standardIds()));
});

test('saving again replaces the board, and an empty board is a board', function () {
    $user = layoutUser();

    $this->actingAs($user)->put(route('dashboard.layout'), ['cards' => ['sales.net-sales']]);
    $this->actingAs($user)->put(route('dashboard.layout'), ['cards' => []])->assertSessionHasNoErrors();

    expect(DashboardLayout::sole()->cards)->toBe([]);

    $this->actingAs($user)
        ->get(route('home'))
        ->assertInertia(fn ($page) => $page->where('layout', []));
});

test('Done on the standard board deletes the row, so the user follows the standard again', function () {
    $user = layoutUser();

    $this->actingAs($user)->put(route('dashboard.layout'), ['cards' => ['sales.net-sales']]);
    expect(DashboardLayout::count())->toBe(1);

    $this->actingAs($user)
        ->put(route('dashboard.layout'), ['cards' => standardIds()])
        ->assertSessionHasNoErrors();

    expect(DashboardLayout::count())->toBe(0);
});

test('a board that can\'t be saved is refused with a 422 naming the card', function (array $cards, string $message) {
    $this->actingAs(layoutUser())
        ->putJson(route('dashboard.layout'), ['cards' => $cards])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['cards' => $message]);

    expect(DashboardLayout::count())->toBe(0);
})->with([
    'unknown' => [['sales.net-sales', 'sales.nope'], 'There is no card called sales.nope.'],
    'twice' => [['sales.net-sales', 'sales.orders', 'sales.net-sales'], 'Net Sales is on the board twice.'],
    'not built' => [['menu.items-with-no-sales'], 'Items with No Sales is not available yet.'],
]);

test('the board must be a list of ids', function (mixed $cards) {
    $this->actingAs(layoutUser())
        ->putJson(route('dashboard.layout'), ['cards' => $cards])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('cards');
})->with([
    'missing' => [null],
    'a string' => ['sales.net-sales'],
    'keyed' => [['a' => 'sales.net-sales']],
]);

test('Members and Loyalty cards are saved and drawn only with the plan', function () {
    $card = cdpCard();

    if ($card === null) {
        $this->markTestSkipped('No Members or Loyalty card is available yet (Cards, B2).');
    }

    $user = layoutUser();
    $title = app(CardRegistry::class)->get($card)->title;

    config(['dashboard.local_cdp' => false]);

    $this->actingAs($user)
        ->putJson(route('dashboard.layout'), ['cards' => [$card->value]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['cards' => "{$title} is not in your plan."]);

    config(['dashboard.local_cdp' => true]);

    $this->actingAs($user)
        ->put(route('dashboard.layout'), ['cards' => ['sales.net-sales', $card->value]])
        ->assertSessionHasNoErrors();

    $this->actingAs($user)
        ->get(route('home'))
        ->assertInertia(fn ($page) => $page->where('layout', ['sales.net-sales', $card->value]));

    // Hidden while the plan lacks it, never rewritten, so it comes back with the plan.
    config(['dashboard.local_cdp' => false]);

    $this->actingAs($user)
        ->get(route('home'))
        ->assertInertia(fn ($page) => $page->where('layout', ['sales.net-sales']));

    expect(DashboardLayout::sole()->cards)->toBe(['sales.net-sales', $card->value]);
});

test('on read, an unknown card is skipped and one not offered hidden, without rewriting the row', function () {
    $user = layoutUser();
    $stored = ['sales.retired-card', 'sales.orders', 'menu.items-with-no-sales', 'outlets.ranking'];

    DashboardLayout::query()->create([
        'tenant_id' => $user->tenant_id,
        'user_id' => $user->id,
        'cards' => $stored,
        'version' => DashboardLayout::VERSION,
    ]);

    $this->actingAs($user)
        ->get(route('home'))
        ->assertInertia(fn ($page) => $page->where('layout', ['sales.orders', 'outlets.ranking']));

    expect(DashboardLayout::sole()->cards)->toBe($stored);
});

test('the checks count the 48 cells, naming the card that overflows', function () {
    $registry = app(CardRegistry::class);
    // Twelve 4-cell charts fill the grid; a thirteenth doesn't fit.
    $charts = array_slice(array_values(array_filter(
        CardId::cases(),
        fn (CardId $id) => $registry->get($id)->kind === CardKind::Chart,
    )), 0, 13);
    $offered = [];

    foreach ($charts as $id) {
        $offered[$id->value] = chartCard($id);
    }

    $ids = array_map(fn (CardId $id) => $id->value, $charts);

    expect(DashboardLayout::problem(array_slice($ids, 0, 12), $registry, $offered))->toBeNull()
        ->and(DashboardLayout::problem($ids, $registry, $offered))
        ->toBe("{$ids[12]} does not fit: the board would take 52 of its 48 cells.");
});

test('the checks count a wide card as 4 cells a row', function () {
    $registry = app(CardRegistry::class);
    $wide = chartCard(CardId::MenuEngineering, wide: true);
    $short = chartCard(CardId::SalesOrderTypeMix, rows: 1);

    expect($wide->cells())->toBe(8)
        ->and($short->cells())->toBe(2)
        ->and(DashboardLayout::problem(
            [CardId::MenuEngineering->value, CardId::SalesOrderTypeMix->value],
            $registry,
            [CardId::MenuEngineering->value => $wide, CardId::SalesOrderTypeMix->value => $short],
        ))->toBeNull();
});

test('on read, a card stored twice is drawn once and a stored non-id skipped', function () {
    $registry = app(CardRegistry::class);

    expect(DashboardLayout::read(['sales.net-sales', 'sales.net-sales', 42], $registry, $registry->forPlan(true)))
        ->toBe([CardId::SalesNetSales]);
});
