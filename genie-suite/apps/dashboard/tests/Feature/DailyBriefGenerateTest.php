<?php

use App\Jobs\WriteDailyBrief;
use App\Models\DailyBrief;
use App\Models\DailyBriefApiCall;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AiEngine\DailyBriefRecorder;
use App\Services\AiEngine\DailyBriefs;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    resetAnalyticsFixtures();

    // Mon 16 Nov 2026, 9:00am in Kuala Lumpur: yesterday is Sun 15 Nov.
    $this->travelTo(Carbon::parse('2026-11-16 09:00:00', 'Asia/Kuala_Lumpur'));

    $this->tenant = Tenant::factory()->create();
    $this->user = User::factory()->create(['tenant_id' => $this->tenant->id]);

    config([
        'ai_engine.base_url' => 'https://ai-engine.test',
        'ai_engine.daily_brief.path' => '/business-brief/generate',
        'ai_engine.daily_brief.demo' => true,
        'ai_engine.tenant_bearer.signing_secret' => 'test-signing-secret',
    ]);
});

/**
 * @return array{headline: string, items: list<array{text: string, status: string, context: string}>}
 */
function generatedBrief(): array
{
    return [
        'headline' => 'Sales eased and service times are running longer than usual.',
        'items' => [
            ['text' => 'Net sales slipped to RM 94,673.34', 'status' => 'Monitor', 'context' => 'Net Sales fell across 3 completed weeks.'],
        ],
    ];
}

test('Generate starts the brief on the queue, from the closing date picked', function () {
    Queue::fake();

    $this->actingAs($this->user)
        ->from('/')
        ->post(route('daily-brief.store'), ['closing_date' => '2026-10-22'])
        ->assertRedirect('/');

    $call = DailyBriefApiCall::query()->sole();

    expect($call->tenant_id)->toBe($this->tenant->id)
        ->and($call->closing_date->format('Y-m-d'))->toBe('2026-10-22')
        ->and($call->request_payload)->toBe(['closing_date' => '2026-10-22'])
        ->and($call->completed_at)->toBeNull();

    Queue::assertPushed(WriteDailyBrief::class, fn (WriteDailyBrief $job) => $job->callId === $call->id
        && $job->connection === 'daily-brief');
});

test('Generate needs a closing date of today or earlier', function (array $input, string $error) {
    Queue::fake();

    $this->actingAs($this->user)
        ->from('/')
        ->post(route('daily-brief.store'), $input)
        ->assertRedirect('/')
        ->assertSessionHasErrors(['closing_date' => $error]);

    expect(DailyBriefApiCall::query()->count())->toBe(0);
    Queue::assertNothingPushed();
})->with([
    'missing' => [[], 'The closing date field is required.'],
    'not a date' => [['closing_date' => '22/10/2026'], 'The closing date field must match the format Y-m-d.'],
    'tomorrow' => [['closing_date' => '2026-11-17'], 'Pick today or an earlier day.'],
]);

test('a brief started without a closing date is written from yesterday when the data is current', function () {
    Queue::fake();
    seedHourlySalesRows($this->tenant->id, [
        ['business_date' => '2026-11-16', 'hour' => 8, 'outlet_id' => 'a', 'net_sales' => 100],
    ]);

    expect(app(DailyBriefs::class)->request($this->tenant->id)->closing_date->format('Y-m-d'))->toBe('2026-11-15');
});

test('a brief is written on its own queue, never handed to a second worker while it runs', function () {
    $job = new WriteDailyBrief(1);

    expect($job->connection)->toBe('daily-brief')
        ->and($job->timeout)->toBeGreaterThan(config('ai_engine.daily_brief.timeout'))
        ->and($job->timeout)->toBeLessThan(config('queue.connections.daily-brief.retry_after'));
});

test('a brief started without a closing date is written from the last trading day when the data stops before yesterday', function () {
    Queue::fake();
    seedHourlySalesRows($this->tenant->id, [
        ['business_date' => '2026-10-23', 'hour' => 12, 'outlet_id' => 'a', 'net_sales' => 100],
        ['business_date' => '2026-10-22', 'hour' => 12, 'outlet_id' => 'a', 'net_sales' => 100],
    ]);

    expect(app(DailyBriefs::class)->request($this->tenant->id)->closing_date->format('Y-m-d'))->toBe('2026-10-23');
});

test('a brief started without a closing date is written from yesterday when the Tenant has no data', function () {
    Queue::fake();

    expect(app(DailyBriefs::class)->request($this->tenant->id)->closing_date->format('Y-m-d'))->toBe('2026-11-15');
});

test('Generate while a brief is being written follows that one', function () {
    Queue::fake();

    $this->actingAs($this->user)->post(route('daily-brief.store'), ['closing_date' => '2026-10-22']);
    $this->actingAs($this->user)->post(route('daily-brief.store'), ['closing_date' => '2026-10-21']);

    expect(DailyBriefApiCall::query()->count())->toBe(1);
    Queue::assertPushed(WriteDailyBrief::class, 1);
});

test('Generate is demo only', function () {
    config(['ai_engine.daily_brief.demo' => false]);

    $this->actingAs($this->user)->post(route('daily-brief.store'), ['closing_date' => '2026-10-22'])->assertNotFound();

    expect(DailyBriefApiCall::query()->count())->toBe(0);
});

