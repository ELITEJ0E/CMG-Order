<?php

use App\Automations\AutomationRun;
use App\Automations\DeliverAutomationRun;
use App\Broadcasting\Broadcast;
use App\Customer\Changes\ChangeLogEntry;
use App\Customer\Messaging\FakeSmsGateway;
use App\Customer\Messaging\SkipReason;
use App\Customer\Messaging\SmsDelivery;
use App\Customer\Vouchers\MemberVoucher;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Queue;

/*
| Turning an Automation off and on (CDP prototype v1.1 `auto-campaigns.html` `askOff`, `auto.html`; K8c): off, no new
| messages are sent and its queued ones are cancelled, on every channel; Vouchers already given are kept. On, it sends
| what falls due from then. Each is logged and toasted with Undo.
*/

beforeEach(function () {
    fakeGeniePos();
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    config(['cdp.sms.gateways' => ['fake'], 'cdp.sms.fake.rate' => '8']);
    // 22:00 in Malaysia, inside the default quiet hours (9pm to 9am): an SMS waits in the queue until 9am.
    $this->travelTo('2026-10-29T14:00:00Z');
    $this->user = signInToTenant($this->tenant, ['marketer']);
});

/**
 * @return array<string, int> the SMS Deliveries by status
 */
function automationSmsStatuses(): array
{
    return CurrentTenant::run(3, fn () => SmsDelivery::query()->get()->countBy(fn (SmsDelivery $delivery): string => $delivery->status->value)->all());
}

test('turning it off cancels its queued messages, keeps the Vouchers it gave, logs it and offers Undo', function () {
    $welcome = automation('welcome', ['name' => 'Welcome', 'voucher_id' => makeVoucher(['name' => 'Welcome RM5'])->id, ...smsMessage('Welcome to {brand}!')]);
    signUpAtTill('+60123456789');
    runAutomations();

    expect(automationSmsStatuses())->toBe(['queued' => 1]);

    $this->post("/automations/{$welcome->id}/pause")
        ->assertRedirect()
        ->assertSessionHas('toast.message', 'Welcome is off. Queued messages were cancelled.')
        ->assertSessionHas('toast.undo', "/automations/{$welcome->id}/resume");

    expect(automationSmsStatuses())->toBe(['skipped' => 1])
        ->and(CurrentTenant::run(3, fn () => SmsDelivery::query()->sole()->skip_reason))->toBe(SkipReason::Cancelled)
        ->and(CurrentTenant::run(3, fn () => MemberVoucher::query()->count()))->toBe(1)
        ->and($welcome->fresh()->isActive())->toBeFalse()
        ->and(CurrentTenant::run(3, fn () => ChangeLogEntry::query()->where('action', 'automation.pause')->sole()->only(['subject_id', 'user_id'])))
        ->toBe(['subject_id' => (string) $welcome->id, 'user_id' => $this->user->id]);

    // Turned off twice, nothing more is logged.
    $this->post("/automations/{$welcome->id}/pause");
    expect(CurrentTenant::run(3, fn () => ChangeLogEntry::query()->where('action', 'automation.pause')->count()))->toBe(1);

    // Undo turns it back on, but what it cancelled stays cancelled past the quiet hours.
    $this->post("/automations/{$welcome->id}/resume")
        ->assertSessionHas('toast.message', 'Welcome turned on. Eligible members will receive it on their next trigger.')
        ->assertSessionHas('toast.undo', "/automations/{$welcome->id}/pause");
    $this->travelTo('2026-10-30T01:00:00Z');
    Artisan::call('sms:release-held');

    expect($welcome->fresh()->isActive())->toBeTrue()
        ->and(automationSmsStatuses())->toBe(['skipped' => 1])
        ->and(app(FakeSmsGateway::class)->all())->toBe([])
        ->and(CurrentTenant::run(3, fn () => ChangeLogEntry::query()->where('action', 'automation.resume')->count()))->toBe(1);
});

test('a run taken before it was turned off is not sent, and gives no Voucher', function () {
    $this->travelTo('2026-10-29T02:00:00Z');
    $welcome = automation('welcome', ['name' => 'Welcome', 'voucher_id' => makeVoucher()->id, ...smsMessage('Welcome to {brand}!')]);
    signUpAtTill('+60123456789');
    Queue::fake([DeliverAutomationRun::class]);
    runAutomations();
    $job = Queue::pushed(DeliverAutomationRun::class)->sole();

    $this->post("/automations/{$welcome->id}/pause");
    app()->call([$job, 'handle']);

    expect(CurrentTenant::run(3, fn () => AutomationRun::query()->sole()->only(['failure', 'delivered_at'])))->toBe(['failure' => 'Not sent: the automation was turned off.', 'delivered_at' => null])
        ->and(CurrentTenant::run(3, fn () => Broadcast::query()->count()))->toBe(0)
        ->and(CurrentTenant::run(3, fn () => MemberVoucher::query()->count()))->toBe(0)
        ->and(app(FakeSmsGateway::class)->all())->toBe([]);

    // Turned off and on again before it goes out, it is still not sent: it was taken while it was on before.
    $this->travel(1)->minute();
    $this->post("/automations/{$welcome->id}/resume");
    CurrentTenant::run(3, fn () => AutomationRun::query()->update(['failure' => null]));
    app()->call([$job, 'handle']);

    expect(app(FakeSmsGateway::class)->all())->toBe([]);
});

test('turning it on needs no confirmation and is refused to those who cannot run Campaigns', function () {
    $welcome = automation('welcome', ['name' => 'Welcome', 'active_since' => null]);

    $this->post("/automations/{$welcome->id}/resume")->assertRedirect();

    expect($welcome->fresh()->active_since?->toIso8601String())->toBe(now()->toIso8601String());

    signInToTenant($this->tenant, ['analyst']);
    $this->post("/automations/{$welcome->id}/pause")->assertForbidden();
    expect($welcome->fresh()->isActive())->toBeTrue();
});
