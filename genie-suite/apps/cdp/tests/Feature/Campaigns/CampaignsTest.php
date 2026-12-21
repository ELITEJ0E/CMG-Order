<?php

use App\Automations\Automation;
use App\Broadcasting\Broadcast;
use App\Broadcasting\BroadcastStatus;
use App\Campaigns\Campaign;
use App\Campaigns\DispatchBroadcasts;
use App\Campaigns\SendBroadcast;
use App\Customer\Members\Member;
use App\Customer\Messaging\FakeSmsGateway;
use App\Customer\Messaging\MessagingRules;
use App\Customer\Messaging\SkipReason;
use App\Customer\Messaging\SmsDelivery;
use App\Customer\Messaging\SmsDeliveryStatus;
use App\Customer\Offers\Offer;
use App\Customer\Offers\OfferIssue;
use App\Customer\Vouchers\MemberVoucher;
use App\Customer\Vouchers\Voucher;
use App\Messaging\MessageChannel;
use App\Messaging\OptOutLink;
use App\Models\Tenant;
use App\Models\User;
use App\Segments\Segment;
use App\Tenancy\CurrentTenant;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Tests\Support\WarehouseMarts;

/*
| Campaigns' sends (slices 10 and 10b, kept by prototype v1.1): each send freezes its Audience Snapshot, gives the
| Campaign's offer, then sends its message, once whatever retries, as it was written whatever changes after. The
| builder makes the sends (CampaignBuilderTest); these make them directly, as a launch or a repeat does.
*/

const WEEKEND_TEXT = 'RM0 Hungry House: 20% off this weekend!';

beforeEach(function () {
    WarehouseMarts::fresh();
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    $this->other = Tenant::factory()->create(['id' => 4, 'name' => 'Kopi Corner']);
    config(['cdp.sms.gateways' => ['fake'], 'cdp.sms.fake.rate' => '8']);
    // 10:00 in Malaysia, outside the default quiet hours.
    $this->travelTo('2026-10-27T02:00:00Z');
});

function latestBroadcast(): Broadcast
{
    return CurrentTenant::run(3, fn () => Broadcast::query()->whereNotNull('campaign_id')->latest('id')->firstOrFail());
}

/**
 * A Campaign as the builder launches it, with its offer: a Voucher's ID, or the Offer itself.
 */
function campaignFor(string $name = 'Win back', Voucher|Offer|null $offer = null, int $tenantId = 3): Campaign
{
    $offer = $offer instanceof Voucher ? Offer::voucher($offer->id) : $offer;

    return CurrentTenant::run($tenantId, fn () => Campaign::query()->create([
        'name' => $name, 'created_by' => User::factory()->create(['tenant_id' => $tenantId])->id, ...Offer::columns($offer),
    ]));
}

/**
 * A scheduled send of the Campaign: the weekend SMS, to the Segment's latest version, tomorrow unless the attributes
 * say otherwise.
 *
 * @param  array<string, mixed>  $attributes
 */
function scheduledBroadcast(Campaign $campaign, Segment $segment, array $attributes = []): Broadcast
{
    return CurrentTenant::run($campaign->tenant_id, fn () => $campaign->broadcasts()->create([
        'tenant_id' => $campaign->tenant_id, 'segment_id' => $segment->id, 'segment_version_id' => $segment->latestVersion->id,
        'channels' => [MessageChannel::Sms], 'body' => '{brand}: 20% off this weekend!', 'text' => WEEKEND_TEXT, 'encoding' => 'ascii',
        'send_at' => now()->addDay(), 'status' => BroadcastStatus::Scheduled, 'scheduled_by' => $campaign->created_by, ...$attributes,
    ]));
}

/**
 * The same, sent now, as Send Now does.
 *
 * @param  array<string, mixed>  $attributes
 */
