<?php

use App\Automations\Automation;
use App\Automations\AutomationRun;
use App\Broadcasting\Broadcast;
use App\Broadcasting\BroadcastStatus;
use App\Campaigns\Campaign;
use App\Campaigns\CampaignGoal;
use App\Campaigns\CampaignLifecycle;
use App\Campaigns\CannotSendBroadcast;
use App\Campaigns\FollowUp;
use App\Campaigns\Outreach;
use App\Campaigns\RecentOverlap;
use App\Campaigns\SendBroadcast;
use App\Customer\Members\Member;
use App\Customer\Messaging\FakeSmsGateway;
use App\Customer\Messaging\MessagingRules;
use App\Customer\Messaging\MessagingSettings;
use App\Customer\Orders\PosOrder;
use App\Customer\Vouchers\MemberVoucher;
use App\Messaging\Fill;
use App\Messaging\FillSource;
use App\Messaging\MessageChannel;
use App\Models\Tenant;
use App\Models\User;
use App\Segments\Segment;
use App\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\Cache;
use Tests\Support\WarehouseMarts;

/*
| The 14-day overlap skip and Follow Up (CDP prototype v1.1, K2d): a send leaves out, by default, the Members a Campaign
| with the same goal messaged in the last 14 days; a running Campaign is followed up once, to the Members it messaged
| who have not ordered since, or not used its Voucher, with no second Voucher.
*/

beforeEach(function () {
    WarehouseMarts::fresh();
    WarehouseMarts::refresh('2026-10-26');
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    $this->user = User::factory()->for($this->tenant)->create();
    config(['cdp.sms.gateways' => ['fake'], 'cdp.sms.fake.rate' => '8']);
    // 10:00 in Malaysia, outside the default quiet hours.
    $this->travelTo('2026-10-27T02:00:00Z');
    $this->segment = lapsingSegment();
    // A cap high enough that only the overlap leaves anyone out.
    CurrentTenant::run(3, fn () => app(MessagingSettings::class)->save(new MessagingRules('21:00', '08:00', 20, 7), $this->user->id));
});

/**
 * A Campaign's send to the lapsing Segment, sent now.
 *
 * @param  array<string, mixed>  $broadcast
 * @param  array<string, mixed>  $campaign
 */
function sendCampaignNow(CampaignGoal $goal, array $broadcast = [], array $campaign = []): Broadcast
{
    $segment = test()->segment;

    $sent = CurrentTenant::run(3, function () use ($goal, $broadcast, $campaign, $segment): Broadcast {
        $made = Campaign::query()->create(['name' => 'Campaign '.Campaign::query()->count(), 'goal' => $goal, 'created_by' => test()->user->id, ...$campaign]);

        return $made->broadcasts()->create([
            'segment_id' => $segment->id, 'segment_version_id' => $segment->latestVersion->id, 'channels' => [MessageChannel::Sms],
            'body' => 'Come back for 20% off.', 'text' => 'RM0 Hungry House: Come back for 20% off.', 'encoding' => 'ascii',
            'send_at' => now(), 'status' => BroadcastStatus::Scheduled, 'scheduled_by' => test()->user->id, ...$broadcast,
        ]);
    });
    SendBroadcast::start($sent);

    return CurrentTenant::run(3, fn () => $sent->refresh());
}

/**
 * @return list<string>
 */
function takeSentPhones(): array
{
    $phones = collect(app(FakeSmsGateway::class)->all())->pluck('phone')->all();
    Cache::forget('fake-sms:messages');
    sort($phones);

    return $phones;
}

/**
 * @param  list<Member>  $members
 * @return list<string>
 */
function sortedPhonesOf(array $members): array
{
    $phones = array_map(fn (Member $member): string => $member->phone, $members);
    sort($phones);

    return $phones;
}

