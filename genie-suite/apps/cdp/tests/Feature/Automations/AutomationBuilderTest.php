<?php

use App\Automations\Automation;
use App\Automations\AutomationTiming;
use App\Automations\AutomationTrigger;
use App\Automations\Builder\AutomationPlan;
use App\Campaigns\Builder\PlanMessage;
use App\Customer\Changes\ChangeLogEntry;
use App\Messaging\MessageChannel;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Illuminate\Support\Str;
use Tests\Support\WarehouseMarts;

/*
| The builder's automation mode (CDP prototype v1.1 `campaign-builder.html` with `auto`, K8b): New Automation on a
| trigger none has yet, turned on once nothing is missing; Edit, the Automation as it was saved, its trigger locked,
| saving its changes; and Make It Automatic from a Win Back Campaign, the Lapsed member Automation with its message.
| Reach and Cost answers with what the plan still needs.
*/

beforeEach(function () {
    WarehouseMarts::fresh();
    WarehouseMarts::refresh('2026-10-26');
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    config(['cdp.sms.gateways' => ['fake'], 'cdp.sms.fake.rate' => '8']);
    // 10:00 in Malaysia, outside the default quiet hours.
    $this->travelTo('2026-10-27T02:00:00Z');
    lapsingMember($this->tenant);
    $this->user = signInToTenant($this->tenant, ['marketer']);
});

/**
 * A Lapsed member Automation by SMS, 3 days on at 10:00am, as the builder posts it.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function lapsedPlan(array $overrides = []): array
{
    return [
        'name' => 'We Miss You',
        'trigger' => 'lapsed',
        'timing' => 'days_after',
        'timing_value' => 3,
        'send_set' => true,
        'send_at' => '10:00',
        'outlets' => null,
        'voucher_id' => null,
        'channels' => ['sms'],
        'whatsapp_template_id' => null,
        'fills' => ['first_name' => ['source' => 'first_name', 'fallback' => 'there']],
        'sms_body' => 'Hi {{first_name}}, we miss you. Come back this week!',
        'sms_own' => true,
        'no_app_body' => null,
        'push_title' => null,
        'push_body' => null,
        'push_own' => false,
        'step' => 4,
        ...$overrides,
    ];
}

/**
 * An Automation set up already on the trigger, on its first timing, with no message.
 */
function setUpAutomation(string $trigger, ?string $name = null): Automation
{
    $trigger = AutomationTrigger::from($trigger);
    $timing = $trigger->timings()[0];

    return CurrentTenant::run(3, fn () => Automation::query()->create([
        'name' => $name ?? Str::headline($trigger->value),
        'trigger' => $trigger,
        'timing' => $timing,
        'timing_value' => match ($timing) {
            AutomationTiming::DaysAfter => 1,
            AutomationTiming::DaysBefore => 7,
            AutomationTiming::Within => 10,
            default => null,
        },
        'created_by' => test()->user->id,
        'active_since' => now(),
    ]));
}

/** The Automation the builder last turned on. */
function lastAutomation(): Automation
{
    return CurrentTenant::run(3, fn () => Automation::query()->latest('id')->firstOrFail());
}

/**
 * The Change Log's details of the Automation's last change of this kind, by field.
 *
 * @return array<string, array{before: mixed, after: mixed}>
 */
function automationChanges(string $action): array
{
    $details = CurrentTenant::run(3, fn () => ChangeLogEntry::query()->where('action', $action)->latest('id')->first()?->details) ?? [];

    return collect($details)->mapWithKeys(fn (array $detail): array => [$detail['field'] => ['before' => $detail['before'], 'after' => $detail['after']]])->all();
}