function sendNow(Campaign $campaign, Segment $segment, array $attributes = []): Broadcast
{
    $broadcast = scheduledBroadcast($campaign, $segment, ['send_at' => now(), ...$attributes]);
    SendBroadcast::start($broadcast);

    return CurrentTenant::run($campaign->tenant_id, fn () => $broadcast->refresh());
}

/**
 * @return list<string>
 */
function audienceOf(Broadcast $broadcast): array
{
    return DB::table('broadcast_audiences')->where('broadcast_id', $broadcast->id)->orderBy('member_id')->pluck('member_id')->all();
}

/**
 * Runs the send job again, as if a try had stopped part-way: the guard that keeps a sent Broadcast as it is (D11) is
 * lifted only to set it back to sending.
 *
 * @param  array<string, mixed>  $undo
 */
function sendAgain(Broadcast $broadcast, array $undo = []): void
{
    DB::statement('alter table broadcasts disable trigger broadcasts_guard');
    Broadcast::query()->withoutGlobalScope('tenant')->whereKey($broadcast->id)->update(['status' => BroadcastStatus::Sending, ...$undo]);
    DB::statement('alter table broadcasts enable trigger broadcasts_guard');
    app()->call([new SendBroadcast(3, $broadcast->id), 'handle']);
}

test('admins and marketers run Campaigns; support and analysts only read them, and get a 403 on every other route', function (string $role, bool $allowed) {
    $segment = lapsingSegment();
    $mine = campaignFor('Later');
    scheduledBroadcast($mine, $segment);
    $this->user = signInToTenant($this->tenant, [$role]);
    $automation = automation('welcome', smsMessage('Welcome to {brand}!'));

    $this->get('/members')->assertInertia(fn ($page) => $page->where('nav.campaigns', true));

    // Their lists and pages, with their results, are read-only for everyone with cdp.view (slice 11, D10).
    $this->get('/campaigns')->assertInertia(fn ($page) => $page->where('can.manage', $allowed));
    $this->get("/campaigns/{$mine->id}")->assertInertia(fn ($page) => $page->where('can.manage', $allowed));
    $this->get('/campaigns/performance')->assertOk();
    $this->get('/automations')->assertInertia(fn ($page) => $page->where('can.manage', $allowed));
    $this->get("/automations/{$automation->id}")->assertInertia(fn ($page) => $page->where('can.manage', $allowed));

    $status = fn (int $ok): int => $allowed ? $ok : 403;
    foreach (['/campaigns/create', '/campaigns/build?goal=win_back', '/automations/build', '/messaging/templates', '/messaging/rules', '/messaging/credits', '/messaging/test-phones'] as $page) {
        $this->get($page)->assertStatus($status(200));
    }

    if (! $allowed) {
        $this->post('/campaigns/launch', winBackPlan())->assertForbidden();
        $this->post('/campaigns/drafts', winBackPlan())->assertForbidden();
        $this->post('/campaigns/build/test', winBackPlan())->assertForbidden();
        $this->postJson('/campaigns/reach', winBackPlan())->assertForbidden();
        foreach (['pause', 'resume', 'end', 'cancel', 'follow-up'] as $move) {
            $this->post("/campaigns/{$mine->id}/{$move}")->assertForbidden();
        }
        $this->put('/messaging/rules', MessagingRules::defaults()->toArray())->assertForbidden();
        $this->post("/automations/{$automation->id}/pause")->assertForbidden();
    }
})->with([['admin', true], ['marketer', true], ['support', false], ['analyst', false]]);