test('the job calls the AI Engine with the Tenant bearer and saves the brief', function () {
    Http::fake(['https://ai-engine.test/business-brief/generate' => Http::response(generatedBrief())]);

    $call = app(DailyBriefRecorder::class)->start($this->tenant->id, '2026-11-15', ['closing_date' => '2026-11-15']);
    (new WriteDailyBrief($call->id))->handle(app(DailyBriefs::class));

    Http::assertSent(function ($request) {
        [, $claims] = explode('.', substr($request->header('Authorization')[0], 7));
        $claims = json_decode(base64_decode(strtr($claims, '-_', '+/')), true);

        return $request->data() === ['closing_date' => '2026-11-15']
            && $claims['tenant_id'] === $this->tenant->id;
    });

    expect(DailyBrief::latestFor($this->tenant->id)?->headline)->toBe('Sales eased and service times are running longer than usual.')
        ->and($call->refresh()->success)->toBeTrue();
});

test('an engine error is recorded with its detail', function () {
    Http::fake(['*' => Http::response(['detail' => 'One or more selected outlets could not be found.'], 422)]);

    $call = app(DailyBriefRecorder::class)->start($this->tenant->id, '2026-11-15', ['closing_date' => '2026-11-15']);
    app(DailyBriefs::class)->write($call);

    expect($call->refresh()->success)->toBeFalse()
        ->and($call->status_code)->toBe(422)
        ->and($call->error_message)->toBe('One or more selected outlets could not be found.')
        ->and(app(DailyBriefs::class)->lastFailure($this->tenant->id)?->id)->toBe($call->id);
});

test('an unreachable engine is recorded', function () {
    Http::fake(fn () => throw new ConnectionException('Connection refused'));

    $call = app(DailyBriefRecorder::class)->start($this->tenant->id, '2026-11-15', ['closing_date' => '2026-11-15']);
    app(DailyBriefs::class)->write($call);

    expect($call->refresh()->success)->toBeFalse()
        ->and($call->error_message)->toBe('Unable to reach the AI Engine.')
        ->and(app(DailyBriefs::class)->writing($this->tenant->id))->toBeNull();
});

test('a call left unfinished for over 5 minutes no longer counts as writing', function () {
    $call = app(DailyBriefRecorder::class)->start($this->tenant->id, '2026-11-15', ['closing_date' => '2026-11-15']);

    expect(app(DailyBriefs::class)->writing($this->tenant->id)?->id)->toBe($call->id);

    $this->travel(6)->minutes();

    expect(app(DailyBriefs::class)->writing($this->tenant->id))->toBeNull();
});

test('My Dashboard carries the latest brief, and the demo state when the demo is on', function () {
    $this->withoutVite();
    Http::fake(['*' => Http::response(generatedBrief())]);

    $call = app(DailyBriefRecorder::class)->start($this->tenant->id, '2026-11-15', ['closing_date' => '2026-11-15']);
    app(DailyBriefs::class)->write($call);
    $brief = DailyBrief::latestFor($this->tenant->id);

    $this->actingAs($this->user)
        ->get(route('home'))
        ->assertInertia(fn ($page) => $page
            ->where('brief.id', $brief->id)
            ->where('brief.headline', 'Sales eased and service times are running longer than usual.')
            ->where('brief.closingDate', '2026-11-15')
            ->where('brief.items.0.text', 'Net sales slipped to RM 94,673.34')
            ->where('brief.items.0.status', 'Monitor')
            ->missing('brief.items.0.context')
            ->where('briefDemo', ['writing' => false, 'error' => null, 'closingDate' => '2026-10-22', 'earlier' => []])
            ->etc());

    config(['ai_engine.daily_brief.demo' => false]);

    $this->actingAs($this->user)
        ->get(route('home'))
        ->assertInertia(fn ($page) => $page
            ->where('brief.id', $brief->id)
            ->where('briefDemo', null)
            ->etc());
});

test('the demo pages back through the four briefs written before the latest', function () {
    $this->withoutVite();
    Http::fake(['*' => Http::response(generatedBrief())]);

    // Six briefs, a minute apart, from 10 to 15 Nov: only the last five show.
    $ids = [];
    foreach (range(10, 15) as $day) {
        $call = app(DailyBriefRecorder::class)->start($this->tenant->id, "2026-11-{$day}", ['closing_date' => "2026-11-{$day}"]);
        app(DailyBriefs::class)->write($call);
        $ids[] = DailyBrief::latestFor($this->tenant->id)->id;
        $this->travel(1)->minutes();
    }

    $this->actingAs($this->user)
        ->get(route('home'))
        ->assertInertia(fn ($page) => $page
            ->where('brief.id', $ids[5])
            ->where('briefDemo.earlier', fn ($earlier) => collect($earlier)->pluck('id')->all() === [$ids[4], $ids[3], $ids[2], $ids[1]])
            ->where('briefDemo.earlier.0.closingDate', '2026-11-14')
            ->where('briefDemo.earlier.0.items.0.text', 'Net sales slipped to RM 94,673.34')
            ->etc());

    config(['ai_engine.daily_brief.demo' => false]);

    $this->actingAs($this->user)
        ->get(route('home'))
        ->assertInertia(fn ($page) => $page
            ->where('brief.id', $ids[5])
            ->where('briefDemo', null)
            ->etc());
});

test('My Dashboard has no brief before one is written', function () {
    $this->withoutVite();

    $this->actingAs($this->user)
        ->get(route('home'))
        ->assertInertia(fn ($page) => $page->where('brief', null)->etc());
});
