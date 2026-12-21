<?php

use App\Automations\Automation;
use App\Broadcasting\Broadcast;
use App\Campaigns\Campaign;
use App\Customer\Changes\ChangeLogEntry;
use App\Customer\Loyalty\ProgrammeVersion;
use App\Customer\Members\Member;
use App\Customer\Messaging\TestPhone;
use App\Customer\Rewards\Reward;
use App\Customer\Vouchers\Voucher;
use App\Models\Tenant;
use App\Segments\Segment;
use App\Tenancy\CurrentTenant;
use Tests\Support\WarehouseMarts;

/*
| The Change Log's rows (HITL 64) for the staff actions built before group B: one for each change to Vouchers,
| Rewards, Segments, Campaigns and their Broadcasts, Automations, Messaging, the loyalty programme and points, with
| the record (its kind, key and name) and each field's value before and after. A save that changes nothing adds none.
*/

beforeEach(function () {
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    $this->travelTo('2026-10-27T02:00:00Z');
    $this->user = signInToTenant($this->tenant, ['admin']);
});

/**
 * The log's rows, oldest first: [area, action, subject type, subject key, subject name, details by field].
 *
 * @return list<array{0: string, 1: string, 2: string|null, 3: string|null, 4: string|null, 5: array<string, array{0: mixed, 1: mixed}>}>
 */
function changeRows(): array
{
    return CurrentTenant::run(3, fn (): array => ChangeLogEntry::query()->orderBy('id')->get()->map(fn (ChangeLogEntry $entry): array => [
        $entry->area->value,
        $entry->action,
        $entry->subject_type,
        $entry->subject_id,
        $entry->subject_name,
        collect($entry->details)->mapWithKeys(fn (array $detail): array => [$detail['field'] => [$detail['before'], $detail['after']]])->all(),
    ])->all());
}

/**
 * @return array{0: string, 1: string, 2: string|null, 3: string|null, 4: string|null, 5: array<string, array{0: mixed, 1: mixed}>}
 */
function lastChange(): array
{
    $rows = changeRows();

    return end($rows);
}

function loggedTeaTime(array $overrides = []): array
{
    return [
        'name' => 'Tea time', 'description' => null, 'discount_type' => 'amount', 'amount' => 500, 'min_spend' => 3000,
        'valid_from' => '2026-11-01', 'valid_until' => '2026-11-30', 'order_types' => ['pickup'], 'times' => [['starts_at' => '14:00', 'ends_at' => '17:00']], 'not_on_public_holidays' => true,
        'distribution' => 'catalogue',
        ...$overrides,
    ];
}

test('a Voucher\'s draft, its Create, edits and moves are logged with what changed; a save that changes nothing is not', function () {
    $this->post('/vouchers/drafts', loggedTeaTime())->assertSessionHasNoErrors();
    $voucher = CurrentTenant::run(3, fn () => Voucher::query()->sole());

    expect(lastChange())->toEqual(['vouchers', 'voucher.create', 'voucher', (string) $voucher->id, 'Tea time', [
        'name' => [null, 'Tea time'],
        // How Members get it (ADR-049): the catalogue, not Direct to Wallet.
        'distribution' => [null, 'catalogue'],
        'kind' => [null, 'discount'],
        'discount_type' => [null, 'amount'],
        'amount' => [null, 500],
        'min_spend' => [null, 3000],
        'valid_from' => [null, '2026-11-01'],
        'valid_until' => [null, '2026-11-30'],
        'order_types' => [null, ['pickup']],
        'times' => [null, [['starts_at' => '14:00', 'ends_at' => '17:00']]],
        'not_on_public_holidays' => [null, true],
        'validity' => [null, 'fixed'],
        'uses_period' => [null, 'total'],
        'stackable' => [null, false],
        'who_can_use' => [null, 'all'],
    ]]);

    // The same terms saved as a draft again: nothing, the time of day included.
    $this->put("/vouchers/{$voucher->id}/draft", loggedTeaTime())->assertSessionHasNoErrors();
    expect(changeRows())->toHaveCount(1);

    $this->put("/vouchers/{$voucher->id}/draft", loggedTeaTime(['name' => 'Tea break', 'amount' => 700, 'cap_total' => 100]))->assertSessionHasNoErrors();
    expect(lastChange())->toEqual(['vouchers', 'voucher.update', 'voucher', (string) $voucher->id, 'Tea break', [
        'name' => ['Tea time', 'Tea break'],
        'amount' => [500, 700],
        'cap_total' => [null, 100],
    ]]);

    // Create Voucher from the draft: live, as v1.1's Change Log shows Status Draft to Scheduled.
    $this->put("/vouchers/{$voucher->id}", loggedTeaTime(['name' => 'Tea break', 'amount' => 700, 'cap_total' => 100]))->assertSessionHasNoErrors();
    expect(lastChange())->toEqual(['vouchers', 'voucher.update', 'voucher', (string) $voucher->id, 'Tea break', ['status' => ['draft', 'active']]]);

    // Saved again unchanged: nothing.
    $this->put("/vouchers/{$voucher->id}", loggedTeaTime(['name' => 'Tea break', 'amount' => 700, 'cap_total' => 100]))->assertSessionHasNoErrors();
    expect(changeRows())->toHaveCount(3);

    $this->post("/vouchers/{$voucher->id}/pause");
    $this->post("/vouchers/{$voucher->id}/resume");
    $this->post("/vouchers/{$voucher->id}/end");
    // Refused: it has ended.
    $this->post("/vouchers/{$voucher->id}/pause")->assertSessionHasErrors('status');

    expect(array_map(fn (array $row): array => [$row[1], $row[5]], array_slice(changeRows(), 3)))->toBe([
        ['voucher.pause', ['status' => ['active', 'paused']]],
        ['voucher.resume', ['status' => ['paused', 'active']]],
        ['voucher.end', ['status' => ['active', 'ended']]],
    ]);

    $this->post("/vouchers/{$voucher->id}/copy");
    $copy = CurrentTenant::run(3, fn () => Voucher::query()->latest('id')->first());
    expect(lastChange())->toBe(['vouchers', 'voucher.copy', 'voucher', (string) $copy->id, 'Tea break (copy)', ['copy_of' => [null, 'Tea break']]]);
});