test('a send freezes its Audience Snapshot, puts the Voucher in their Wallets, then sends the SMS', function () {
    WarehouseMarts::refresh('2026-10-26');
    $segment = lapsingSegment();
    $voucher = makeVoucher();
    $reached = lapsingMember($this->tenant);
    $noConsent = lapsingMember($this->tenant, ['sms' => false]);
    $holder = lapsingMember($this->tenant);
    $deleted = lapsingMember($this->tenant);
    lapsingMember($this->other);
    issueVoucher($voucher, $holder);
    anonymise($deleted);
    signInToTenant($this->tenant, ['marketer']);
    $campaign = campaignFor(offer: $voucher);

    $customer = [];
    DB::connection('customer')->listen(function (QueryExecuted $query) use (&$customer) {
        $customer[] = $query->sql;
    });
    $broadcast = sendNow($campaign, $segment);

    expect([$broadcast->status, $broadcast->recipients, $broadcast->facts_as_of->toDateString(), $broadcast->segment_version_id])
        ->toBe([BroadcastStatus::Sent, 4, '2026-10-26', $segment->latestVersion->id])
        ->and(audienceOf($broadcast))->toEqual(collect([$reached->id, $noConsent->id, $holder->id, $deleted->id])->sort()->values()->all());

    // The Voucher first (slice 10, D6): its copies are written before any Delivery is queued.
    $firstCopy = collect($customer)->search(fn (string $sql): bool => str_starts_with($sql, 'insert into "member_vouchers"'));
    $firstDelivery = collect($customer)->search(fn (string $sql): bool => str_starts_with($sql, 'insert into "sms_deliveries"'));
    expect($firstCopy)->toBeInt()->and($firstDelivery)->toBeInt()->and($firstCopy)->toBeLessThan($firstDelivery);

    // A Member who holds an unused copy gets another (slice 13e, D2); the deleted Member gets none.
    CurrentTenant::run(3, function () use ($broadcast, $reached, $noConsent, $holder) {
        $issue = OfferIssue::query()->findOrFail($broadcast->offer_issue_id);
        expect([$issue->source, $issue->source_name, $issue->issue_key, $issue->members, $issue->issued, $issue->already_held])
            ->toBe(['campaign', 'Win back', "broadcast:{$broadcast->id}", 4, 3, 0])
            ->and(MemberVoucher::query()->where('offer_issue_id', $issue->id)->pluck('member_id')->sort()->values()->all())
            ->toEqual(collect([$reached->id, $noConsent->id, $holder->id])->sort()->values()->all())
            ->and(MemberVoucher::query()->where('member_id', $holder->id)->where('status', 'unused')->count())->toBe(2);
    });
    expect(collect(app(FakeSmsGateway::class)->all())->pluck('phone')->sort()->values()->all())->toBe(collect([$reached->phone, $holder->phone])->sort()->values()->all());

    $this->get("/campaigns/{$campaign->id}")->assertInertia(fn ($page) => $page->component('Campaigns/Show')
        ->where('campaign.voucher.name', 'RM5 off')
        ->where('campaign.segment.name', 'Lapsing')
        ->where('sends.0', fn ($send) => collect($send)->only(['id', 'no', 'status', 'sendAt', 'channels', 'recipients'])->all() === [
            'id' => $broadcast->id, 'no' => 1, 'status' => 'sent', 'sendAt' => '2026-10-27T02:00:00+00:00', 'channels' => ['sms'], 'recipients' => 4,
        ]));
    $this->get("/vouchers/{$voucher->id}?tab=issues")->assertInertia(fn ($page) => $page->where('issues.0', fn ($issue) => $issue['source'] === 'campaign' && $issue['sourceName'] === 'Win back'));

    // The Snapshot never changes, whatever the Segment's Members do later; nor does a sent Broadcast (D11).
    // Each refusal is tried in a savepoint of its own, so the test's transaction outlives it.
    $refused = fn (Closure $change) => fn () => DB::transaction($change);
    expect($refused(fn () => DB::table('broadcast_audiences')->where('broadcast_id', $broadcast->id)->delete()))->toThrow(QueryException::class, 'broadcast_audiences rows are never updated or deleted')
        ->and($refused(fn () => DB::table('broadcasts')->where('id', $broadcast->id)->update(['text' => 'RM0 Changed'])))->toThrow(QueryException::class, 'a sent Broadcast never changes')
        ->and($refused(fn () => DB::table('broadcasts')->where('id', $broadcast->id)->delete()))->toThrow(QueryException::class, 'broadcasts rows are never deleted');
});

