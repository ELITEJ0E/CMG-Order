<?php

use App\Events\FeedAdvanced;
use App\Models\Item;
use App\Models\ItemAvailability;
use App\Tenancy\CurrentTenant;
use Genie\Auth\Testing\FakeOrganizations;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/*
 * 86 from the till (B12a, f14): PUT /availability/{item} switches an item off or on at the device's outlet per
 * channel, raises the outlet's catalogue version and nudges its devices. The Back Office's own switch is the admin
 * API's (ItemAvailabilityController).
 */

beforeEach(function () {
    fakeBackOffice([
        FakeOrganizations::organization(3, 'Hungry House', ['pos']),
        FakeOrganizations::organization(4, 'Kopi Lane', ['pos']),
    ]);
    $this->outlet = outlet();
    [, $this->token] = pairedDevice(counter($this->outlet));
    $this->aisyah = staffMember($this->outlet);
    importCatalog([
        'categories' => [['code' => 'SIDES', 'name' => 'Sides']],
        'items' => [['code' => 'SID-003', 'category' => 'SIDES', 'name' => 'Cheesy Potato Wedges', 'price' => 1180]],
    ]);
    $this->wedges = CurrentTenant::run(3, fn () => Item::query()->sole());
});

function eightySix(string $token, string $itemId, array $body): TestResponse
{
    return terminal('PUT', "availability/{$itemId}", $token, $body);
}

/** The item's availability in the device's catalogue, with the catalogue's version. */
function catalogAvailability(string $token, string $itemId): array
{
    $catalog = terminal('GET', 'catalog', $token)->assertOk();

    return [collect($catalog->json('items'))->firstWhere('id', $itemId)['availability'], $catalog->json('version')];
}

test('one channel off, then all four (Mark sold out), then back on: the catalogue shows each, under a new version', function () {
    [$before, $version] = catalogAvailability($this->token, $this->wedges->id);
    expect($before)->toBe(['pos' => true, 'kiosk' => true, 'mini_program' => true, 'mobile_app' => true]);

    $off = eightySix($this->token, $this->wedges->id, ['staff_id' => $this->aisyah->id, 'kiosk' => false])->assertOk();
    [$shown, $offVersion] = catalogAvailability($this->token, $this->wedges->id);
    expect($off->json())->toBe([
        'item_id' => $this->wedges->id, 'pos' => true, 'kiosk' => false, 'mini_program' => true, 'mobile_app' => true, 'catalog_version' => $offVersion,
    ])
        ->and($shown)->toBe(['pos' => true, 'kiosk' => false, 'mini_program' => true, 'mobile_app' => true])
        ->and($offVersion)->not->toBe($version);

    $soldOut = ['pos' => false, 'kiosk' => false, 'mini_program' => false, 'mobile_app' => false];
    eightySix($this->token, $this->wedges->id, ['staff_id' => $this->aisyah->id, ...$soldOut])->assertOk()->assertJson($soldOut);
    expect(catalogAvailability($this->token, $this->wedges->id)[0])->toBe($soldOut);

    $back = array_map(fn () => true, $soldOut);
    $answer = eightySix($this->token, $this->wedges->id, ['staff_id' => $this->aisyah->id, ...$back])->assertOk();
    [$shown, $backVersion] = catalogAvailability($this->token, $this->wedges->id);
    expect($shown)->toBe($back)
        ->and($answer->json('catalog_version'))->toBe($backVersion);
});

test('the till records who switched it, and the outlet\'s devices are nudged to read the catalogue', function () {
    Event::fake([FeedAdvanced::class]);

    $answer = eightySix($this->token, $this->wedges->id, ['staff_id' => $this->aisyah->id, 'pos' => false])->assertOk();

    $row = CurrentTenant::run(3, fn () => ItemAvailability::query()->where(['item_id' => $this->wedges->id, 'channel' => 'pos'])->sole());
    expect([$row->outlet_id, $row->available, $row->changed_by])->toBe([$this->outlet->id, false, $this->aisyah->id]);
    Event::assertDispatchedTimes(FeedAdvanced::class, 1);
    Event::assertDispatched(FeedAdvanced::class, fn (FeedAdvanced $event) => $event->outletId === $this->outlet->id
        && $event->broadcastWith()['catalog_version'] === $answer->json('catalog_version'));

    // The Back Office's switch records no one.
    admin('PATCH', "outlets/{$this->outlet->id}/availability/{$this->wedges->id}", ['pos' => true])->assertOk();
    expect(CurrentTenant::run(3, fn () => ItemAvailability::query()->where(['item_id' => $this->wedges->id, 'channel' => 'pos'])->sole()->changed_by))->toBeNull();
});

test('a staff member who is not one of the outlet\'s active staff is staff_not_found', function () {
    $elsewhere = staffMember(outlet(3, ['code' => 'KLIA', 'name' => 'KLIA2']), ['code' => 'HH-0300']);
    $inactive = staffMember($this->outlet, ['code' => 'HH-0301', 'active' => false]);

    foreach ([(string) Str::uuid(), $elsewhere->id, $inactive->id] as $staffId) {
        assertProblem(eightySix($this->token, $this->wedges->id, ['staff_id' => $staffId, 'pos' => false]), 422, 'staff_not_found');
    }
    expect(CurrentTenant::run(3, fn () => ItemAvailability::query()->count()))->toBe(0);
});

test('another Tenant\'s item is not found; a body with no channel, or not a boolean, is refused', function () {
    importCatalog([
        'categories' => [['code' => 'DRINKS', 'name' => 'Drinks']],
        'items' => [['code' => 'DRK-001', 'category' => 'DRINKS', 'name' => 'Kopi O', 'price' => 350]],
    ], 4);
    $kopi = CurrentTenant::run(4, fn () => Item::query()->sole());

    assertProblem(eightySix($this->token, $kopi->id, ['staff_id' => $this->aisyah->id, 'pos' => false]), 404, 'not_found');
    assertProblem(eightySix($this->token, (string) Str::uuid(), ['staff_id' => $this->aisyah->id, 'pos' => false]), 404, 'not_found');
    assertProblem(eightySix($this->token, $this->wedges->id, ['staff_id' => $this->aisyah->id]), 422, 'validation_failed');
    assertProblem(eightySix($this->token, $this->wedges->id, ['staff_id' => $this->aisyah->id, 'pos' => 'no']), 422, 'validation_failed');
    assertProblem(eightySix($this->token, $this->wedges->id, ['pos' => false]), 422, 'validation_failed');
    expect(CurrentTenant::run(4, fn () => ItemAvailability::query()->count()))->toBe(0);
});
