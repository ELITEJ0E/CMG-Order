<?php

use App\Broadcasting\Broadcast;
use App\Broadcasting\BroadcastStatus;
use App\Broadcasting\Whatsapp\StarterTemplate;
use App\Broadcasting\Whatsapp\StarterTemplates;
use App\Campaigns\FollowUp;
use App\Campaigns\FollowUpMessage;
use App\Customer\Changes\ChangeLogEntry;
use App\Customer\Messaging\FakeSmsGateway;
use App\Customer\Orders\PosOrder;
use App\Customer\Vouchers\MemberVoucher;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\Cache;
use Tests\Support\WarehouseMarts;

/*
| The Campaign page's own actions (CDP prototype v1.1 `campaign.html`; K6c): Follow Up, once, to the Members the
| Campaign messaged who have not ordered since or not used its Voucher, with its latest send's message; Send Test from a
| scheduled Campaign's First Message; and a self-promote Campaign's Promotion Spend.
*/

beforeEach(function () {
    WarehouseMarts::fresh();
    WarehouseMarts::refresh('2026-10-26');
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    config(['cdp.sms.gateways' => ['fake'], 'cdp.sms.fake.rate' => '8']);
    // 10:00 in Malaysia, outside the default quiet hours.
    $this->travelTo('2026-10-27T02:00:00Z');
});

test('Follow Up offers each choice with its count, and sends once, now, with the message the latest send went out with', function () {
    signInToTenant($this->tenant, ['marketer']);
    $voucher = makeVoucher();
    [$aina, $ben, $chen] = [lapsingMember($this->tenant), lapsingMember($this->tenant), lapsingMember($this->tenant)];
    $this->post('/campaigns/launch', winBackPlan(['voucher_id' => $voucher->id, 'no_app_body' => 'Hi {{first_name}}, come by.']))->assertSessionHasNoErrors();
    $campaign = lastBuilt();
    Cache::forget('fake-sms:messages');

    $this->travel(1)->days();
    signInToTenant($this->tenant, ['marketer']);
    CurrentTenant::run(3, fn () => PosOrder::factory()->visitOf($aina)->create(['completed_at' => now()->subHour()]));
    CurrentTenant::run(3, fn () => MemberVoucher::query()->where('member_id', $ben->id)->update(['status' => 'used', 'used_at' => now()]));

    $this->get("/campaigns/{$campaign->id}")->assertInertia(fn ($page) => $page
        ->where('followUp.since', '2026-10-27T02:00:00+00:00')
        ->where('followUp.notOrdered', 2)
        ->where('followUp.notUsed', 2)
        ->where('followUp.perMember', fn (float|int $sen): bool => $sen > 0)
        ->where('followUp.message.channels', ['sms'])
        ->where('followUp.message.sms', 'Hi {{first_name}}, we miss you. Come back this week!'));

    $this->post("/campaigns/{$campaign->id}/follow-up", ['who' => 'not_used'])
        ->assertRedirect("/campaigns/{$campaign->id}")
        ->assertSessionHas('status', 'Follow-up sending to 2 members.');

    $followUp = CurrentTenant::run(3, fn () => Broadcast::query()->whereNotNull('follow_up')->sole());
    $phones = collect(app(FakeSmsGateway::class)->all())->pluck('phone')->map(fn (int|string $phone): string => (string) $phone)->sort()->values()->all();
    expect($followUp->follow_up)->toBe(FollowUp::NotUsed)
        ->and($followUp->status)->toBe(BroadcastStatus::Sent)
        ->and($followUp->body)->toBe('Hi {{first_name}}, we miss you. Come back this week!')
        ->and($followUp->offer_issue_id)->toBeNull()
        ->and($phones)->toBe(collect([$aina->phone, $chen->phone])->sort()->values()->all())
        ->and(CurrentTenant::run(3, fn () => ChangeLogEntry::query()->where('action', 'campaign.follow_up')->count()))->toBe(1);

    // Once: the page no longer offers it, and a second is refused.
    $this->get("/campaigns/{$campaign->id}")->assertInertia(fn ($page) => $page->where('followUp', null));
    $this->post("/campaigns/{$campaign->id}/follow-up", ['who' => 'not_ordered'])->assertSessionHas('error', 'A Campaign is followed up once.');
});

