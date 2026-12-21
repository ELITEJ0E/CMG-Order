<?php

use App\Automations\Automation;
use App\Automations\AutomationRun;
use App\Broadcasting\Broadcast;
use App\Broadcasting\BroadcastStatus;
use App\Campaigns\Campaign;
use App\Customer\Members\Member;
use App\Messaging\MessageChannel;
use App\Models\Tenant;
use App\Models\User;
use App\Segments\EvaluateSegment;
use App\Segments\Rules;
use App\Segments\SaveSegment;
use App\Segments\Segment;
use App\Segments\SegmentRun;
use App\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\Queue;
use Tests\Support\WarehouseMarts;

beforeEach(function () {
    WarehouseMarts::fresh();
    WarehouseMarts::refresh('2026-10-26');
    WarehouseMarts::firstOrder(3, '2026-01-01');
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    $this->travelTo('2026-10-27T02:00:00Z');
    // A new Segment's first run is queued as it is saved: these tests write the runs they read.
    Queue::fake([EvaluateSegment::class]);
});

function pageSegment(string $name = 'Active regulars'): Segment
{
    $user = User::factory()->for(Tenant::query()->findOrFail(3))->create();
    $rules = Rules::parse(['all' => [['fact' => 'lifecycle_stage', 'operator' => 'in', 'value' => ['active']]]]);

    return CurrentTenant::run(3, fn (): Segment => app(SaveSegment::class)->create($name, null, $rules, $user));
}

/**
 * A run of the Segment on a date: its Members, and (from slice 12c) their Visits and what they paid over the 91 days.
 */
function pageRun(Segment $segment, string $on, int $members, ?int $visits = null, ?int $collected = null): void
{
    CurrentTenant::run(3, fn () => SegmentRun::query()->create([
        'segment_id' => $segment->id, 'segment_version_id' => $segment->latestVersion->id, 'as_of_date' => $on,
        'members' => $members, 'entered' => 0, 'exited' => 0, 'visits' => $visits, 'collected' => $collected, 'ran_at' => now(),
    ]));
}

test('Segment Trend reads each day as at the latest run on or before it, against the period before, as long', function () {
    $segment = pageSegment();
    pageRun($segment, '2026-08-25', 2);
    pageRun($segment, '2026-09-20', 3, 3, 4500);
    pageRun($segment, '2026-10-10', 4, 6, 9000);
    pageRun($segment, '2026-10-25', 5, 10, 20000);
    signInToTenant($this->tenant, ['marketer']);

    $this->get("/segments/{$segment->id}?period=28")->assertOk()->assertInertia(fn ($page) => $page
        ->component('Segments/Show')
        ->where('tab', 'overview')
        ->where('segment.name', 'Active regulars')
        ->where('period.days', 28)
        ->count('trend.days', 28)
        ->where('trend.days.0', '2026-09-29')
        ->where('trend.days.27', '2026-10-26')
        // 29 Sep carries the run of 20 Sep; 10 Oct is the 12th day; 26 Oct carries the run of 25 Oct.
        ->where('trend.series.members.0', 3)
        ->where('trend.series.members.11', 4)
        ->where('trend.series.members.27', 5)
        ->where('trend.now.members', 5)
        ->where('trend.now.spendPerVisit', 2000)
        ->where('trend.now.roomToGrow', 10000)
        ->where('trend.before.members', 3)
        ->where('trend.before.spendPerVisit', 1500)
        // The period before starts on 1 Sep, carrying the run of 25 Aug, which recorded only its Members.
        ->count('trend.previous.members', 28)
        ->where('trend.previous.members.0', 2)
        ->where('trend.previous.spendPerVisit.0', null)
        ->missing('members'));
});

test('until a new Segment\'s first run lands, Segment Trend says it is in progress; the Members tab counts it live', function () {
    $segment = pageSegment();
    $member = Member::factory()->create(['tenant_id' => 3]);
    WarehouseMarts::profile(['tenant_id' => 3, 'member_id' => $member->id, 'lifecycle_stage' => 'active']);
    signInToTenant($this->tenant, ['admin']);

    $this->get("/segments/{$segment->id}")->assertInertia(fn ($page) => $page
        ->where('trend.firstRun', true)
        ->where('trend.now', null)
        ->where('size.members', 1));
    $this->get("/segments/{$segment->id}?tab=members")->assertInertia(fn ($page) => $page
        ->where('members.total', 1)
        ->count('members.rows', 1));

    pageRun($segment, '2026-10-26', 1);

    $this->get("/segments/{$segment->id}")->assertInertia(fn ($page) => $page
        ->where('trend.firstRun', false)
        ->where('trend.now.members', 1));
});

