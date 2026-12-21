<?php

use App\Automations\Automation;
use App\Campaigns\Campaign;
use App\Customer\Vouchers\VoucherStatus;
use App\Home\Http\RecordOpening;
use App\Home\RecentRecord;
use App\Home\RecentRecords;
use App\Home\RecordType;
use App\Models\Tenant;
use App\Models\User;
use App\Segments\Segment;
use App\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\Route;
use Tests\Support\WarehouseMarts;

/*
| Home's Jump Back In (CDP hi-fi v1.0 `home.html`; HITL 3 group A, A5): the Campaigns, Vouchers and Segments each
| person opened last in the Tenant, newest first, kept on the server, named as they are now.
*/

beforeEach(function () {
    WarehouseMarts::fresh();
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    $this->travelTo('2026-10-29T02:00:00Z');
});

/** Notes that the person opened the record, at the time given. */
function opened(User $user, RecordType $type, int $id, string $at): void
{
    test()->travelTo($at);
    CurrentTenant::run($user->tenant_id, fn () => app(RecentRecords::class)->opened($user->id, $type, $id));
}

test('opening a Campaign\'s or a Voucher\'s page puts it at the top of the person\'s Jump Back In, named as it is now', function () {
    $user = signInToTenant($this->tenant, ['admin']);
    $campaign = CurrentTenant::run(3, fn () => Campaign::query()->create(['name' => 'Welcome', 'created_by' => $user->id]));
    $voucher = makeVoucher(['name' => 'Teh Tarik']);

    $this->get("/campaigns/{$campaign->id}")->assertOk();
    $this->travelTo('2026-10-29T03:00:00Z');
    $this->get("/vouchers/{$voucher->id}")->assertOk();
    $this->travelTo('2026-10-29T04:00:00Z');
    // Opened again, it moves to the top rather than showing twice.
    $this->get("/campaigns/{$campaign->id}")->assertOk();
    CurrentTenant::run(3, fn () => $campaign->update(['name' => 'Welcome New Members']));

    $this->get('/')->assertInertia(fn ($page) => $page->where('recent', [
        ['type' => 'campaign', 'id' => $campaign->id, 'name' => 'Welcome New Members', 'draft' => false, 'href' => "/campaigns/{$campaign->id}", 'openedAt' => '2026-10-29T04:00:00+00:00'],
        ['type' => 'voucher', 'id' => $voucher->id, 'name' => 'Teh Tarik', 'draft' => false, 'href' => "/vouchers/{$voucher->id}", 'openedAt' => '2026-10-29T03:00:00+00:00'],
    ]));
});

test('an Automation\'s page puts it in Jump Back In too, as v1.1\'s `home.html` does', function () {
    $user = signInToTenant($this->tenant, ['admin']);
    $automation = CurrentTenant::run(3, fn () => Automation::query()->create([
        'name' => 'Welcome New Members', 'trigger' => 'welcome', 'timing' => 'right_away', 'created_by' => $user->id, 'active_since' => now(),
    ]));

    $this->get("/automations/{$automation->id}")->assertOk();

    $this->get('/')->assertInertia(fn ($page) => $page->where('recent', [
        ['type' => 'automation', 'id' => $automation->id, 'name' => 'Welcome New Members', 'draft' => false, 'href' => "/automations/{$automation->id}", 'openedAt' => '2026-10-29T02:00:00+00:00'],
    ]));
});

test('the Campaign, Automation, Voucher and Segment pages, and their slide-ins, note the opening; a page that does not open does not', function () {
    foreach (['campaigns.show' => 'campaign', 'automations.show' => 'automation', 'vouchers.show' => 'voucher', 'segments.show' => 'segment'] as $route => $type) {
        expect(Route::getRoutes()->getByName($route)->gatherMiddleware())->toContain(RecordOpening::class.':'.$type);
    }

    $user = signInToTenant($this->tenant, ['admin']);
    $theirs = Tenant::factory()->create(['id' => 4]);
    $campaign = CurrentTenant::run(4, fn () => Campaign::query()->create(['name' => 'Theirs', 'created_by' => User::factory()->for($theirs)->create()->id]));

    $this->get("/campaigns/{$campaign->id}")->assertNotFound();
    $this->get('/campaigns/999999')->assertNotFound();

    expect(RecentRecord::query()->withoutGlobalScopes()->count())->toBe(0);
});

