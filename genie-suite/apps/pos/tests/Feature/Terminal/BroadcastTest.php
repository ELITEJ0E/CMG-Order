<?php

use App\Events\FeedAdvanced;
use App\Models\Item;
use App\Tenancy\CurrentTenant;
use Genie\Auth\Testing\FakeOrganizations;
use Illuminate\Broadcasting\Broadcasters\Broadcaster;
use Illuminate\Broadcasting\BroadcastException;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Str;

/*
 * Reverb (B9): a device subscribes to its outlet's private channel, signed by POST /broadcasting/auth, and is nudged
 * (`feed.advanced`) once a request that moved its outlet's change feed or catalogue is done. The nudge is best
 * effort: devices still poll.
 */

beforeEach(function () {
    fakeBackOffice([FakeOrganizations::organization(3, 'Hungry House', ['pos'])]);
    config([
        'broadcasting.connections.reverb.key' => 'test-key',
        'broadcasting.connections.reverb.secret' => 'test-secret',
        'broadcasting.connections.reverb.app_id' => 'test-app',
    ]);
    $this->outlet = outlet();
    $this->counter = counter($this->outlet);
    [$this->device, $this->token] = pairedDevice($this->counter);
    $this->aisyah = staffMember($this->outlet);
    openBusinessDay($this->outlet, $this->aisyah);
    importCatalog([
        'categories' => [['code' => 'SIDES', 'name' => 'Sides']],
        'items' => [['code' => 'SID-003', 'category' => 'SIDES', 'name' => 'Cheesy Potato Wedges', 'price' => 1180]],
    ]);
    $this->wedges = CurrentTenant::run(3, fn () => Item::query()->sole());
});

test('a device\'s subscription to its own outlet\'s channel is signed, with no Idempotency-Key', function () {
    $channel = "private-outlet.{$this->outlet->id}";

    terminal('POST', 'broadcasting/auth', $this->token, ['socket_id' => '123456.7890123', 'channel_name' => $channel])
        ->assertOk()
        ->assertExactJson(['auth' => 'test-key:'.hash_hmac('sha256', "123456.7890123:{$channel}", 'test-secret')]);
});

test('another outlet\'s channel, or any other, is refused', function (Closure $channel) {
    $elsewhere = outlet(attributes: ['code' => 'KLCC', 'name' => 'Suria KLCC']);

    assertProblem(terminal('POST', 'broadcasting/auth', $this->token, ['socket_id' => '123456.7890123', 'channel_name' => $channel($elsewhere)]), 403, 'channel_forbidden');
})->with([
    'another outlet\'s' => [fn ($elsewhere) => "private-outlet.{$elsewhere->id}"],
    'a public one' => [fn () => 'outlet.'.test()->outlet->id],
    'a presence one' => [fn () => 'presence-outlet.'.test()->outlet->id],
]);

test('a malformed socket ID is refused', function () {
    assertProblem(terminal('POST', 'broadcasting/auth', $this->token, ['socket_id' => 'abc', 'channel_name' => "private-outlet.{$this->outlet->id}"]), 422, 'validation_failed')
        ->assertJsonValidationErrors('socket_id');
});

test('a batch of commands nudges the outlet\'s devices once, with the feed\'s head and the catalogue\'s version', function () {
    Event::fake([FeedAdvanced::class]);

    sendCommands($this->token, openWith(1, (string) Str::uuid7(), [soldLine($this->wedges)]))->assertOk();

    $version = terminal('GET', 'catalog', $this->token)->json('version');
    Event::assertDispatchedTimes(FeedAdvanced::class, 1);
    Event::assertDispatched(FeedAdvanced::class, fn (FeedAdvanced $event) => $event->outletId === $this->outlet->id
        && $event->broadcastOn()->name === "private-outlet.{$this->outlet->id}"
        && $event->broadcastAs() === 'feed.advanced'
        && $event->broadcastWith() === ['head' => 2, 'catalog_version' => $version]);
});

test('a read nudges no one; a change to the outlet\'s floor does', function () {
    Event::fake([FeedAdvanced::class]);

    readChanges($this->token)->assertOk();
    Event::assertNotDispatched(FeedAdvanced::class);

    floorTable($this->outlet, 'T3');
    app()->terminate();
    Event::assertDispatched(FeedAdvanced::class, fn (FeedAdvanced $event) => $event->outletId === $this->outlet->id);
});

test('a broadcaster that fails does not fail the sync: the failure is reported', function () {
    Exceptions::fake();
    Broadcast::extend('failing', fn () => new class extends Broadcaster
    {
        public function auth($request) {}

        public function validAuthenticationResponse($request, $result) {}

        public function broadcast(array $channels, $event, array $payload = []): void
        {
            throw new BroadcastException('Reverb is down.');
        }
    });
    config(['broadcasting.connections.failing' => ['driver' => 'failing'], 'broadcasting.default' => 'failing']);

    sendCommands($this->token, openWith(1, (string) Str::uuid7(), [soldLine($this->wedges)]))
        ->assertOk()
        ->assertJsonPath('results.*.status', ['accepted', 'accepted']);

    Exceptions::assertReported(BroadcastException::class);
});
