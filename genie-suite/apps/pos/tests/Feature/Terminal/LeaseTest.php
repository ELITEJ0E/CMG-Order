<?php

use App\Events\TableLeasesChanged;
use Genie\Auth\Testing\FakeOrganizations;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;

/*
 * Table leases (B9): PUT and DELETE /tables/{table}/lease, GET /tables/leases. A device's short, advisory hold on a
 * table it serves online, so another device on the floor sees it taken.
 */

beforeEach(function () {
    fakeBackOffice([
        FakeOrganizations::organization(3, 'Hungry House', ['pos']),
        FakeOrganizations::organization(4, 'Kopi Lane', ['pos']),
    ]);
    $this->travelTo(now()->startOfSecond());
    $this->outlet = outlet();
    $this->counter = counter($this->outlet);
    $this->counter2 = counter($this->outlet, ['name' => 'Counter 2', 'number' => 2]);
    [$this->device, $this->token] = pairedDevice($this->counter);
    [$this->device2, $this->token2] = pairedDevice($this->counter2, ['name' => 'Counter 2 tablet']);
    $this->aisyah = staffMember($this->outlet);
    $this->t3 = floorTable($this->outlet, 'T3');
    $this->t4 = floorTable($this->outlet, 'T4');
});

function lease(string $token, string $tableId, ?string $staffId): TestResponse
{
    return terminal('PUT', "tables/{$tableId}/lease", $token, ['staff_id' => $staffId]);
}

test('a device takes a table for 120 s, and renews it while the ticket is open', function () {
    Event::fake([TableLeasesChanged::class]);

    lease($this->token, $this->t3->id, $this->aisyah->id)->assertOk()->assertExactJson([
        'table_id' => $this->t3->id,
        'device_id' => $this->device->id,
        'counter_name' => 'Counter 1',
        'staff_id' => $this->aisyah->id,
        'staff_name' => 'Aisyah Rahman',
        'expires_at' => now()->addSeconds(120)->utc()->format('Y-m-d\TH:i:s.v\Z'),
    ]);

    $this->travel(30)->seconds();
    lease($this->token, $this->t3->id, $this->aisyah->id)->assertOk()->assertJsonPath('expires_at', now()->addSeconds(120)->utc()->format('Y-m-d\TH:i:s.v\Z'));

    Event::assertDispatchedTimes(TableLeasesChanged::class, 2);
    Event::assertDispatched(TableLeasesChanged::class, fn (TableLeasesChanged $event) => $event->outletId === $this->outlet->id
        && $event->broadcastOn()->name === "private-outlet.{$this->outlet->id}"
        && $event->broadcastAs() === 'tables.leases');
});

test('a table another device holds is table_leased, with the holder, until its lease expires', function () {
    lease($this->token, $this->t3->id, $this->aisyah->id)->assertOk();

    assertProblem(lease($this->token2, $this->t3->id, null), 409, 'table_leased')
        ->assertJson(['device_id' => $this->device->id, 'counter_name' => 'Counter 1', 'staff_name' => 'Aisyah Rahman']);

    $this->travel(121)->seconds();
    lease($this->token2, $this->t3->id, null)->assertOk()->assertJson(['device_id' => $this->device2->id, 'counter_name' => 'Counter 2', 'staff_id' => null, 'staff_name' => null]);
    assertProblem(lease($this->token, $this->t3->id, $this->aisyah->id), 409, 'table_leased');
});

test('a device releases its own lease only', function () {
    lease($this->token, $this->t3->id, $this->aisyah->id)->assertOk();

    terminal('DELETE', "tables/{$this->t3->id}/lease", $this->token2)->assertNoContent();
    assertProblem(lease($this->token2, $this->t3->id, null), 409, 'table_leased');

    terminal('DELETE', "tables/{$this->t3->id}/lease", $this->token)->assertNoContent();
    lease($this->token2, $this->t3->id, null)->assertOk();
});

test('the list shows the outlet\'s live leases only, by table name', function () {
    lease($this->token, $this->t4->id, $this->aisyah->id)->assertOk();
    $this->travel(100)->seconds();
    lease($this->token2, $this->t3->id, null)->assertOk();

    expect(terminal('GET', 'tables/leases', $this->token)->assertOk()->json('leases.*.table_id'))->toBe([$this->t3->id, $this->t4->id]);

    $this->travel(30)->seconds();
    expect(terminal('GET', 'tables/leases', $this->token)->json('leases.*.table_id'))->toBe([$this->t3->id]);
});

test('another outlet\'s table, or a staff member not the Tenant\'s, is refused', function () {
    $elsewhere = floorTable(outlet(attributes: ['code' => 'KLCC', 'name' => 'Suria KLCC']), 'T3');
    $kopiLane = staffMember(outlet(4, ['code' => 'KL1']));

    assertProblem(lease($this->token, $elsewhere->id, null), 404, 'table_not_found');
    assertProblem(terminal('DELETE', "tables/{$elsewhere->id}/lease", $this->token), 404, 'table_not_found');
    assertProblem(lease($this->token, $this->t3->id, $kopiLane->id), 422, 'validation_failed')->assertJsonValidationErrors('staff_id');
});