test('New Automation offers the triggers with none yet, in the prototype\'s order, and `?trigger=` picks one of them', function () {
    setUpAutomation('welcome');

    $this->get('/automations/build')->assertInertia(fn ($page) => $page->component('Automations/Builder')
        ->where('editing', null)
        ->where('from', null)
        ->where('plan.trigger', null)
        ->where('triggers', ['profile_completed', 'first_order', 'birthday', 'points_expiring', 'near_tier', 'tier_up', 'lapsed'])
        ->where('rates.sms', 8)
        ->has('vouchers')
        ->has('templates'));

    $this->get('/automations/build?trigger=birthday')->assertInertia(fn ($page) => $page->where('plan.trigger', 'birthday'));

    // A trigger set up already, or none, is not picked.
    $this->get('/automations/build?trigger=welcome')->assertInertia(fn ($page) => $page->where('plan.trigger', null));
    $this->get('/automations/build?trigger=nonsense')->assertInertia(fn ($page) => $page->where('plan.trigger', null));
});

test('a plan\'s fills reach the page as an object even when there are none, so the blanks the builder fills in are posted, and come back as they went', function () {
    expect(json_encode(PlanMessage::fromArray([])->toArray()))->toContain('"fills":{}')
        ->and(json_encode(AutomationPlan::fromArray([])->toArray()))->toContain('"fills":{}');

    $filled = PlanMessage::fromArray(['fills' => ['first_name' => ['source' => 'first_name', 'fallback' => 'there']]]);

    expect(json_encode($filled->toArray()))->toContain('"fills":{"first_name":{"source":"first_name","fallback":"there"}}')
        ->and(PlanMessage::fromArray($filled->toArray())->fills)->toEqual($filled->fills);
});

test('Turn On Automation sets it up on, with its plan kept and the Change Log told', function () {
    $this->post('/automations', lapsedPlan())
        ->assertSessionHasNoErrors()
        ->assertRedirect('/automations/'.lastAutomation()->id)
        ->assertSessionHas('toast', fn (array $toast) => $toast['message'] === 'We Miss You is on. It sends 3 days after they become Lapsing, at 10am.');

    $automation = lastAutomation();
    expect($automation->trigger)->toBe(AutomationTrigger::Lapsed)
        ->and($automation->timing)->toBe(AutomationTiming::DaysAfter)
        ->and($automation->timing_value)->toBe(3)
        ->and($automation->send_at)->toBe('10:00')
        ->and($automation->isActive())->toBeTrue()
        ->and($automation->channels?->all())->toBe([MessageChannel::Sms])
        ->and($automation->body)->toBe('Hi {{first_name}}, we miss you. Come back this week!')
        ->and($automation->text)->toStartWith('RM0 Hungry House: Hi {{first_name}}, we miss you.')
        ->and($automation->plan['step'])->toBe(4)
        ->and(automationChanges('automation.create'))->toHaveKeys(['name', 'trigger', 'timing', 'timing_value', 'send_at', 'channel', 'body']);

    // Same Time as the Trigger keeps no time, even one the plan had picked before.
    $this->post('/automations', lapsedPlan(['trigger' => 'welcome', 'name' => 'Welcome', 'timing' => 'right_away', 'timing_value' => null, 'send_set' => false]))
        ->assertSessionHas('toast', fn (array $toast) => $toast['message'] === 'Welcome is on. It sends right away.');
    expect(lastAutomation()->send_at)->toBeNull();
});