test('an archived Segment that never ran is not waiting on a first run', function () {
    $segment = pageSegment();
    CurrentTenant::run(3, fn () => $segment->forceFill(['archived_at' => now()])->save());
    signInToTenant($this->tenant, ['marketer']);

    $this->get("/segments/{$segment->id}")->assertInertia(fn ($page) => $page->where('trend.firstRun', false));
});

test('before its first run a day has no figures, nor after the Segment was archived', function () {
    $segment = pageSegment();
    pageRun($segment, '2026-10-10', 4, 6, 9000);
    $this->travelTo('2026-10-20T02:00:00Z');
    CurrentTenant::run(3, fn () => $segment->forceFill(['archived_at' => now()])->save());
    $this->travelTo('2026-10-27T02:00:00Z');
    signInToTenant($this->tenant, ['marketer']);

    $this->get("/segments/{$segment->id}?period=28")->assertInertia(fn ($page) => $page
        ->where('segment.archived', true)
        ->where('trend.series.members.10', null)
        ->where('trend.series.members.11', 4)
        ->where('trend.series.members.21', 4)
        ->where('trend.series.members.22', null)
        ->where('trend.now', null)
        ->where('can.useInCampaign', false));
});

test('the Overview lists the Campaign sends to the Segment, named as their Campaign names them, and who matches by tier and channel', function () {
    $segment = pageSegment();
    WarehouseMarts::profile(['tenant_id' => 3, 'lifecycle_stage' => 'active', 'tier' => 'GOLD', 'main_channel' => 'pos']);
    WarehouseMarts::profile(['tenant_id' => 3, 'lifecycle_stage' => 'lapsing', 'tier' => 'GOLD']);
    $user = signInToTenant($this->tenant, ['marketer']);
    $win = CurrentTenant::run(3, function () use ($segment, $user): Campaign {
        foreach (['Win back' => BroadcastStatus::Sent, 'Called off' => BroadcastStatus::Cancelled] as $name => $status) {
            $campaign = Campaign::query()->create(['name' => $name, 'created_by' => $user->id]);
            $campaign->broadcasts()->create([
                'tenant_id' => 3, 'segment_id' => $segment->id, 'segment_version_id' => $segment->latestVersion->id, 'send_at' => now(),
                'status' => $status, 'scheduled_by' => $user->id, 'channels' => [MessageChannel::Whatsapp, MessageChannel::Sms], 'recipients' => 12,
            ]);
            $first ??= $campaign;
        }

        return $first;
    });

    $this->get("/segments/{$segment->id}")->assertInertia(fn ($page) => $page
        // The cancelled send is left out, as v1.1 leaves out what never went.
        ->count('usedIn', 1)
        ->where('usedIn.0.kind', 'campaign')
        ->where('usedIn.0.id', $win->id)
        ->where('usedIn.0.name', 'Win back')
        ->where('usedIn.0.status', 'sent')
        ->where('usedIn.0.send', ['no' => 1, 'followUp' => false])
        ->where('usedIn.0.at', '2026-10-27T02:00:00+00:00')
        ->where('usedIn.0.messaged', 12)
        ->where('segment.family', null)
        ->where('breakdown.tier', [['key' => 'GOLD', 'members' => 1, 'visits' => 0, 'collected' => 0]])
        ->where('breakdown.channel', [['key' => 'pos', 'members' => 1, 'visits' => 0, 'collected' => 0]])
        // The header's Members link: who matches today, out of every Member.
        ->where('size', ['members' => 1, 'share' => 0.5])
        ->where('can.useInCampaign', true));
});