test('a later send gives the Campaign\'s Voucher only to Members no earlier send gave it, and may go without a message (D5, D6)', function () {
    WarehouseMarts::refresh('2026-10-26');
    $segment = lapsingSegment();
    $first = lapsingMember($this->tenant);
    signInToTenant($this->tenant, ['marketer']);
    $campaign = campaignFor(offer: makeVoucher());
    sendNow($campaign, $segment);
    $later = lapsingMember($this->tenant);

    // A reminder without a message: only a Campaign with an offer may (D6; slice 13g).
    $second = sendNow($campaign, $segment, ['channels' => null, 'body' => null, 'text' => null, 'encoding' => null]);

    expect([$second->status, $second->text, $second->recipients])->toBe([BroadcastStatus::Sent, null, 2])
        ->and(CurrentTenant::run(3, fn () => MemberVoucher::query()->where('offer_issue_id', $second->offer_issue_id)->pluck('member_id')->all()))->toBe([$later->id])
        ->and(collect(app(FakeSmsGateway::class)->all())->pluck('phone')->all())->toBe([$first->phone]);

    // Each send is its own: the Campaign's page lists both, oldest first.
    $this->get("/campaigns/{$campaign->id}")->assertInertia(fn ($page) => $page->where('sends.1.id', $second->id)->where('sends.1.no', 2)->where('sends.0.channels', ['sms']));
});

test('a profile offer reaches each Member once across the Campaign\'s sends (slice 13g, D11)', function () {
    WarehouseMarts::refresh('2026-10-26');
    enableLoyalty();
    $segment = lapsingSegment();
    $first = lapsingMember($this->tenant);
    signInToTenant($this->tenant, ['marketer']);
    $campaign = campaignFor(offer: Offer::profile(100, 30));

    $firstSend = sendNow($campaign, $segment);
    $later = lapsingMember($this->tenant);
    $second = sendNow($campaign, $segment, ['channels' => null, 'body' => null, 'text' => null, 'encoding' => null]);

    $reached = fn (Broadcast $broadcast): array => CurrentTenant::run(3, fn () => OfferIssue::query()->findOrFail($broadcast->offer_issue_id)->reached()->pluck('member_id')->all());
    expect($reached($firstSend))->toBe([$first->id])
        ->and($reached($second))->toBe([$later->id]);
});

test('a send retried after any step issues and sends nothing twice', function () {
    WarehouseMarts::refresh('2026-10-26');
    $segment = lapsingSegment();
    lapsingMember($this->tenant);
    signInToTenant($this->tenant, ['marketer']);
    $broadcast = sendNow(campaignFor(offer: makeVoucher()), $segment);
    $counts = fn (): array => CurrentTenant::run(3, fn (): array => [
        OfferIssue::query()->count(), MemberVoucher::query()->count(), SmsDelivery::query()->count(),
        DB::table('broadcast_audiences')->count(), count(app(FakeSmsGateway::class)->all()),
    ]);

    expect($counts())->toBe([1, 1, 1, 1, 1]);

    // As if a try stopped after the Snapshot, after the Voucher, or after the SMS: each step is found done.
    sendAgain($broadcast);
    sendAgain($broadcast, ['offer_issue_id' => null]);

    expect($counts())->toBe([1, 1, 1, 1, 1])
        ->and(latestBroadcast()->status)->toBe(BroadcastStatus::Sent)
        ->and(latestBroadcast()->offer_issue_id)->toBe($broadcast->offer_issue_id);
});

