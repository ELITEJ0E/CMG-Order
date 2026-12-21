<?php

use App\Broadcasting\Broadcast;
use App\Broadcasting\BroadcastStatus;
use App\Campaigns\Campaign;
use App\Customer\PublicHolidays;
use App\Customer\Vouchers\VoucherStatus;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Tests\Support\WarehouseMarts;

/*
| Home's Coming Up and the Calendar (CDP hi-fi `calendar-kit.js`, `calendar.html`; HITL 3 group A, A5): over five
| weeks from this week's Monday, each Campaign's scheduled Broadcast on the Malaysian day it goes out, each Voucher over
| the days it runs (with the Mobile App), and the public holidays, national and by state. Today is Wednesday 25 Nov
| 2026, so the window is Monday 23 Nov to Sunday 27 Dec.
*/

beforeEach(function () {
    WarehouseMarts::fresh();
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    Tenant::factory()->create(['id' => 4, 'name' => 'Kopi Corner']);
    $this->travelTo('2026-11-25T02:00:00Z');

    $this->holidays = sys_get_temp_dir().'/cdp-holidays-'.uniqid();
    mkdir($this->holidays);
    file_put_contents("{$this->holidays}/my-2026.json", json_encode([
        ['date' => '2026-11-08', 'name' => 'Deepavali', 'states' => [], 'provisional' => false],
        ['date' => '2026-12-11', 'name' => 'Sultan of Selangor\'s Birthday', 'states' => ['Selangor'], 'provisional' => false],
        ['date' => '2026-12-25', 'name' => 'Christmas Day', 'states' => PublicHolidays::STATES, 'provisional' => false],
        ['date' => '2026-12-31', 'name' => 'Year End', 'states' => [], 'provisional' => false],
    ]));
    file_put_contents("{$this->holidays}/my-2027.json", json_encode([
        ['date' => '2027-01-01', 'name' => 'New Year\'s Day', 'states' => ['Kuala Lumpur', 'Selangor'], 'provisional' => false],
    ]));
    $this->app->instance(PublicHolidays::class, new PublicHolidays($this->holidays));
});

afterEach(function () {
    array_map(unlink(...), glob("{$this->holidays}/*.json"));
    rmdir($this->holidays);
});

function scheduledSend(int $tenantId, string $campaign, string $sendAt, BroadcastStatus $status = BroadcastStatus::Scheduled): Broadcast
{
    // One of the Tenant's staff: user IDs are not reset between tests.
    $by = User::query()->where('tenant_id', $tenantId)->value('id') ?? User::factory()->create(['tenant_id' => $tenantId])->id;

    return CurrentTenant::run($tenantId, function () use ($tenantId, $campaign, $sendAt, $status, $by): Broadcast {
        $campaign = Campaign::query()->create(['name' => $campaign, 'created_by' => $by]);

        return $campaign->broadcasts()->create(['tenant_id' => $tenantId, 'send_at' => $sendAt, 'status' => $status, 'scheduled_by' => $by]);
    });
}

test('Coming Up lists the window\'s sends, Vouchers and holidays, by first day, the longer first', function () {
    $user = signInToTenant($this->tenant, ['analyst']);
    $running = makeVoucher(['name' => 'Year-long RM5', 'status' => VoucherStatus::Active, 'valid_from' => '2026-01-01', 'valid_until' => '2026-12-31']);
    $paused = makeVoucher(['name' => 'Paused Teh', 'status' => VoucherStatus::Paused, 'valid_from' => '2026-12-01', 'valid_until' => '2026-12-07']);
    makeVoucher(['name' => 'A draft', 'status' => VoucherStatus::Draft, 'valid_from' => '2026-12-01', 'valid_until' => '2026-12-07']);
    makeVoucher(['name' => 'Ended', 'status' => VoucherStatus::Ended, 'ended_at' => now(), 'valid_from' => '2026-12-01', 'valid_until' => '2026-12-07']);
    makeVoucher(['name' => 'Over', 'status' => VoucherStatus::Active, 'valid_from' => '2026-11-01', 'valid_until' => '2026-11-22']);
    makeVoucher(['name' => 'Later', 'status' => VoucherStatus::Active, 'valid_from' => '2026-12-28', 'valid_until' => '2027-01-31']);
    // 16:30 UTC on 30 Nov is half past midnight on 1 Dec in Malaysia.
    $send = scheduledSend(3, 'December push', '2026-11-30T16:30:00Z');
    scheduledSend(3, 'Already sent', '2026-11-26T02:00:00Z', BroadcastStatus::Sent);
    scheduledSend(3, 'Next year', '2026-12-28T02:00:00Z');
    scheduledSend(4, 'Another Tenant\'s', '2026-11-27T02:00:00Z');

    $this->get('/')->assertOk()->assertInertia(fn ($page) => $page->where('events', [
        ['kind' => 'voucher', 'name' => 'Year-long RM5', 'from' => '2026-01-01', 'until' => '2026-12-31', 'href' => "/vouchers/{$running->id}", 'states' => [], 'provisional' => false],
        ['kind' => 'voucher', 'name' => 'Paused Teh', 'from' => '2026-12-01', 'until' => '2026-12-07', 'href' => "/vouchers/{$paused->id}", 'states' => [], 'provisional' => false],
        ['kind' => 'campaign', 'name' => 'December push', 'from' => '2026-12-01', 'until' => '2026-12-01', 'href' => "/campaigns/{$send->campaign_id}", 'states' => [], 'provisional' => false],
        ['kind' => 'holiday', 'name' => 'Sultan of Selangor\'s Birthday', 'from' => '2026-12-11', 'until' => '2026-12-11', 'href' => null, 'states' => ['Selangor'], 'provisional' => false],
        // Kept in every state: national.
        ['kind' => 'holiday', 'name' => 'Christmas Day', 'from' => '2026-12-25', 'until' => '2026-12-25', 'href' => null, 'states' => [], 'provisional' => false],
    ]));

    // The Calendar lists the same.
    $this->get('/calendar')->assertOk()->assertInertia(fn ($page) => $page->component('Calendar')->where('today', '2026-11-25')->has('events', 5));
});