test('Voucher settings log the settings that changed, and a test send the accounts it went to', function () {
    $this->put('/vouchers/settings', ['with_promotions' => true, 'points_on_cash_vouchers' => false, 'alert_emails' => ['ops@hungryhouse.my']])->assertSessionHasNoErrors();
    $this->put('/vouchers/settings', ['with_promotions' => true, 'points_on_cash_vouchers' => false, 'alert_emails' => ['ops@hungryhouse.my']])->assertSessionHasNoErrors();

    expect(changeRows())->toBe([['vouchers', 'voucher_settings.update', 'voucher_settings', null, null, [
        'with_promotions' => [false, true],
        'alert_emails' => [[], ['ops@hungryhouse.my']],
    ]]]);

    $voucher = makeVoucher(['status' => 'active']);
    $member = Member::factory()->for($this->tenant)->create();
    $phone = testPhone($member->phone);
    $this->post("/vouchers/{$voucher->id}/test", ['phones' => [$phone->id]])->assertSessionHasNoErrors();

    expect(lastChange())->toBe(['vouchers', 'voucher.test', 'voucher', (string) $voucher->id, 'RM5 off', ['accounts' => [null, 1]]]);
});

test('a Reward\'s create and edit are logged, taking it off sale included', function () {
    $voucher = makeVoucher(['status' => 'active']);

    $this->post('/rewards', ['voucher_id' => $voucher->id, 'points' => 150, 'active' => true])->assertSessionHasNoErrors();
    $reward = CurrentTenant::run(3, fn () => Reward::query()->sole());
    expect(lastChange())->toBe(['rewards', 'reward.create', 'reward', (string) $reward->id, 'RM5 off', [
        'voucher_id' => [null, $voucher->id],
        'name' => [null, 'RM5 off'],
        'points' => [null, 150],
        'active' => [null, true],
    ]]);

    $this->put("/rewards/{$reward->id}", ['points' => 200, 'active' => false])->assertSessionHasNoErrors();
    expect(lastChange())->toBe(['rewards', 'reward.update', 'reward', (string) $reward->id, 'RM5 off', [
        'points' => [150, 200],
        'active' => [true, false],
    ]]);
});