test('a send is failed with the reason, before anything is sent', function (Closure $arrange, string $reason) {
    WarehouseMarts::refresh('2026-10-26');
    $segment = lapsingSegment();
    $voucher = makeVoucher();
    lapsingMember($this->tenant);
    signInToTenant($this->tenant, ['marketer']);
    scheduledBroadcast(campaignFor(offer: $voucher), $segment, ['send_at' => '2026-10-27T04:00:00Z']);
    $arrange->call($this, $segment, $voucher);

    $this->travelTo('2026-10-27T04:00:00Z');
    $this->artisan(DispatchBroadcasts::class)->assertSuccessful();

    $broadcast = latestBroadcast();
    expect([$broadcast->status, $broadcast->failure, $broadcast->recipients, $broadcast->offer_issue_id])->toBe([BroadcastStatus::Failed, $reason, null, null])
        ->and(CurrentTenant::run(3, fn () => [OfferIssue::query()->count(), SmsDelivery::query()->count()]))->toBe([0, 0])
        ->and(audienceOf($broadcast))->toBe([]);
})->with([
    'no facts yet' => [fn () => WarehouseMarts::fresh(), 'The Member facts have not been built yet, so the Segment has no Members to send to.'],
    'an empty Segment' => [function () {
        WarehouseMarts::fresh();
        WarehouseMarts::refresh('2026-10-27');
    }, 'The Segment has no Members.'],
    'an archived Segment' => [fn ($segment) => CurrentTenant::run(3, fn () => $segment->forceFill(['archived_at' => now()])->save()), 'That Segment has been archived.'],
    'an ended Voucher' => [fn ($segment, $voucher) => CurrentTenant::run(3, fn () => $voucher->forceFill(['ended_at' => now()])->save()), 'That Voucher has ended.'],
    // Written before slice 9d, when staff had the link's room too (D10): never sent in two parts or without the link.
    'text longer than 3 SMS with the opt-out link' => [fn () => CurrentTenant::run(3, fn () => latestBroadcast()->forceFill(['text' => 'RM0 '.str_repeat('a', 418)])->save()), 'The message is now longer than 3 SMS. Shorten it, then send.'],
]);

test('a scheduled send sends the text as it was written, whatever changes after (D9)', function () {
    WarehouseMarts::refresh('2026-10-26');
    $segment = lapsingSegment();
    $member = lapsingMember($this->tenant);
    signInToTenant($this->tenant, ['marketer']);
    scheduledBroadcast(campaignFor(), $segment, ['send_at' => '2026-10-27T04:00:00Z']);

    // The brand was filled in when it was written.
    $this->tenant->forceFill(['name' => '饿屋'])->save();
    $this->travelTo('2026-10-27T04:00:00Z');
    $this->artisan(DispatchBroadcasts::class)->assertSuccessful();

    expect(latestBroadcast()->status)->toBe(BroadcastStatus::Sent)
        ->and(collect(app(FakeSmsGateway::class)->all())->map(fn (array $sms): array => Arr::only($sms, ['phone', 'text']))->all())->toBe([['phone' => $member->phone, 'text' => WEEKEND_TEXT.OptOutLink::line($member->opt_out_code)]]);
});

test('a scheduled send keeps the Segment version it was scheduled with, and is not sent before its time', function () {
    WarehouseMarts::refresh('2026-10-26');
    $lapsing = lapsingMember($this->tenant);
    $atRisk = Member::factory()->for($this->tenant)->create();
    WarehouseMarts::profile(['tenant_id' => 3, 'member_id' => $atRisk->id, 'lifecycle_stage' => 'at_risk']);
    $user = signInToTenant($this->tenant, ['admin']);
    $segment = CurrentTenant::run(3, function () use ($user) {
        $segment = Segment::query()->create(['name' => 'Regulars slipping', 'created_by' => $user->id]);
        $segment->versions()->create(['tenant_id' => 3, 'version' => 1, 'rules' => ['all' => [['fact' => 'lifecycle_stage', 'operator' => 'in', 'value' => ['lapsing']]]], 'created_at' => now()]);

        return $segment;
    });
    $broadcast = scheduledBroadcast(campaignFor(offer: makeVoucher()), $segment, ['send_at' => '2026-10-28T02:00:00Z']);
    CurrentTenant::run(3, fn () => $segment->versions()->create(['tenant_id' => 3, 'version' => 2, 'rules' => ['all' => [['fact' => 'lifecycle_stage', 'operator' => 'in', 'value' => ['lapsing', 'at_risk']]]], 'created_at' => now()]));

    $this->artisan(DispatchBroadcasts::class)->assertSuccessful();
    expect(latestBroadcast()->status)->toBe(BroadcastStatus::Scheduled);

    $this->travelTo('2026-10-28T02:00:00Z');
    $this->artisan(DispatchBroadcasts::class)->assertSuccessful();
    expect(audienceOf($broadcast))->toBe([$lapsing->id]);
});

