<?php

use App\Broadcasting\BroadcastStatus;
use App\Campaigns\Campaign;
use App\Customer\Content\Content;
use App\Customer\Loyalty\ProgrammeVersion;
use App\Customer\Members\Imports\ImportKind;
use App\Customer\Members\Imports\ImportStatus;
use App\Customer\Members\Imports\MemberImport;
use App\Customer\Messaging\MessagingRules;
use App\Customer\Messaging\MessagingSettings;
use App\Customer\Referrals\Referrals;
use App\Customer\Referrals\ReferralTerms;
use App\Home\SetupTick;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;

/*
| The Setup Guide (CDP hi-fi v1.0 `setup.html`, `shell.js` `CDP_SETUP`; HITL 3 group A, A5): the built steps, each
| done from the records staff leave or marked done by hand, shared by the Tenant's staff who may take them all.
*/

beforeEach(function () {
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
});

/** The steps' keys with their state, as the top bar reads them. */
function setupState(): array
{
    return collect(test()->get('/')->inertiaProps()['setup'])
        ->mapWithKeys(fn (array $step): array => [$step['key'] => ($step['locked'] ? 'locked' : ($step['ticked'] ? 'ticked' : ($step['done'] ? 'done' : 'open')))])
        ->all();
}

test('the steps are those built, in order and by group, each opening where it is done', function () {
    signInToTenant($this->tenant, ['marketer']);

    $this->get('/setup')->assertOk()->assertInertia(fn ($page) => $page->component('Setup')->where('setup', [
        ['key' => 'loyalty', 'group' => 'foundation', 'href' => '/loyalty/edit/points', 'done' => false, 'ticked' => false, 'locked' => false],
        ['key' => 'tiers', 'group' => 'foundation', 'href' => '/loyalty/edit/tiers', 'done' => false, 'ticked' => false, 'locked' => false],
        ['key' => 'messaging', 'group' => 'channels', 'href' => '/messaging/rules', 'done' => false, 'ticked' => false, 'locked' => false],
        ['key' => 'referral', 'group' => 'channels', 'href' => '/referrals/rules', 'done' => false, 'ticked' => false, 'locked' => false],
        ['key' => 'content', 'group' => 'channels', 'href' => '/content/create', 'done' => false, 'ticked' => false, 'locked' => false],
        ['key' => 'voucher', 'group' => 'launch', 'href' => '/vouchers/create', 'done' => false, 'ticked' => false, 'locked' => false],
        ['key' => 'campaign', 'group' => 'launch', 'href' => '/campaigns/create', 'done' => false, 'ticked' => false, 'locked' => true],
    ]));
});

test('each step is done from what staff saved: the programme\'s rules, its tiers, the Messaging Rules, the Referral Rules, a banner or pop-up, a Voucher, a sent Campaign', function () {
    $user = signInToTenant($this->tenant, ['admin']);

    // Turning loyalty on with the starting tiers sets the rules, not the tiers.
    enableLoyalty();
    expect(setupState())->toBe(['import' => 'open', 'loyalty' => 'done', 'tiers' => 'open', 'messaging' => 'open', 'referral' => 'open', 'content' => 'open', 'voucher' => 'open', 'campaign' => 'locked']);

    $tiers = ProgrammeVersion::DEFAULTS['tiers'];
    $tiers[1]['from_points'] = 600;
    enableLoyalty(['tiers' => $tiers]);
    CurrentTenant::run(3, fn () => app(MessagingSettings::class)->save(new MessagingRules('22:00', '09:00', 2, 7), $user->id));
    makeVoucher(['status' => 'draft']);
    // Saving the Referral Rules, even off, is the choice made.
    CurrentTenant::run(3, fn () => app(Referrals::class)->save(ReferralTerms::defaults(), $user->id));
    // A banner or pop-up, a hidden one too (D6).
    CurrentTenant::run(3, fn () => app(Content::class)->create(contentDraft(['shown' => false]), $user->id));
    expect(setupState())->toBe(['import' => 'open', 'loyalty' => 'done', 'tiers' => 'done', 'messaging' => 'done', 'referral' => 'done', 'content' => 'done', 'voucher' => 'done', 'campaign' => 'open']);

    // A scheduled send is not a sent Campaign; one going out is.
    $campaign = CurrentTenant::run(3, fn () => Campaign::query()->create(['name' => 'Welcome', 'created_by' => $user->id]));
    $broadcast = CurrentTenant::run(3, fn () => $campaign->broadcasts()->create(['send_at' => now()->addDay(), 'status' => BroadcastStatus::Scheduled, 'scheduled_by' => $user->id]));
    expect(setupState()['campaign'])->toBe('open');

    CurrentTenant::run(3, fn () => $broadcast->forceFill(['status' => BroadcastStatus::Sent])->saveQuietly());
    expect(setupState()['campaign'])->toBe('done');
});