test('once Meta has approved the Tenant\'s Reminder starter, Follow Up sends it, its SMS the starter\'s text with the send\'s fills', function () {
    signInToTenant($this->tenant, ['marketer']);
    app(StarterTemplates::class)->provide(3);
    $voucher = makeVoucher();
    [$aina, $ben] = [lapsingMember($this->tenant), lapsingMember($this->tenant)];
    $this->post('/campaigns/launch', winBackPlan(['voucher_id' => $voucher->id, 'no_app_body' => 'Hi {{first_name}}, come by.']))->assertSessionHasNoErrors();
    $campaign = lastBuilt();
    $reminder = 'Hi {{first_name}}, a quick reminder: {{voucher_name}} is still in your wallet. Use it before it ends.';

    $this->travel(1)->days();
    signInToTenant($this->tenant, ['marketer']);
    $this->get("/campaigns/{$campaign->id}")->assertInertia(fn ($page) => $page
        ->where('followUp.message.channels', ['sms'])
        ->where('followUp.message.sms', $reminder)
        ->where('followUp.message.starter.name', 'Reminder')
        ->where('followUp.message.starter.content.body', $reminder));

    $this->post("/campaigns/{$campaign->id}/follow-up", ['who' => 'not_ordered'])->assertSessionHas('status', 'Follow-up sending to 2 members.');

    $followUp = CurrentTenant::run(3, fn () => Broadcast::query()->whereNotNull('follow_up')->sole());
    expect($followUp->body)->toBe($reminder)
        ->and($followUp->whatsapp_template_id)->toBeNull()
        ->and($followUp->no_app_body)->toBe('Hi {{first_name}}, come by.')
        ->and(array_keys($followUp->fills))->toEqualCanonicalizing(['first_name', 'voucher_name'])
        ->and($followUp->fills['first_name']['fallback'])->toBe('there');
    expect(FollowUpMessage::starter($campaign))->toBe(StarterTemplate::Reminder)
        ->and(FollowUpMessage::starter($campaign->replicate(['voucher_id'])->fill(['voucher_id' => null])))->toBe(StarterTemplate::MessageOnly);
});

test('Follow Up\'s push says the starter\'s first sentence as its title, and its SMS drops WhatsApp\'s styles', function () {
    expect(FollowUpMessage::push('Hi {{first_name}}, a quick reminder: {{voucher_name}} is still in your wallet. Use it before it ends.'))
        ->toBe(['title' => 'Hi {{first_name}}, a quick reminder: {{voucher_name}} is still in your wallet.', 'body' => 'Use it before it ends.'])
        ->and(FollowUpMessage::push('Come by soon!'))->toBe(['title' => '', 'body' => 'Come by soon!'])
        ->and(FollowUpMessage::sms("*Hi* {{first_name}}, _see_ you ~soon~.  \nBye"))->toBe("Hi {{first_name}}, see you soon.\nBye");
});

test('Follow Up is refused with nobody left, and is not offered for a Campaign with no Voucher to have used', function () {
    signInToTenant($this->tenant, ['marketer']);
    $aina = lapsingMember($this->tenant);
    $this->post('/campaigns/launch', winBackPlan())->assertSessionHasNoErrors();
    $campaign = lastBuilt();
    CurrentTenant::run(3, fn () => PosOrder::factory()->visitOf($aina)->create(['completed_at' => now()->addMinute()]));
    $this->travel(1)->hours();

    $this->get("/campaigns/{$campaign->id}")->assertInertia(fn ($page) => $page->where('followUp.notOrdered', 0)->where('followUp.notUsed', null));
    $this->post("/campaigns/{$campaign->id}/follow-up", ['who' => 'not_ordered'])->assertSessionHas('error', 'Nobody is left to follow up.');
    $this->post("/campaigns/{$campaign->id}/follow-up", ['who' => 'everyone'])->assertSessionHasErrors('who');

    expect(CurrentTenant::run(3, fn () => Broadcast::query()->whereNotNull('follow_up')->count()))->toBe(0);
});

