<?php

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

beforeEach(function () {
    $tenant = Tenant::factory()->create();
    $this->actingAs(User::factory()->create(['tenant_id' => $tenant->id]));

    config([
        'ai_engine.starters.opens_at' => '10:00',
        'ai_engine.starters.closes_at' => '22:00',
        'ai_engine.starters.demo' => false,
    ]);
});

/** Tue 10 Nov 2026 in Kuala Lumpur, the guidelines' example day. */
function onTuesdayAt(string $time): void
{
    test()->travelTo(Carbon::parse("2026-11-10 {$time}:00", config('dashboard.business_timezone')));
}

test('the starter questions follow the time of day, as the guidelines write them', function (string $time, array $questions) {
    onTuesdayAt($time);

    $this->getJson(route('ask.chat'))
        ->assertOk()
        ->assertJsonPath('suggestions', $questions)
        ->assertJsonPath('startersDemo', null);
})->with([
    'before opening' => ['07:30', [
        'How did yesterday close against last Monday?',
        'Which outlets fell furthest below usual yesterday?',
        'How did the last 28 days compare with the 28 before?',
    ]],
    'opening time is trading' => ['10:00', [
        'How are today\'s sales so far against last Tuesday?',
        'Which outlets are furthest behind pace today?',
        'How did the last 28 days compare with the 28 before?',
    ]],
    'during trading' => ['11:42', [
        'How are today\'s sales so far against last Tuesday?',
        'Which outlets are furthest behind pace today?',
        'How did the last 28 days compare with the 28 before?',
    ]],
    'closing time is after close' => ['22:00', [
        'How did today close against last Tuesday?',
        'Which outlets and channels led today?',
        'How is this week tracking against last week?',
    ]],
]);

test('the demo switch is demo only', function () {
    $this->postJson(route('ask.starters'), ['phase' => 'after_close'])->assertNotFound();
});

test('with the demo on, the phase picked writes the questions until another is picked', function () {
    config(['ai_engine.starters.demo' => true]);
    onTuesdayAt('11:42');

    $this->getJson(route('ask.chat'))
        ->assertJsonPath('startersDemo', ['phase' => 'during_trading']);

    $this->postJson(route('ask.starters'), ['phase' => 'after_close'])
        ->assertOk()
        ->assertJsonPath('startersDemo', ['phase' => 'after_close'])
        ->assertJsonPath('suggestions.0', 'How did today close against last Tuesday?');

    $this->getJson(route('ask.chat'))
        ->assertJsonPath('startersDemo', ['phase' => 'after_close'])
        ->assertJsonPath('suggestions.2', 'How is this week tracking against last week?');
});

test('the demo switch takes only a known phase', function () {
    config(['ai_engine.starters.demo' => true]);

    $this->postJson(route('ask.starters'), ['phase' => 'lunch'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('phase');
});

test('the phase picked is only for the user who picked it', function () {
    config(['ai_engine.starters.demo' => true]);
    onTuesdayAt('11:42');

    $this->postJson(route('ask.starters'), ['phase' => 'before_opening'])->assertOk();

    $this->actingAs(User::factory()->create(['tenant_id' => auth()->user()->tenant_id]))
        ->getJson(route('ask.chat'))
        ->assertJsonPath('startersDemo', ['phase' => 'during_trading']);
});