test('Used In lists the Automation whose trigger reaches a prebuilt Segment, with what its runs messaged; All Segments counts it', function () {
    $segment = lapsingSegment();
    $user = signInToTenant($this->tenant, ['marketer']);
    $automation = CurrentTenant::run(3, function () use ($user): Automation {
        $lapsed = Automation::query()->create([
            'name' => 'We Miss You', 'trigger' => 'lapsed', 'timing' => 'right_away', 'offer' => 'voucher', 'voucher_id' => makeVoucher()->id,
            'created_by' => $user->id, 'active_since' => '2026-10-01 09:00:00',
        ]);
        // Another trigger reaches another Segment.
        Automation::query()->create(['name' => 'Welcome', 'trigger' => 'welcome', 'timing' => 'right_away', 'offer' => 'none', 'created_by' => $user->id]);
        foreach ([4, 3] as $recipients) {
            $run = AutomationRun::query()->create(['automation_id' => $lapsed->id, 'moments' => 1, 'members' => 1, 'stale' => 0, 'capped' => 0]);
            Broadcast::query()->create(['automation_run_id' => $run->id, 'send_at' => now(), 'status' => BroadcastStatus::Sent, 'recipients' => $recipients]);
        }

        return $lapsed;
    });

    $this->get("/segments/{$segment->id}")->assertInertia(fn ($page) => $page
        ->where('segment.family', 'lifecycle')
        ->count('usedIn', 1)
        ->where('usedIn.0.key', "automation-{$automation->id}")
        ->where('usedIn.0.kind', 'automation')
        ->where('usedIn.0.id', $automation->id)
        ->where('usedIn.0.name', 'We Miss You')
        ->where('usedIn.0.status', 'on')
        ->where('usedIn.0.send', null)
        ->where('usedIn.0.at', '2026-10-01T09:00:00+00:00')
        ->where('usedIn.0.messaged', 7));

    $this->get('/segments/library')->assertInertia(fn ($page) => $page
        ->where('segments', fn ($rows) => collect($rows)->firstWhere('id', $segment->id)['uses'] === 1));
});

test('a run with no spend, as Dormant\'s, has no figures but its Members', function () {
    $segment = pageSegment();
    pageRun($segment, '2026-10-25', 5, 0, 0);
    signInToTenant($this->tenant, ['marketer']);

    $this->get("/segments/{$segment->id}?period=28")->assertInertia(fn ($page) => $page
        ->where('trend.now.members', 5)
        ->where('trend.now.visitsPerMonth', null)
        ->where('trend.now.spendPerVisit', null)
        ->where('trend.now.salesPerMonth', null)
        ->where('trend.now.roomToGrow', null));
});

test('the Members tab lists who matches today; names only for staff who see personal data', function (string $role, bool $named) {
    $segment = pageSegment();
    $member = Member::factory()->create(['tenant_id' => 3, 'first_name' => 'Aisyah', 'last_name' => 'Rahman']);
    WarehouseMarts::profile(['tenant_id' => 3, 'member_id' => $member->id, 'lifecycle_stage' => 'active', 'last_visit_on' => '2026-10-20']);
    WarehouseMarts::profile(['tenant_id' => 3, 'lifecycle_stage' => 'dormant']);
    signInToTenant($this->tenant, [$role]);

    $this->get("/segments/{$segment->id}?tab=members")->assertInertia(fn ($page) => $page
        ->where('tab', 'members')
        ->where('members.total', 1)
        ->where('members.rows', $named ? [[
            'id' => $member->id, 'name' => 'Aisyah Rahman', 'phone' => $member->phone,
            'lastVisitOn' => '2026-10-20', 'stage' => 'active', 'visits' => 0, 'recentVisits' => 0, 'spend' => 0, 'reachable' => false,
        ]] : null)
        ->missing('trend')
        ->missing('breakdown'));
})->with([['admin', true], ['marketer', false]]);

test('the Members tab says how many of those who match a channel can reach, as the builder\'s Can Be Messaged', function () {
    $segment = pageSegment();
    WarehouseMarts::profile(['tenant_id' => 3, 'lifecycle_stage' => 'active', 'consent_sms' => true]);
    WarehouseMarts::profile(['tenant_id' => 3, 'lifecycle_stage' => 'active', 'consent_push' => true, 'push_device' => false]);
    WarehouseMarts::profile(['tenant_id' => 3, 'lifecycle_stage' => 'active']);
    WarehouseMarts::profile(['tenant_id' => 3, 'lifecycle_stage' => 'dormant', 'consent_sms' => true]);
    signInToTenant($this->tenant, ['marketer']);

    $this->get("/segments/{$segment->id}?tab=members")->assertInertia(fn ($page) => $page
        ->where('members.total', 3)
        ->where('members.reachable', 1));
});

test('before the first build the page still opens, with no figures', function () {
    WarehouseMarts::fresh();
    $segment = pageSegment();
    signInToTenant($this->tenant, ['marketer']);

    $this->get("/segments/{$segment->id}")->assertOk()->assertInertia(fn ($page) => $page
        ->where('asOf', null)
        ->where('period', null)
        ->missing('trend'));
});