test('a send leaves out the Members a Campaign with the same goal messaged in the last 14 days, unless staff untick it', function () {
    [$aina, $ben] = [lapsingMember($this->tenant), lapsingMember($this->tenant)];
    sendCampaignNow(CampaignGoal::WinBack);
    expect(takeSentPhones())->toBe(sortedPhonesOf([$aina, $ben]));

    $chen = lapsingMember($this->tenant);
    WarehouseMarts::refresh('2026-10-26');
    $this->travel(1)->day();

    // Same goal: Aina and Ben were messaged a day ago, so only Chen is.
    $second = sendCampaignNow(CampaignGoal::WinBack);
    expect([$second->recipients, $second->left_out_recent])->toBe([1, 2])
        ->and(takeSentPhones())->toBe(sortedPhonesOf([$chen]));

    // Another goal is not flagged; nor is a send whose box staff untick, nor one started from scratch.
    expect(sendCampaignNow(CampaignGoal::Regulars)->left_out_recent)->toBe(0)
        ->and(takeSentPhones())->toBe(sortedPhonesOf([$aina, $ben, $chen]))
        ->and(sendCampaignNow(CampaignGoal::WinBack, ['leave_out_recent' => false])->left_out_recent)->toBeNull()
        ->and(takeSentPhones())->toBe(sortedPhonesOf([$aina, $ben, $chen]))
        ->and(sendCampaignNow(CampaignGoal::Scratch)->left_out_recent)->toBe(0);
    takeSentPhones();

    // Everyone left out: refused, with nothing sent.
    $all = sendCampaignNow(CampaignGoal::WinBack);
    expect([$all->status, $all->failure])->toBe([BroadcastStatus::Failed, 'A Campaign or Automation with the same goal messaged every Member of the Segment in the last 14 days.'])
        ->and(takeSentPhones())->toBe([]);

    // Fourteen days on, nobody is.
    $this->travel(15)->days();
    expect(sendCampaignNow(CampaignGoal::WinBack)->left_out_recent)->toBe(0)
        ->and(takeSentPhones())->toBe(sortedPhonesOf([$aina, $ben, $chen]));
});

test('a Win Back send leaves out the Members the Lapsed member Automation messaged in the last 14 days, and names it', function () {
    [$aina, $ben] = [lapsingMember($this->tenant), lapsingMember($this->tenant)];
    $lapsed = CurrentTenant::run(3, fn () => Automation::query()->create([
        'name' => 'We Miss You', 'trigger' => 'lapsed', 'timing' => 'right_away', 'channels' => ['sms'],
        'body' => 'We miss you.', 'text' => 'RM0 Hungry House: We miss you.', 'encoding' => 'ascii',
        'active_since' => now(), 'created_by' => $this->user->id,
    ]));
    // The Automation's run for Aina, as RunAutomation records and sends it.
    CurrentTenant::run(3, function () use ($lapsed, $aina): void {
        $run = AutomationRun::query()->create(['automation_id' => $lapsed->id, 'moments' => 1, 'members' => 1, 'stale' => 0, 'capped' => 0, 'message' => $lapsed->message()]);
        app(Outreach::class)->sendAutomationMessage($run, [$aina->id]);
    });
    expect(takeSentPhones())->toBe(sortedPhonesOf([$aina]))
        ->and(CurrentTenant::run(3, fn () => app(RecentOverlap::class)->latest(CampaignGoal::WinBack, null)))
        ->toBe(['kind' => 'automation', 'id' => $lapsed->id, 'name' => 'We Miss You']);

    $this->travel(1)->day();

    // Same goal as the Automation: Aina was messaged a day ago, so only Ben is.
    $winBack = sendCampaignNow(CampaignGoal::WinBack);
    expect([$winBack->recipients, $winBack->left_out_recent])->toBe([1, 1])
        ->and(takeSentPhones())->toBe(sortedPhonesOf([$ben]));

    // First-Timers shares its goal with After first order, not Lapsed: nobody is left out.
    expect(sendCampaignNow(CampaignGoal::FirstTimers)->left_out_recent)->toBe(0)
        ->and(takeSentPhones())->toBe(sortedPhonesOf([$aina, $ben]));
});