test('what is missing is said by the field that needs it, and Reach and Cost answers with it', function () {
    setUpAutomation('welcome', 'Hello There');

    $this->post('/automations', lapsedPlan(['trigger' => null]))->assertSessionHasErrors(['trigger' => 'Choose what starts it.']);
    $this->post('/automations', lapsedPlan(['trigger' => 'welcome']))->assertSessionHasErrors(['trigger' => 'Hello There already runs on this trigger. Edit it instead.']);
    $this->post('/automations', lapsedPlan(['name' => '  ']))->assertSessionHasErrors(['name' => 'Add an automation name.']);
    $this->post('/automations', lapsedPlan(['timing' => 'days_before']))->assertSessionHasErrors(['timing' => 'Choose when it sends.']);
    $this->post('/automations', lapsedPlan(['timing_value' => 61]))->assertSessionHasErrors(['timing_value' => 'Enter a number from 1 to 60.']);
    $this->post('/automations', lapsedPlan(['send_at' => '21:00']))->assertSessionHasErrors(['send_at' => 'Choose a time.']);
    $this->post('/automations', lapsedPlan(['send_at' => '10:15']))->assertSessionHasErrors(['send_at' => 'Choose a time.']);
    $this->post('/automations', lapsedPlan(['outlets' => []]))->assertSessionHasErrors(['outlets' => 'Choose at least one outlet, or switch to All Outlets.']);
    $this->post('/automations', lapsedPlan(['channels' => []]))->assertSessionHasErrors(['channels' => 'Choose how members get it.']);
    $this->post('/automations', lapsedPlan(['send_at' => 'later']))->assertSessionHasErrors('send_at');
    expect(CurrentTenant::run(3, fn () => Automation::query()->count()))->toBe(1);

    // Reach and Cost reads the plan as it is, whole or not.
    $this->postJson('/automations/reach', lapsedPlan(['name' => '']))
        ->assertOk()
        ->assertJsonPath('problems', ['name' => 'Add an automation name.'])
        ->assertJsonStructure(['reach' => ['members', 'will', 'cost', 'by'], 'problems']);
    $this->postJson('/automations/reach', lapsedPlan(['trigger' => null]))
        ->assertOk()
        ->assertJsonPath('reach', null)
        ->assertJsonPath('problems', ['trigger' => 'Choose what starts it.']);
});

test('a Voucher needs the mobile app', function () {
    $voucher = makeVoucher();
    signInToTenant($this->tenant, ['marketer'], ['cdp']);

    $this->post('/automations', lapsedPlan(['voucher_id' => $voucher->id, 'no_app_body' => 'Hi {{first_name}}, come by this week.']))
        ->assertSessionHasErrors(['voucher_id' => 'Vouchers need the mobile app, which your organisation does not have.']);
});

test('Edit opens the Automation as it was saved, at Review; Save Changes keeps its trigger and on or off, and tells the Change Log', function () {
    $this->post('/automations', lapsedPlan(['step' => 2]));
    $automation = lastAutomation();

    $this->get("/automations/{$automation->id}/build")->assertInertia(fn ($page) => $page->component('Automations/Builder')
        ->where('editing.id', $automation->id)
        ->where('editing.name', 'We Miss You')
        ->where('editing.active', true)
        ->where('editing.plan.sms_body', 'Hi {{first_name}}, we miss you. Come back this week!')
        ->where('editing.plan.send_at', '10:00')
        ->where('plan.trigger', 'lapsed')
        ->where('plan.timing_value', 3)
        ->where('triggers', [])
        ->where('from', null));

    $this->put("/automations/{$automation->id}", lapsedPlan(['trigger' => 'welcome']))
        ->assertSessionHasErrors(['trigger' => 'An automation keeps its trigger. To use another, set up a new automation.']);

    $this->put("/automations/{$automation->id}", lapsedPlan(['name' => 'Come Back Soon', 'timing_value' => 5, 'send_set' => false]))
        ->assertSessionHasNoErrors()
        ->assertRedirect("/automations/{$automation->id}")
        ->assertSessionHas('toast', fn (array $toast) => $toast['message'] === 'Changes saved. They apply to the next member it sends to.');

    $saved = lastAutomation();
    expect([$saved->id, $saved->name, $saved->timing_value, $saved->send_at, $saved->isActive()])->toBe([$automation->id, 'Come Back Soon', 5, null, true])
        ->and(automationChanges('automation.update'))->toBe([
            'name' => ['before' => 'We Miss You', 'after' => 'Come Back Soon'],
            'timing_value' => ['before' => 3, 'after' => 5],
            'send_at' => ['before' => '10:00', 'after' => null],
        ]);

    // One switched off stays off.
    $this->post("/automations/{$automation->id}/pause");
    $this->put("/automations/{$automation->id}", lapsedPlan(['name' => 'Back Soon']))
        ->assertSessionHas('toast', fn (array $toast) => $toast['message'] === 'Changes saved. It stays off until you turn it on.');
    expect(lastAutomation()->isActive())->toBeFalse();
});