test('each person has their own, in each Tenant', function () {
    $aina = signInToTenant($this->tenant, ['admin']);
    $ben = User::factory()->for($this->tenant)->create();
    $other = Tenant::factory()->create(['id' => 4]);
    $mine = CurrentTenant::run(3, fn () => Campaign::query()->create(['name' => 'Aina\'s', 'created_by' => $aina->id]));
    $bens = CurrentTenant::run(3, fn () => Campaign::query()->create(['name' => 'Ben\'s', 'created_by' => $aina->id]));
    $elsewhere = CurrentTenant::run(4, fn () => Campaign::query()->create(['name' => 'Elsewhere', 'created_by' => User::factory()->for($other)->create()->id]));

    opened($aina, RecordType::Campaign, $mine->id, '2026-10-29T01:00:00Z');
    opened($ben, RecordType::Campaign, $bens->id, '2026-10-29T01:10:00Z');
    // The same person in another Tenant, as the SSO signs them in to either.
    CurrentTenant::run(4, fn () => app(RecentRecords::class)->opened($aina->id, RecordType::Campaign, $elsewhere->id));

    $this->get('/')->assertInertia(fn ($page) => $page->has('recent', 1)->where('recent.0.name', 'Aina\'s'));
});

test('it shows the last five the person may still open; a deleted record, or one their role or plan no longer opens, is skipped', function () {
    $user = signInToTenant($this->tenant, ['analyst'], ['cdp']);
    $campaigns = collect(range(1, 6))->map(fn (int $n) => CurrentTenant::run(3, fn () => Campaign::query()->create(['name' => "Campaign {$n}", 'created_by' => $user->id])));
    $voucher = makeVoucher(['name' => 'Draft one', 'status' => VoucherStatus::Draft]);
    $segment = CurrentTenant::run(3, fn () => Segment::query()->create(['name' => 'Regulars']));

    foreach ($campaigns as $n => $campaign) {
        opened($user, RecordType::Campaign, $campaign->id, '2026-10-29T01:0'.$n.':00Z');
    }
    opened($user, RecordType::Voucher, $voucher->id, '2026-10-29T01:10:00Z');
    opened($user, RecordType::Segment, $segment->id, '2026-10-29T01:11:00Z');
    CurrentTenant::run(3, fn () => $campaigns[5]->delete());

    // An analyst without the Mobile App opens neither Vouchers nor the Segment library.
    $this->get('/')->assertInertia(fn ($page) => $page->where('recent', fn ($recent) => collect($recent)->pluck('name')->all() === ['Campaign 5', 'Campaign 4', 'Campaign 3', 'Campaign 2', 'Campaign 1']));

    signInWithRoles($user, ['admin']);
    $this->get('/')->assertInertia(fn ($page) => $page
        ->where('recent.0', ['type' => 'segment', 'id' => $segment->id, 'name' => 'Regulars', 'draft' => false, 'href' => "/segments/{$segment->id}", 'openedAt' => '2026-10-29T01:11:00+00:00'])
        ->where('recent.1.name', 'Draft one')
        ->where('recent.1.draft', true)
        ->has('recent', 5));
});

test('a person\'s newest twenty are kept', function () {
    $user = signInToTenant($this->tenant, ['admin']);

    foreach (range(1, RecentRecords::KEPT + 3) as $n) {
        opened($user, RecordType::Campaign, $n, sprintf('2026-10-29T01:%02d:00Z', $n));
    }

    $kept = CurrentTenant::run(3, fn () => RecentRecord::query()->orderBy('record_id')->pluck('record_id')->all());
    expect($kept)->toBe(range(4, RecentRecords::KEPT + 3));
});