test('a running Campaign is followed up once, to the Members it messaged who have not ordered since, with the Voucher named and none given', function () {
    $voucher = makeVoucher();
    [$aina, $ben, $chen] = [lapsingMember($this->tenant), lapsingMember($this->tenant), lapsingMember($this->tenant)];
    $first = sendCampaignNow(CampaignGoal::WinBack, campaign: ['offer' => 'voucher', 'voucher_id' => $voucher->id]);
    $campaign = CurrentTenant::run(3, fn () => $first->campaign()->sole());
    takeSentPhones();

    $this->travel(2)->days();
    CurrentTenant::run(3, fn () => PosOrder::factory()->visitOf($aina)->create(['completed_at' => now()->subHour()]));
    $message = [
        'channels' => [MessageChannel::Sms], 'body' => 'Hi {{first_name}}, {{voucher_name}} is still in your Wallet.',
        'text' => 'RM0 Hungry House: Hi {{first_name}}, {{voucher_name}} is still in your Wallet.', 'encoding' => 'ascii',
        'fills' => ['first_name' => (new Fill(FillSource::FirstName, 'there'))->toArray(), 'voucher_name' => (new Fill(FillSource::VoucherName, 'your treat'))->toArray()],
    ];

    $followUp = CurrentTenant::run(3, fn () => app(CampaignLifecycle::class)->followUp($this->user->id, $campaign, FollowUp::NotOrdered, $message));

    $sent = collect(app(FakeSmsGateway::class)->all())->pluck('text', 'phone');
    expect([$followUp->status, $followUp->recipients, $followUp->offer_issue_id])->toBe([BroadcastStatus::Sent, 2, null])
        ->and($sent->keys()->map(fn (int|string $phone): string => (string) $phone)->sort()->values()->all())->toBe(sortedPhonesOf([$ben, $chen]))
        ->and($sent[$ben->phone])->toStartWith("RM0 Hungry House: Hi {$ben->first_name}, RM5 off is still in your Wallet.")
        // No second Voucher.
        ->and(CurrentTenant::run(3, fn () => MemberVoucher::query()->count()))->toBe(3);

    // Once: a second is refused, and so is a repeat of the Campaign's sends.
    expect(fn () => CurrentTenant::run(3, fn () => app(CampaignLifecycle::class)->followUp($this->user->id, $campaign, FollowUp::NotUsed, $message)))
        ->toThrow(CannotSendBroadcast::class, 'A Campaign is followed up once.');
});

test('a Follow Up to those who have not used the Voucher leaves out those who have, and is refused for a Campaign not running or with no Voucher', function () {
    $voucher = makeVoucher();
    [$aina, $ben] = [lapsingMember($this->tenant), lapsingMember($this->tenant)];
    $first = sendCampaignNow(CampaignGoal::WinBack, campaign: ['offer' => 'voucher', 'voucher_id' => $voucher->id]);
    $campaign = CurrentTenant::run(3, fn () => $first->campaign()->sole());
    takeSentPhones();
    CurrentTenant::run(3, fn () => MemberVoucher::query()->where('member_id', $aina->id)->update(['status' => 'used', 'used_at' => now()]));
    $message = ['channels' => [MessageChannel::Sms], 'body' => 'Your voucher ends soon.', 'text' => 'RM0 Hungry House: Your voucher ends soon.', 'encoding' => 'ascii'];

    $followUp = CurrentTenant::run(3, fn () => app(CampaignLifecycle::class)->followUp($this->user->id, $campaign, FollowUp::NotUsed, $message));

    expect($followUp->recipients)->toBe(1)->and(takeSentPhones())->toBe(sortedPhonesOf([$ben]));

    $regular = sendCampaignNow(CampaignGoal::Regulars);
    $noVoucher = CurrentTenant::run(3, fn () => $regular->campaign()->sole());
    $draft = CurrentTenant::run(3, fn () => Campaign::query()->create(['name' => 'Draft', 'goal' => CampaignGoal::WinBack, 'created_by' => $this->user->id]));

    expect(fn () => CurrentTenant::run(3, fn () => app(CampaignLifecycle::class)->followUp($this->user->id, $noVoucher, FollowUp::NotUsed, $message)))
        ->toThrow(CannotSendBroadcast::class, 'The Campaign gives no Voucher to have used.')
        ->and(fn () => CurrentTenant::run(3, fn () => app(CampaignLifecycle::class)->followUp($this->user->id, $draft, FollowUp::NotOrdered, $message)))
        ->toThrow(CannotSendBroadcast::class, 'Only a running Campaign can be followed up.');
});