test('a Segment\'s create, edit, archive, restore and duplicate are logged, with its rules and version', function () {
    $lapsing = ['all' => [['fact' => 'lifecycle_stage', 'operator' => 'in', 'value' => ['lapsing']]]];
    // Kept as the builder saves them: each list sorted.
    $atRisk = ['all' => [['fact' => 'lifecycle_stage', 'operator' => 'in', 'value' => ['at_risk', 'lapsing']]]];

    $this->post('/segments', ['name' => 'Slipping', 'description' => null, 'rules' => $lapsing])->assertSessionHasNoErrors();
    $segment = CurrentTenant::run(3, fn () => Segment::query()->whereNull('prebuilt_key')->sole());
    expect(lastChange())->toEqual(['segments', 'segment.create', 'segment', (string) $segment->id, 'Slipping', [
        'name' => [null, 'Slipping'],
        'rules' => [null, $lapsing],
        'version' => [null, 1],
    ]]);

    // The same again: nothing. A rename alone keeps the version.
    $this->put("/segments/{$segment->id}", ['name' => 'Slipping', 'description' => null, 'rules' => $lapsing])->assertSessionHasNoErrors();
    expect(changeRows())->toHaveCount(1);
    $this->put("/segments/{$segment->id}", ['name' => 'Regulars slipping', 'description' => 'Worth a nudge.', 'rules' => $lapsing])->assertSessionHasNoErrors();
    expect(lastChange())->toBe(['segments', 'segment.update', 'segment', (string) $segment->id, 'Regulars slipping', [
        'name' => ['Slipping', 'Regulars slipping'],
        'description' => [null, 'Worth a nudge.'],
    ]]);

    $this->put("/segments/{$segment->id}", ['name' => 'Regulars slipping', 'description' => 'Worth a nudge.', 'rules' => $atRisk])->assertSessionHasNoErrors();
    expect(lastChange()[5])->toEqual(['rules' => [$lapsing, $atRisk], 'version' => [1, 2]]);

    $this->post("/segments/{$segment->id}/archive");
    $this->post("/segments/{$segment->id}/archive");
    $this->post("/segments/{$segment->id}/restore");
    expect(array_map(fn (array $row): array => [$row[1], $row[5]], array_slice(changeRows(), -2)))->toBe([
        ['segment.archive', ['status' => ['active', 'archived']]],
        ['segment.restore', ['status' => ['archived', 'active']]],
    ]);

    // Duplicate saves nothing until the copy's Save, which names the Segment it copied.
    $before = count(changeRows());
    $this->get("/segments/create?copy={$segment->id}")->assertOk();
    expect(changeRows())->toHaveCount($before);
    $this->post('/segments', ['name' => 'Copy of Regulars slipping', 'description' => 'Worth a nudge.', 'rules' => $atRisk, 'copy_of' => $segment->id])->assertSessionHasNoErrors();
    $copy = CurrentTenant::run(3, fn () => Segment::query()->latest('id')->first());
    expect(lastChange())->toEqual(['segments', 'segment.duplicate', 'segment', (string) $copy->id, 'Copy of Regulars slipping', [
        'copy_of' => [null, 'Regulars slipping'],
        'name' => [null, 'Copy of Regulars slipping'],
        'description' => [null, 'Worth a nudge.'],
        'rules' => [null, $atRisk],
        'version' => [null, 1],
    ]]);
});

test('a Campaign and its sends are logged under the Campaign, each send by its ID, its channels in order', function () {
    WarehouseMarts::fresh();
    WarehouseMarts::refresh('2026-10-26');
    $segment = lapsingSegment();

    $this->post('/campaigns/launch', winBackPlan(['channels' => ['push', 'sms'], 'push_title' => 'We miss you', 'push_body' => 'Come back this week!', 'when' => 'later', 'send_on' => '2026-10-28', 'send_time' => '10:00']))
        ->assertSessionHasNoErrors();
    $campaign = CurrentTenant::run(3, fn () => Campaign::query()->sole());
    $broadcast = CurrentTenant::run(3, fn () => Broadcast::query()->sole());

    [$created, $scheduled] = changeRows();
    expect(array_slice($created, 0, 5))->toBe(['campaigns', 'campaign.create', 'campaign', (string) $campaign->id, 'Win Back Lapsing Members'])
        ->and($created[5]['name'])->toBe([null, 'Win Back Lapsing Members'])
        ->and(array_slice($scheduled, 0, 5))->toBe(['campaigns', 'broadcast.schedule', 'campaign', (string) $campaign->id, 'Win Back Lapsing Members'])
        ->and(collect($scheduled[5])->only(['broadcast', 'segment_id', 'channel', 'send_at'])->all())->toBe([
            'broadcast' => [null, $broadcast->id],
            'segment_id' => [null, $segment->id],
            // The channels as a set in order (ADR-046); rows from before K10 may say `push_or_sms`.
            'channel' => [null, 'push,sms'],
            'send_at' => [null, '2026-10-28T02:00:00+00:00'],
        ]);

    $this->post("/campaigns/{$campaign->id}/cancel")->assertSessionHas('toast');
    expect(lastChange()[1])->toBe('campaign.cancel');
});