test('a scheduled Campaign\'s page has the Test Phones, and its plan sends a test as the builder\'s does', function () {
    signInToTenant($this->tenant, ['marketer']);
    lapsingMember($this->tenant);
    $phone = testPhone('60123456789', name: 'Aina');
    $this->post('/campaigns/launch', winBackPlan(['when' => 'later', 'send_on' => '2026-10-29', 'send_time' => '11:30']));
    $campaign = lastBuilt();
    $plan = null;

    $this->get("/campaigns/{$campaign->id}")->assertInertia(function ($page) use ($phone, &$plan) {
        $page->where('testPhones.0.id', $phone->id)->where('followUp', null);
        $plan = $page->toArray()['props']['plan'];
    });

    $this->post('/campaigns/build/test', [...$plan, 'test_phones' => [$phone->id], 'test_once' => []])->assertSessionHasNoErrors();

    expect(collect(app(FakeSmsGateway::class)->all())->pluck('phone')->map(fn (int|string $one): string => (string) $one)->all())->toBe(['60123456789']);
});

test('a self-promote Campaign\'s Promotion Spend is set from its page, and logged', function () {
    signInToTenant($this->tenant, ['marketer']);
    $voucher = makeVoucher();
    $this->post('/campaigns/launch', winBackPlan(['name' => 'Sign-up Code Drop', 'goal' => 'sign_ups', 'segment_id' => null, 'channels' => [], 'when' => null,
        'voucher_id' => $voucher->id, 'places' => ['instagram'], 'starts_on' => '2026-10-27', 'ends_on' => '2026-11-27']))->assertSessionHasNoErrors();
    $promo = lastBuilt();
    $this->post('/campaigns/launch', winBackPlan(['when' => 'later', 'send_on' => '2026-10-29', 'send_time' => '11:30']));
    $other = lastBuilt();

    $this->put("/campaigns/{$promo->id}/promotion-spend", ['promotion_spend' => '450'])->assertSessionHas('status', 'Promotion spend saved.');
    $this->get("/campaigns/{$promo->id}")->assertInertia(fn ($page) => $page->where('campaign.promotionSpend', 45000));
    $this->put("/campaigns/{$promo->id}/promotion-spend", ['promotion_spend' => '-5'])->assertSessionHasErrors('promotion_spend');
    $this->put("/campaigns/{$other->id}/promotion-spend", ['promotion_spend' => '10'])->assertSessionHas('error', 'Only a self-promote Campaign has a Promotion Spend.');

    expect(CurrentTenant::run(3, fn () => collect(ChangeLogEntry::query()->where('action', 'campaign.update')->latest('id')->first()?->details)
        ->contains(fn (array $detail): bool => $detail['field'] === 'promotion_spend' && $detail['after'] === '450.00')))->toBeTrue();

    $this->put("/campaigns/{$promo->id}/promotion-spend", ['promotion_spend' => null]);
    expect(lastBuilt()->is($other))->toBeTrue()
        ->and(CurrentTenant::run(3, fn () => $promo->refresh()->promotion_spend))->toBeNull();
});

test('Follow Up and Promotion Spend are for those who manage Campaigns', function () {
    signInToTenant($this->tenant, ['marketer']);
    lapsingMember($this->tenant);
    $this->post('/campaigns/launch', winBackPlan());
    $campaign = lastBuilt();
    signInToTenant($this->tenant, ['analyst']);

    $this->post("/campaigns/{$campaign->id}/follow-up", ['who' => 'not_ordered'])->assertForbidden();
    $this->put("/campaigns/{$campaign->id}/promotion-spend", ['promotion_spend' => '10'])->assertForbidden();
});