test('a Voucher alone can go out inside the quiet hours; an SMS sent then waits for them to end, and over the cap it is skipped but the Voucher still arrives', function () {
    WarehouseMarts::refresh('2026-10-26');
    $segment = lapsingSegment();
    $voucher = makeVoucher();
    $fresh = lapsingMember($this->tenant);
    $recent = lapsingMember($this->tenant);
    signInToTenant($this->tenant, ['marketer']);
    messagingRules('22:00', '09:00', 1, 3);

    // Yesterday's SMS to one of them uses up their cap.
    CurrentTenant::run(3, function () use ($recent) {
        $message = DB::connection('customer')->table('sms_messages')->insertGetId(['tenant_id' => 3, 'broadcast_id' => 999, 'text' => 'RM0 Hi', 'encoding' => 'ascii', 'created_at' => now()->subDay()]);
        SmsDelivery::query()->insert(['tenant_id' => 3, 'sms_message_id' => $message, 'member_id' => $recent->id, 'status' => 'sent', 'queued_at' => now()->subDay(), 'sent_at' => now()->subDay()]);
    });

    // 23:30 in Malaysia.
    $this->travelTo('2026-10-27T15:30:00Z');
    $alone = sendNow(campaignFor('Voucher alone', $voucher), $segment, ['channels' => null, 'body' => null, 'text' => null, 'encoding' => null]);
    $night = sendNow(campaignFor('Night', $voucher), $segment);

    $deliveries = fn (): array => CurrentTenant::run(3, fn (): array => SmsDelivery::query()->whereHas('message', fn ($message) => $message->where('broadcast_id', $night->id))
        ->get()->map(fn (SmsDelivery $delivery): array => [$delivery->status, $delivery->held_until?->toIso8601String()])->all());
    expect([$alone->status, $night->status])->toBe([BroadcastStatus::Sent, BroadcastStatus::Sent])
        ->and(CurrentTenant::run(3, fn () => [$alone->offer_issue_id, $night->offer_issue_id]))->not->toContain(null)
        ->and(CurrentTenant::run(3, fn () => MemberVoucher::query()->where('offer_issue_id', $night->offer_issue_id)->count()))->toBe(2)
        ->and($deliveries())->toBe([[SmsDeliveryStatus::Queued, '2026-10-28T01:00:00+00:00'], [SmsDeliveryStatus::Queued, '2026-10-28T01:00:00+00:00']]);

    $this->travelTo('2026-10-28T01:00:00Z');
    $this->artisan('sms:release-held')->assertSuccessful();

    expect(CurrentTenant::run(3, fn () => SmsDelivery::query()->whereHas('message', fn ($message) => $message->where('broadcast_id', $night->id))
        ->get()->mapWithKeys(fn (SmsDelivery $delivery): array => [$delivery->member_id => [$delivery->status, $delivery->skip_reason]])->all()))
        ->toEqual([$fresh->id => [SmsDeliveryStatus::Sent, null], $recent->id => [SmsDeliveryStatus::Skipped, SkipReason::Capped]])
        ->and(collect(app(FakeSmsGateway::class)->all())->pluck('phone')->all())->toContain($fresh->phone)->not->toContain($recent->phone);
});