test('Make It Automatic opens the Lapsed member Automation at Review with a Win Back Campaign\'s voucher and message', function () {
    $voucher = makeVoucher();
    $this->post('/campaigns/launch', winBackPlan(['voucher_id' => $voucher->id, 'no_app_body' => 'Hi {{first_name}}, come by this week.']))->assertSessionHasNoErrors();
    $campaign = lastBuilt();

    $this->get("/campaigns/{$campaign->id}")->assertInertia(fn ($page) => $page->where('makeAutomatic', ['automation' => null]));

    // None set up yet: a new one, on Lapsed, with the Campaign's message to lay over it.
    $this->get("/automations/build?from={$campaign->id}")->assertInertia(fn ($page) => $page->component('Automations/Builder')
        ->where('editing', null)
        ->where('plan.trigger', 'lapsed')
        ->where('from.id', $campaign->id)
        ->where('from.message.voucher_id', $voucher->id)
        ->where('from.message.channels', ['sms'])
        ->where('from.message.sms_body', 'Hi {{first_name}}, we miss you. Come back this week!')
        ->where('from.message.sms_own', true)
        ->where('vouchers', fn ($vouchers) => collect($vouchers)->contains('id', $voucher->id)));

    // One set up already: it, at Review, to change.
    $this->post('/automations', lapsedPlan());
    $lapsed = lastAutomation();
    $this->post("/automations/{$lapsed->id}/pause");

    $this->get("/campaigns/{$campaign->id}")->assertInertia(fn ($page) => $page->where('makeAutomatic', ['automation' => ['id' => $lapsed->id, 'name' => 'We Miss You', 'on' => false]]));
    $this->get("/automations/build?from={$campaign->id}")->assertRedirect("/automations/{$lapsed->id}/build?from={$campaign->id}");
    $this->get("/automations/{$lapsed->id}/build?from={$campaign->id}")->assertInertia(fn ($page) => $page
        ->where('editing.id', $lapsed->id)
        ->where('editing.active', false)
        ->where('from.message.voucher_id', $voucher->id));

    // Only a Win Back Campaign is made automatic.
    $this->post('/campaigns/launch', winBackPlan(['goal' => 'regulars', 'name' => 'Regulars']));
    $regulars = lastBuilt();
    $this->get("/campaigns/{$regulars->id}")->assertInertia(fn ($page) => $page->where('makeAutomatic', null));
    $this->get("/automations/build?from={$regulars->id}")->assertRedirect('/automations');
    $this->get("/automations/{$lapsed->id}/build?from={$regulars->id}")->assertInertia(fn ($page) => $page->where('from', null));
});

test('All Automations offers Add Automation until every trigger has one', function () {
    $this->get('/automations')->assertInertia(fn ($page) => $page->where('can.add', true));

    foreach (AutomationTrigger::cases() as $trigger) {
        setUpAutomation($trigger->value);
    }

    $this->get('/automations')->assertInertia(fn ($page) => $page->where('can.add', false));
    $this->get('/automations/build')->assertInertia(fn ($page) => $page->where('triggers', []));
});

test('the builder is for those who manage Campaigns', function () {
    $this->post('/automations', lapsedPlan());
    $automation = lastAutomation();
    signInToTenant($this->tenant, ['analyst']);

    $this->get('/automations/build')->assertForbidden();
    $this->get("/automations/{$automation->id}/build")->assertForbidden();
    $this->post('/automations', lapsedPlan(['trigger' => 'welcome']))->assertForbidden();
    $this->put("/automations/{$automation->id}", lapsedPlan())->assertForbidden();
    $this->postJson('/automations/reach', lapsedPlan())->assertForbidden();
    $this->get('/automations')->assertInertia(fn ($page) => $page->where('can.add', false));
});

test('an Automation of another Tenant is not found', function () {
    $other = Tenant::factory()->create(['id' => 4, 'name' => 'Kopi Corner']);
    $theirs = CurrentTenant::run(4, fn () => Automation::query()->create([
        'name' => 'Theirs', 'trigger' => 'lapsed', 'timing' => 'right_away', 'active_since' => now(), 'created_by' => $this->user->id,
    ]));

    expect($other->id)->toBe(4);
    $this->get("/automations/{$theirs->id}/build")->assertNotFound();
    $this->put("/automations/{$theirs->id}", lapsedPlan())->assertNotFound();
});