test('staff mark a step done by hand and unmark it, for the whole Tenant; a locked step or one done from the records does not change', function () {
    signInToTenant($this->tenant, ['admin']);
    enableLoyalty();

    $this->post('/setup/messaging')->assertRedirect();
    $this->post('/setup/loyalty')->assertRedirect();
    $this->post('/setup/campaign')->assertStatus(422);

    // A teammate sees the same.
    signInToTenant($this->tenant, ['marketer']);
    expect(setupState())->toBe(['loyalty' => 'done', 'tiers' => 'open', 'messaging' => 'ticked', 'referral' => 'open', 'content' => 'open', 'voucher' => 'open', 'campaign' => 'locked']);

    $this->post('/setup/messaging');
    expect(setupState()['messaging'])->toBe('open')
        ->and(CurrentTenant::run(3, fn () => SetupTick::query()->count()))->toBe(0);
});

test('Skip all marks every step left, the locked one too', function () {
    signInToTenant($this->tenant, ['admin']);
    enableLoyalty();

    $this->post('/setup/skip')->assertRedirect();

    expect(setupState())->toBe(['import' => 'ticked', 'loyalty' => 'done', 'tiers' => 'ticked', 'messaging' => 'ticked', 'referral' => 'ticked', 'content' => 'ticked', 'voucher' => 'ticked', 'campaign' => 'ticked']);
});

test('without the Mobile App there is no Voucher or referrals step, and the first Campaign waits for nothing', function () {
    signInToTenant($this->tenant, ['admin'], ['cdp']);

    // Every Tenant has the Mini Program's pop-up (D6).
    expect(setupState())->toBe(['import' => 'open', 'loyalty' => 'open', 'tiers' => 'open', 'messaging' => 'open', 'content' => 'open', 'campaign' => 'open']);
    $this->post('/setup/voucher')->assertStatus(422);
    $this->post('/setup/referral')->assertStatus(422);
});

test('the guide is for staff who may take every step', function () {
    signInToTenant($this->tenant, ['analyst']);
    $this->get('/')->assertInertia(fn ($page) => $page->where('setup', null));
    $this->get('/setup')->assertForbidden();
    $this->post('/setup/skip')->assertForbidden();

    signInToTenant($this->tenant, ['support']);
    $this->get('/setup')->assertForbidden();
});

test('Import your members is an admin\'s step, done once an import of Members has finished', function () {
    signInToTenant($this->tenant, ['marketer']);
    expect(setupState())->not->toHaveKey('import');

    $user = signInToTenant($this->tenant, ['admin']);
    expect(setupState()['import'])->toBe('open');

    $import = CurrentTenant::run(3, fn (): MemberImport => MemberImport::query()->forceCreate([
        'user_id' => $user->id, 'kind' => ImportKind::Profiles, 'file_name' => 'old.csv', 'status' => ImportStatus::Refused,
        'header' => ['mobile'], 'sample' => ['0123456789'], 'rows' => 1,
    ]));
    expect(setupState()['import'])->toBe('open');

    CurrentTenant::run(3, fn () => $import->forceFill(['status' => ImportStatus::Done])->save());
    expect(setupState()['import'])->toBe('done');
});