test('Send Test needs a Test Phone, and tells staff when the hour\'s tests are used up', function () {
    WarehouseMarts::refresh('2026-10-26');
    signInToTenant($this->tenant, ['marketer']);
    $plan = winBackPlan(['sms_body' => '20% off this weekend!']);

    $this->post('/campaigns/build/test', $plan)->assertSessionHas('error', 'Add a test phone in Messaging Setup first.');
    $account = Member::factory()->for($this->tenant)->create(['phone' => '60123456789']);
    $test = [...$plan, 'test_phones' => [testPhone('60123456789')->id]];

    foreach (range(1, 5) as $ignored) {
        $this->post('/campaigns/build/test', $test)
            ->assertSessionHas('toast', fn (array $toast) => $toast['message'] === 'Test sent: 1 message to your test phones.' && $toast['description'] === null);
    }

    $this->post('/campaigns/build/test', $test)->assertSessionHas('error', 'You have sent 5 tests this hour. Try again in 60 minutes.');
    expect(app(FakeSmsGateway::class)->all())->toHaveCount(5)
        ->and(app(FakeSmsGateway::class)->all()[0])->toMatchArray(['phone' => '60123456789', 'text' => WEEKEND_TEXT.OptOutLink::line($account->opt_out_code)]);
});

test('another Tenant\'s Campaign, send, Segment and Voucher cannot be seen or used', function () {
    WarehouseMarts::refresh('2026-10-26');
    $theirSegment = lapsingSegment(4);
    $theirVoucher = CurrentTenant::run(4, fn () => Voucher::query()->create(['name' => 'Theirs', 'discount_type' => 'amount', 'amount' => 100, 'min_spend' => 0, 'valid_from' => '2026-01-01', 'valid_until' => '2026-12-31', 'created_by' => 1]));
    $theirs = campaignFor('Theirs', tenantId: 4);
    $theirBroadcast = scheduledBroadcast($theirs, $theirSegment);
    $theirAutomation = CurrentTenant::run(4, fn () => Automation::query()->create(['name' => 'Welcome', 'trigger' => 'welcome', 'timing' => 'right_away', 'created_by' => $theirs->created_by]));
    signInToTenant($this->tenant, ['admin']);
    $mine = campaignFor('Mine');

    $this->get("/campaigns/{$theirs->id}")->assertNotFound();
    $this->get("/campaigns/{$theirs->id}/build")->assertNotFound();
    $this->post("/campaigns/{$theirs->id}/pause")->assertNotFound();
    $this->get("/broadcasts/{$theirBroadcast->id}")->assertNotFound();
    $this->get("/automations/{$theirAutomation->id}")->assertNotFound();
    $this->post('/campaigns/launch', winBackPlan(['segment_id' => $theirSegment->id]))->assertSessionHasErrors('segment_id');
    $this->post('/campaigns/launch', winBackPlan(['voucher_id' => $theirVoucher->id]))->assertSessionHasErrors('voucher_id');
    $this->get('/campaigns')->assertInertia(fn ($page) => $page->count('campaigns', 1)->where('campaigns.0.id', $mine->id));
});

test('the opt-out line is cut from scheduled sends\' text, and only theirs (slice 9b)', function () {
    $segment = lapsingSegment();
    signInToTenant($this->tenant, ['marketer']);
    $campaign = campaignFor('Old');
    $old = ['text' => 'RM0 Hungry House: 20% off Reply STOP to opt out'];
    $scheduled = scheduledBroadcast($campaign, $segment, $old);
    $cancelled = scheduledBroadcast($campaign, $segment, [...$old, 'status' => BroadcastStatus::Cancelled]);

    (require database_path('migrations/2026_11_04_000000_drop_the_sms_opt_out_line.php'))->up();

    expect([$scheduled->fresh()->text, $cancelled->fresh()->text])->toBe(['RM0 Hungry House: 20% off', $old['text']]);
});