test('an Automation\'s pause and resume are logged under Campaigns', function () {
    // As the builder will save it (K8b).
    $automation = CurrentTenant::run(3, fn () => Automation::query()->create([
        'name' => 'Welcome', 'trigger' => 'welcome', 'timing' => 'right_away', 'created_by' => $this->user->id, 'active_since' => now(),
    ]));

    $this->post("/automations/{$automation->id}/pause");
    $this->post("/automations/{$automation->id}/pause");
    $this->post("/automations/{$automation->id}/resume");
    expect(array_map(fn (array $row): array => [$row[1], $row[5]], changeRows()))->toBe([
        ['automation.pause', ['status' => ['active', 'paused']]],
        ['automation.resume', ['status' => ['paused', 'active']]],
    ]);
});

test('Messaging settings and Test Phones are logged under Messaging; a Test Phone by its name or last digits', function () {
    $this->put('/messaging/rules', ['quiet_from' => '21:00', 'quiet_until' => '09:00', 'cap_messages' => 2, 'channel_order' => 'cost'])->assertSessionHasNoErrors();
    $this->put('/messaging/rules', ['quiet_from' => '21:00', 'quiet_until' => '09:00', 'cap_messages' => 2, 'channel_order' => 'cost'])->assertSessionHasNoErrors();
    expect(changeRows())->toBe([['messaging', 'messaging_settings.update', 'messaging_settings', null, null, ['cap_messages' => [3, 2], 'channel_order' => [['whatsapp', 'sms', 'push'], ['push', 'whatsapp', 'sms']]]]]);

    $this->post('/messaging/test-phones', ['phone' => '012-345 6789'])->assertSessionHasNoErrors();
    $this->post('/messaging/test-phones', ['phone' => '+60 13-222 3333', 'name' => 'Aina'])->assertSessionHasNoErrors();
    [$mine, $aina] = CurrentTenant::run(3, fn () => TestPhone::query()->orderBy('id')->get()->all());
    $this->patch("/messaging/test-phones/{$aina->id}", ['preselected' => false]);
    $this->patch("/messaging/test-phones/{$aina->id}", ['preselected' => false]);
    $this->delete("/messaging/test-phones/{$mine->id}");
    $this->delete("/messaging/test-phones/{$mine->id}");
    expect(array_slice(changeRows(), 1))->toBe([
        ['messaging', 'test_phone.add', 'test_phone', (string) $mine->id, '••• 6789', ['test_phone' => [false, true]]],
        ['messaging', 'test_phone.add', 'test_phone', (string) $aina->id, 'Aina', ['test_phone' => [false, true]]],
        ['messaging', 'test_phone.preselect', 'test_phone', (string) $aina->id, 'Aina', ['preselected' => [true, false]]],
        ['messaging', 'test_phone.remove', 'test_phone', (string) $mine->id, '••• 6789', ['test_phone' => [true, false]]],
    ]);
});

test('each loyalty programme version logs the settings it changed and the day it took effect', function () {
    fakeGeniePos();
    $form = fn (array $changes = []): array => [...ProgrammeVersion::DEFAULTS, 'enabled' => true, ...$changes];

    $this->put('/loyalty', $form())->assertSessionHasNoErrors();
    $this->put('/loyalty', $form(['points_per_ringgit' => '1.5', 'expiry_months' => null]))->assertSessionHasNoErrors();
    $this->put('/loyalty', $form(['points_per_ringgit' => '1.50', 'expiry_months' => null]))->assertSessionHasNoErrors();

    expect(changeRows())->toBe([
        ['loyalty', 'loyalty.save', 'loyalty_programme', '1', null, ['enabled' => [false, true]]],
        ['loyalty', 'loyalty.save', 'loyalty_programme', '2', null, ['points_per_ringgit' => ['1.00', '1.50'], 'expiry_months' => [12, null]]],
    ])->and(CurrentTenant::run(3, fn () => ChangeLogEntry::query()->pluck('applies_from')->map->toDateString()->all()))->toBe(['2026-10-27', '2026-10-27']);
});

test('a points adjustment logs the points, the reason and the balance before and after, by Member ID', function () {
    fakeGeniePos();
    enableLoyalty();
    $member = Member::factory()->for($this->tenant)->create()->refresh();

    $this->post("/members/{$member->id}/points", ['points' => 25, 'note' => 'Service recovery'])->assertSessionHasNoErrors();
    $this->post("/members/{$member->id}/points", ['points' => -10, 'note' => 'Duplicate points reversed'])->assertSessionHasNoErrors();

    expect(changeRows())->toBe([
        ['points', 'points.adjust', 'member', $member->id, $member->code, ['points' => [null, 25], 'reason' => [null, 'Service recovery'], 'balance' => [0, 25]]],
        ['points', 'points.adjust', 'member', $member->id, $member->code, ['points' => [null, -10], 'reason' => [null, 'Duplicate points reversed'], 'balance' => [25, 15]]],
    ]);
});