test('the Calendar keeps a day in its five weeks in its address, and drops any other, keeping the search', function () {
    signInToTenant($this->tenant, ['analyst']);

    // The window runs from Monday 23 Nov to Sunday 27 Dec.
    $this->get('/calendar?d=2026-12-27&q=teh')->assertOk()->assertInertia(fn ($page) => $page->component('Calendar'));
    $this->get('/calendar?d=2026-12-28&q=teh')->assertRedirect('/calendar?q=teh');
    $this->get('/calendar?d=2026-11-22')->assertRedirect('/calendar');
    $this->get('/calendar?d=tomorrow')->assertRedirect('/calendar');
});

test('the Vouchers come with the Mobile App', function () {
    signInToTenant($this->tenant, ['analyst'], ['cdp']);
    makeVoucher(['status' => VoucherStatus::Active, 'valid_from' => '2026-12-01', 'valid_until' => '2026-12-07']);

    $this->get('/')->assertInertia(fn ($page) => $page->where('events', fn ($events) => collect($events)->pluck('kind')->unique()->values()->all() === ['holiday']));
});

test('a holiday over days in a row is one, and the window reads next year\'s file across the new year', function () {
    $this->travelTo('2026-12-30T02:00:00Z');
    file_put_contents("{$this->holidays}/my-2027.json", json_encode([
        ['date' => '2027-01-01', 'name' => 'New Year\'s Day', 'states' => ['Kuala Lumpur', 'Selangor'], 'provisional' => false],
        ['date' => '2027-03-10', 'name' => 'Hari Raya Aidilfitri', 'states' => [], 'provisional' => true],
        ['date' => '2027-03-11', 'name' => 'Hari Raya Aidilfitri', 'states' => [], 'provisional' => true],
    ]));
    signInToTenant($this->tenant, ['analyst']);

    // Monday 28 Dec to Sunday 31 Jan.
    $this->get('/calendar')->assertInertia(fn ($page) => $page->where('events', [
        ['kind' => 'holiday', 'name' => 'Year End', 'from' => '2026-12-31', 'until' => '2026-12-31', 'href' => null, 'states' => [], 'provisional' => false],
        ['kind' => 'holiday', 'name' => 'New Year\'s Day', 'from' => '2027-01-01', 'until' => '2027-01-01', 'href' => null, 'states' => ['Kuala Lumpur', 'Selangor'], 'provisional' => false],
    ]));

    expect((new PublicHolidays($this->holidays))->between(CarbonImmutable::parse('2027-03-01'), CarbonImmutable::parse('2027-03-31')))
        ->toBe([['name' => 'Hari Raya Aidilfitri', 'from' => '2027-03-10', 'until' => '2027-03-11', 'states' => [], 'provisional' => true]]);
});

test('a Voucher "Not on Public Holidays" skips the holidays kept in at least 9 of the 16 states, each holiday on its own', function () {
    $holidays = new PublicHolidays;
    $on = fn (string $day): bool => $holidays->isVoucherHoliday(CarbonImmutable::parse($day));

    // National; Deepavali (15 states) and its replacement (12); New Year's Day (12); Nuzul Al-Quran (10).
    expect($on('2026-12-25'))->toBeTrue()
        ->and($on('2026-11-08'))->toBeTrue()
        ->and($on('2026-11-09'))->toBeTrue()
        ->and($on('2026-01-01'))->toBeTrue()
        ->and($on('2026-03-07'))->toBeTrue()
        // Thaipusam (8 states) on Federal Territory Day (3): neither is kept in 9, though 9 states have a holiday.
        ->and($on('2026-02-01'))->toBeFalse()
        // A Sultan's birthday, one state's; an ordinary day; a year with no file yet.
        ->and($on('2026-12-11'))->toBeFalse()
        ->and($on('2026-12-10'))->toBeFalse()
        ->and($on('2031-12-25'))->toBeFalse();
});

test('this year\'s and next year\'s holidays are in the repo: next year\'s from 1 October', function () {
    $holidays = new PublicHolidays;
    $today = now('Asia/Kuala_Lumpur');

    expect(is_file($holidays->path($today->year)))->toBeTrue("resources/holidays/my-{$today->year}.json is missing");

    if ($today->month >= 10) {
        expect(is_file($holidays->path($today->year + 1)))->toBeTrue('Add resources/holidays/my-'.($today->year + 1).'.json from the gazette before October');
    }

    foreach (glob(resource_path('holidays/my-*.json')) as $file) {
        foreach (json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR) as $day) {
            expect($day)->toHaveKeys(['date', 'name', 'states', 'provisional'])
                ->and(array_diff($day['states'], PublicHolidays::STATES))->toBe([], basename($file).": {$day['name']} names an unknown state");
        }
    }
});
