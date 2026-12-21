<?php

use App\Broadcasting\Broadcast;
use App\Broadcasting\BroadcastStatus;
use App\Campaigns\Campaign;
use App\Customer\Members\Member;
use App\Customer\Members\MemberConsent;
use App\Customer\Whatsapp\WhatsappDelivery;
use App\Customer\Whatsapp\WhatsappMessage;
use App\Messaging\MessageChannel;
use App\Messaging\Whatsapp\HeaderType;
use App\Messaging\Whatsapp\TemplateCategory;
use App\Messaging\Whatsapp\TemplateContent;
use App\Models\Tenant;
use App\Models\User;
use App\Segments\EvaluateSegments;
use App\Segments\Rules;
use App\Segments\SaveSegment;
use App\Segments\Segment;
use App\Segments\SegmentMembers;
use App\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Tests\Support\WarehouseMarts;

/*
| All Members (slice 15): the list runs in the Customer API on the Members' live records (D1, D5), with the midfi's
| tabs (CDP hi-fi v1.0, in place of the midfi's cards), search, columns, filters, sort and export (D2, D7–D10).
*/

beforeEach(function () {
    fakeGeniePos();
    WarehouseMarts::fresh();
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    $this->other = Tenant::factory()->create(['id' => 4, 'name' => 'Kopi Corner']);
    $this->travelTo('2026-11-04T04:00:00Z');
});

/**
 * Visits for the Member, one order a day, each collecting RM31.80 unless given.
 */
function visitsOf(Member $member, string ...$days): void
{
    foreach ($days as $i => $day) {
        deliver(orderCompleted([
            'pos_order_id' => "ORD-{$member->id}-{$i}",
            'business_date' => $day,
            'completed_at' => $day.'T04:00:00Z',
            'member' => ['member_id' => $member->id],
        ]));
    }
}

/**
 * The list's Member IDs for this query string.
 *
 * @return list<string>
 */
function membersListed(string $query = ''): array
{
    $ids = [];
    test()->get('/members'.$query)->assertInertia(function ($page) use (&$ids) {
        $ids = array_column($page->toArray()['props']['list']['rows'], 'id');

        return $page;
    });

    return $ids;
}

/**
 * A Tenant's own Segment of the Members in the given Lifecycle Stages, run on the warehouse's latest facts.
 *
 * @param  list<string>  $stages
 */
function stageSegmentFor(array $stages, string $name): Segment
{
    $user = User::factory()->for(Tenant::query()->findOrFail(3))->create();

    return CurrentTenant::run(3, fn (): Segment => app(SaveSegment::class)->create(
        $name, null, Rules::parse(['all' => [['fact' => 'lifecycle_stage', 'operator' => 'in', 'value' => $stages]]]), $user,
    ));
}

test('staff without personal data access see the tab counts only', function (string $role) {
    Member::factory()->for($this->tenant)->withConsent(['sms' => true])->create();
    Member::factory()->for($this->tenant)->withConsent(['sms' => false])->create();
    Member::factory()->for($this->other)->withConsent(['sms' => true])->create();
    signInToTenant($this->tenant, [$role]);

    $this->get('/members?filter[name]=x')->assertInertia(fn ($page) => $page
        ->component('Members/Index')
        ->where('tabs.members', 2)->where('tabs.active', 0)->where('tabs.lapsing', 0)->where('tabs.reachable', 1)
        ->where('list', null)
        ->where('choices', null)
        ->where('can.viewPersonal', false)
        ->where('can.export', false));
    $this->get('/members/export')->assertForbidden();
})->with(['marketer', 'analyst']);

test('support and admin see their Tenant\'s Members, newest first, with their current consent', function (string $role) {
    $older = Member::factory()->for($this->tenant)->withConsent(['sms' => true, 'whatsapp' => true])->create(['created_at' => now()->subDay()]);
    $newer = Member::factory()->for($this->tenant)->withConsent(['sms' => false, 'email' => true])->create(['phone' => '60123456789', 'first_name' => 'Aishah', 'last_name' => 'Rahman']);
    Member::factory()->for($this->other)->create();
    signInToTenant($this->tenant, [$role]);

    $this->get('/members')->assertInertia(fn ($page) => $page
        ->where('can.viewPersonal', true)
        ->where('list.total', 2)
        ->where('list.rows.0.id', $newer->id)
        ->where('list.rows.0.name', 'Aishah Rahman')
        ->where('list.rows.0.phone', '+60123456789')
        ->where('list.rows.0.consent', ['email'])
        ->where('list.rows.0.stage', 'never_visited')
        ->where('list.rows.0.joined', '2026-11-04')
        ->where('list.rows.1.id', $older->id)
        ->where('list.rows.1.consent', ['sms', 'whatsapp'])
        ->where('query', ['sort' => '-joined', 'per' => 50, 'page' => 1])
        ->where('defaultColumns', ['id', 'phone', 'name', 'stage', 'lastVisit', 'referrals', 'tier', 'consent']));
})->with(['support', 'admin']);

test('the current consent is the latest recorded, even when an older one arrives later', function () {
    $member = Member::factory()->for($this->tenant)->withConsent(['sms' => true])->create();
    $record = fn (bool $granted, string $at) => (new MemberConsent)->forceFill([
        'tenant_id' => 3, 'member_id' => $member->id, 'channel' => 'sms', 'granted' => $granted,
        'source' => 'pos', 'outlet_id' => 'OUT-2', 'recorded_at' => $at,
    ])->save();
    signInToTenant($this->tenant, ['support']);

    $record(false, '2026-11-04T05:00:00Z');
    $this->get('/members')->assertInertia(fn ($page) => $page->where('list.rows.0.consent', [])->where('tabs.reachable', 0));

    // A sign-up captured offline, sent after the Member opted out, does not opt them back in.
    $record(true, '2026-11-03T05:00:00Z');
    $this->get('/members')->assertInertia(fn ($page) => $page->where('list.rows.0.consent', [])->where('tabs.reachable', 0));
    expect(membersListed('?filter[consent]=none'))->toBe([$member->id])
        ->and(membersListed('?filter[consent]=sms'))->toBe([]);
});

test('a Member\'s facts are live: a Visit this morning shows at once, Active', function () {
    $member = Member::factory()->for($this->tenant)->create(['created_at' => '2026-09-01T00:00:00Z']);
    $joinedToday = Member::factory()->for($this->tenant)->create();
    visitsOf($member, '2026-09-01', '2026-09-11', '2026-11-04');
    signInToTenant($this->tenant, ['support']);

    $this->get('/members?sort=-spent')->assertInertia(fn ($page) => $page
        ->where('tabs.members', 2)->where('tabs.active', 1)->where('tabs.lapsing', 0)->where('tabs.reachable', 0)
        ->where('list.rows.0.id', $member->id)
        ->where('list.rows.0.stage', 'active')
        ->where('list.rows.0.lastVisit', '2026-11-04')
        ->where('list.rows.0.firstVisit', '2026-09-01')
        ->where('list.rows.0.visits', 3)
        ->where('list.rows.0.spent', 3 * 3180)
        ->where('list.rows.0.averageSpend', 3180)
        ->where('list.rows.0.usualGap', 32)
        ->where('list.rows.0.rhythm', 'occasional')
        ->where('list.rows.1.id', $joinedToday->id)
        ->where('list.rows.1.visits', 0)
        ->where('list.rows.1.lastVisit', null));
});

test('the Lifecycle Stage filters and its tabs count the stage on today', function () {
    [$active, $lapsing, $never] = Member::factory()->for($this->tenant)->count(3)->create()->all();
    visitsOf($active, '2026-10-20', '2026-10-30');
    // A 10-day gap and 25 days quiet is Lapsing.
    visitsOf($lapsing, '2026-09-30', '2026-10-10');
    signInToTenant($this->tenant, ['support']);

    $this->get('/members')->assertInertia(fn ($page) => $page->where('tabs.members', 3)->where('tabs.active', 1)->where('tabs.lapsing', 1)->where('tabs.reachable', 0));
    expect(membersListed('?filter[stage]=lapsing'))->toBe([$lapsing->id])
        ->and(membersListed('?filter[stage]=active,never_visited&sort=stage'))->toBe([$active->id, $never->id]);
});

test('the tabs count each stage, the reachable and the new on today, over every Member', function () {
    [$atRisk, $dormant, $old] = Member::factory()->for($this->tenant)->count(3)->create(['created_at' => '2026-01-01T04:00:00Z'])->all();
    Member::factory()->for($this->tenant)->withConsent(['sms' => true])->create(['created_at' => '2026-10-08T04:00:00Z']);
    Member::factory()->for($this->tenant)->withConsent(['sms' => false])->create(['created_at' => '2026-10-07T04:00:00Z']);
    // A 10-day gap and 35 days quiet is At risk; 85 days quiet is Dormant.
    visitsOf($atRisk, '2026-09-20', '2026-09-30');
    visitsOf($dormant, '2026-08-01', '2026-08-11');
    signInToTenant($this->tenant, ['support']);

    $this->get('/members?filter[stage]=dormant')->assertInertia(fn ($page) => $page
        ->where('tabs', ['members' => 5, 'active' => 0, 'lapsing' => 0, 'atRisk' => 1, 'dormant' => 1, 'reachable' => 1, 'new' => 1, 'closed' => 0])
        ->where('reachable', ['sms', 'whatsapp', 'push'])
        ->where('newSince', '2026-10-08')
        ->where('today', '2026-11-04'));
    expect(membersListed('?filter[joined]=2026-10-08..'))->toHaveCount(1)
        ->and(membersListed('?filter[stage]=at_risk'))->toBe([$atRisk->id]);
});

test('the search finds a Member by any part of their ID, name, email or phone', function (string $words) {
    $match = Member::factory()->for($this->tenant)->create(['phone' => '60123456789', 'first_name' => 'Aishah', 'last_name' => 'Rahman', 'email' => 'aishah@example.my']);
    Member::factory()->for($this->tenant)->create(['phone' => '60198765432', 'first_name' => 'Wei', 'last_name' => 'Ling', 'email' => 'wei@example.com']);
    signInToTenant($this->tenant, ['support']);

    expect(membersListed('?q='.urlencode($words)))->toBe([$match->id]);
    $this->get('/members?q='.urlencode($words))->assertInertia(fn ($page) => $page
        ->where('query.q', $words)
        ->where('list.total', 1));
})->with(['aishah', 'Aishah Rah', 'example.my', '012-345 6789', '3456789', 'cus-000001']);

test('the Member ID is the Member\'s number, CUS-000001: it shows, sorts in joining order, filters and exports; the UUID stays the link (HITL 7)', function () {
    $first = Member::factory()->for($this->tenant)->create(['first_name' => 'Aishah', 'last_name' => 'Rahman']);
    $second = Member::factory()->for($this->tenant)->create(['first_name' => 'Wei', 'last_name' => 'Ling']);
    signInToTenant($this->tenant, ['admin']);

    $this->get('/members?sort=id')->assertInertia(fn ($page) => $page
        ->where('list.rows.0.id', $first->id)
        ->where('list.rows.0.code', 'CUS-000001')
        ->where('list.rows.1.code', 'CUS-000002'));
    expect(membersListed('?sort=-id'))->toBe([$second->id, $first->id])
        ->and(membersListed('?filter[id]=00002'))->toBe([$second->id])
        ->and(membersListed('?filter[id]='.substr($second->id, -12)))->toBe([]);

    expect($this->get('/members/export?sort=id&columns=id,name')->streamedContent())->toBe(implode("\n", [
        '"Member ID",Name', 'CUS-000001,"Aishah Rahman"', 'CUS-000002,"Wei Ling"', '',
    ]));
});

test('the search keeps the column filters and is kept in the way back', function () {
    $match = Member::factory()->for($this->tenant)->withConsent(['sms' => true])->create(['first_name' => 'Aishah']);
    Member::factory()->for($this->tenant)->create(['first_name' => 'Aishah']);
    signInToTenant($this->tenant, ['support']);

    expect(membersListed('?q=aishah&filter[consent]=sms'))->toBe([$match->id])
        ->and(membersListed('?q='.str_repeat('a', 101)))->toHaveCount(2);
});

test('Name, Email and Phone filter as search did: any part, any case, a phone in any format', function (string $column, string $value) {
    $match = Member::factory()->for($this->tenant)->create(['phone' => '60123456789', 'first_name' => 'Aishah', 'last_name' => 'Rahman', 'email' => 'aishah@example.my']);
    Member::factory()->for($this->tenant)->create(['phone' => '60198765432', 'first_name' => 'Wei', 'last_name' => 'Ling', 'email' => 'wei@example.com']);
    signInToTenant($this->tenant, ['support']);

    expect(membersListed("?filter[{$column}]=".urlencode($value)))->toBe([$match->id]);
})->with([
    ['name', 'aishah'], ['name', 'Aishah Rah'], ['email', 'example.my'], ['phone', '012-345 6789'], ['phone', '+60 12 345'], ['phone', '3456789'],
]);

test('a filter treats % and _ as plain text', function () {
    Member::factory()->for($this->tenant)->create(['first_name' => 'Aishah']);
    signInToTenant($this->tenant, ['support']);

    expect(membersListed('?filter[name]=%25'))->toBe([]);
});

test('tiers and points filter and sort; no tier is a choice', function () {
    enableLoyalty();
    [$big, $small, $none] = Member::factory()->for($this->tenant)->count(3)->create()->all();
    CurrentTenant::run(3, function () use ($big, $small): void {
        DB::connection('customer')->table('member_points')->insert([
            ['tenant_id' => 3, 'member_id' => $big->id, 'balance' => 900, 'tier' => 'gold', 'created_at' => now(), 'updated_at' => now()],
            ['tenant_id' => 3, 'member_id' => $small->id, 'balance' => 40, 'tier' => 'silver', 'created_at' => now(), 'updated_at' => now()],
        ]);
    });
    signInToTenant($this->tenant, ['support']);

    expect(membersListed('?sort=-points'))->toBe([$big->id, $small->id, $none->id])
        ->and(membersListed('?filter[tier]=gold,none&sort=points'))->toBe([$none->id, $big->id])
        ->and(membersListed('?filter[points]=100..'))->toBe([$big->id]);
    $this->get('/members')->assertInertia(fn ($page) => $page->where('choices.tier', ['gold', 'silver']));
});

test('City and State are the primary delivery address\'s: they show, filter, sort and export; not given is a choice (HITL 11)', function () {
    [$kl, $subang, $none] = Member::factory()->for($this->tenant)->count(3)->create()->all();
    giveAddress($kl);
    giveAddress($subang, ['line1' => 'Menara B', 'postcode' => '47500', 'city' => 'Subang Jaya', 'state' => 'selangor']);
    // Their other address is not their primary, so it is not their City.
    giveAddress($subang, ['label' => 'work', 'city' => 'Kuala Lumpur', 'state' => 'kuala_lumpur']);
    signInToTenant($this->tenant, ['admin']);

    $rows = [];
    $this->get('/members')->assertInertia(function ($page) use (&$rows) {
        $rows = collect($page->toArray()['props']['list']['rows'])->mapWithKeys(fn (array $row): array => [$row['id'] => [$row['city'], $row['state']]])->all();

        return $page;
    });

    expect($rows)->toBe([$none->id => [null, null], $subang->id => ['Subang Jaya', 'selangor'], $kl->id => ['Kuala Lumpur', 'kuala_lumpur']])
        ->and(membersListed('?filter[city]=subang'))->toBe([$subang->id])
        ->and(membersListed('?filter[state]=kuala_lumpur,none'))->toBe([$none->id, $kl->id])
        ->and(membersListed('?sort=city'))->toBe([$kl->id, $subang->id, $none->id]);

    expect($this->get('/members/export?filter[state]=kuala_lumpur&columns=id,city,state')->streamedContent())->toBe(implode("\n", [
        '"Member ID",City,State',
        'CUS-000001,"Kuala Lumpur","Kuala Lumpur"',
        '',
    ]));
});

test('a Segment filters the list and shows as a chip, as of the last refresh', function () {
    [$in, $out] = Member::factory()->for($this->tenant)->count(2)->create()->all();
    WarehouseMarts::profile(['tenant_id' => 3, 'member_id' => $in->id, 'lifecycle_stage' => 'lapsing']);
    WarehouseMarts::profile(['tenant_id' => 3, 'member_id' => $out->id, 'lifecycle_stage' => 'active']);
    WarehouseMarts::refresh('2026-11-03');
    $segment = stageSegmentFor(['lapsing'], 'Lapsing regulars');
    $this->artisan(EvaluateSegments::class)->assertSuccessful();
    signInToTenant($this->tenant, ['support']);

    expect(membersListed("?filter[segments]={$segment->id}"))->toBe([$in->id]);
    $this->get('/members?sort=id')->assertInertia(fn ($page) => $page
        ->where('segmentsAsOf', '2026-11-03')
        ->where('choices.segments', [['id' => $segment->id, 'name' => 'Lapsing regulars']])
        ->where('list.rows', fn ($rows) => collect($rows)->firstWhere('id', $in->id)['segments'] === [['id' => $segment->id, 'name' => 'Lapsing regulars']]
            && collect($rows)->firstWhere('id', $out->id)['segments'] === []));
});

test('a Segment with too many Members to filter by empties the list and says so', function () {
    [$one, $two] = Member::factory()->for($this->tenant)->count(2)->create()->all();
    WarehouseMarts::profile(['tenant_id' => 3, 'member_id' => $one->id, 'lifecycle_stage' => 'lapsing']);
    WarehouseMarts::profile(['tenant_id' => 3, 'member_id' => $two->id, 'lifecycle_stage' => 'lapsing']);
    WarehouseMarts::refresh('2026-11-03');
    $segment = stageSegmentFor(['lapsing'], 'Lapsing');
    $this->artisan(EvaluateSegments::class)->assertSuccessful();
    app()->instance(SegmentMembers::class, new SegmentMembers(maxMembers: 1));
    signInToTenant($this->tenant, ['support']);

    $this->get("/members?filter[segments]={$segment->id}")->assertInertia(fn ($page) => $page
        ->where('tooManyInSegments', true)
        ->where('list.total', 0)
        ->where('list.rows', []));
});

test('the columns only the warehouse holds are read for the page\'s rows', function () {
    $member = Member::factory()->for($this->tenant)->create();
    WarehouseMarts::profile(['tenant_id' => 3, 'member_id' => $member->id, 'favourite_outlet_id' => 'OUT-7', 'main_channel' => 'pos', 'main_order_type' => 'dine_in']);
    signInToTenant($this->tenant, ['support']);

    $this->get('/members')->assertInertia(fn ($page) => $page
        ->where('list.rows.0.favouriteOutlet', 'OUT-7')
        ->where('list.rows.0.mainChannel', 'pos')
        ->where('list.rows.0.mainOrderType', 'dine_in')
        ->where('list.rows.0.mainDayPart', null)
        ->where('list.rows.0.mainPayment', null)
        ->where('sortable', fn ($keys) => ! collect($keys)->contains('favouriteOutlet') && ! collect($keys)->contains('segments') && collect($keys)->contains('name')));
});

test('pages hold 25, 50 or 100 Members, and a late page is counted from the end in the same order', function () {
    $members = Member::factory()->for($this->tenant)->count(60)->create()->sortBy('id')->pluck('id')->values()->all();
    signInToTenant($this->tenant, ['support']);

    expect(membersListed('?sort=id&per=25&page=3'))->toBe(array_slice($members, 50, 10))
        ->and(membersListed('?sort=-id&per=50&page=2'))->toBe(array_reverse(array_slice($members, 0, 10)))
        ->and(membersListed('?sort=id&page=9'))->toBe(array_slice($members, 50, 10));
});

test('an anonymised Member leaves the list and the tab counts at once, for the Closed tab', function () {
    [$kept, $gone] = Member::factory()->for($this->tenant)->count(2)->create()->all();
    signInToTenant($this->tenant, ['admin']);
    $this->post("/members/{$gone->id}/anonymise")->assertRedirect("/members/{$gone->id}");

    expect(membersListed())->toBe([$kept->id])
        ->and(membersListed('?filter[stage]=anonymised'))->toBe([$gone->id]);
    $this->get('/members')->assertInertia(fn ($page) => $page->where('tabs.members', 1)->where('tabs.closed', 1));
});

test('admin exports the filtered list in the columns shown, and the export is logged', function () {
    $member = Member::factory()->for($this->tenant)->withConsent(['sms' => true])->create(['phone' => '60123456789', 'first_name' => '=Aishah', 'last_name' => 'Rahman']);
    Member::factory()->for($this->tenant)->create(['first_name' => 'Wei']);
    visitsOf($member, '2026-11-01');
    $admin = signInToTenant($this->tenant, ['admin']);

    $response = $this->get('/members/export?filter[name]=aishah&sort=-joined&columns=name,phone,spent,consent,stage,unknown');
    $response->assertOk()->assertDownload('members-2026-11-04.csv');

    expect($response->streamedContent())->toBe(implode("\n", [
        'Phone,Name,"Lifecycle Stage","Total Spent",Consent',
        '+60123456789,"\'=Aishah Rahman",Active,31.80,sms',
        '',
    ]));
    expect(CurrentTenant::run(3, fn () => DB::connection('customer')->table('member_list_exports')->sole()))
        ->user_id->toBe($admin->id)
        ->rows->toBe(1)
        ->and(json_decode(CurrentTenant::run(3, fn () => DB::connection('customer')->table('member_list_exports')->value('query')), true))
        ->toEqual(['filter' => ['name' => 'aishah'], 'sort' => '-joined', 'per' => 50]);
});

test('only staff with members.export can export', function () {
    signInToTenant($this->tenant, ['support']);

    $this->get('/members/export')->assertForbidden();
    $this->get('/members')->assertInertia(fn ($page) => $page->where('can.export', false));
});

test('App is the mobile app\'s: a Tenant without it gets no push consent, App column or push in Contactable', function () {
    Member::factory()->for($this->tenant)->withConsent(['push' => true])->create();
    signInToTenant($this->tenant, ['admin'], ['cdp']);

    $this->get('/members')->assertInertia(fn ($page) => $page
        ->where('push', false)
        ->where('tabs.reachable', 0)
        ->where('list.rows.0.consent', []));
    expect($this->get('/members/export?columns=id,app')->streamedContent())->toStartWith('"Member ID"'."\n");
});

/**
 * A referral of the friend by the referrer, as Referrals keeps it.
 */
function referredBy(Member $referrer, Member $friend, string $status = 'rewarded'): void
{
    DB::connection('customer')->table('referrals')->insert([
        'tenant_id' => $friend->tenant_id, 'referrer_id' => $referrer->id, 'member_id' => $friend->id, 'code' => 'AISHAH1',
        'rules' => json_encode(['min_order' => 0, 'within_days' => null, 'referrer_reward' => null, 'member_reward' => null, 'yearly_cap' => 10]),
        'status' => $status, 'joined_on' => '2026-11-01', 'created_at' => now(), 'updated_at' => now(),
    ]);
}

function addressOf(Member $member, bool $primary): void
{
    DB::connection('customer')->table('member_addresses')->insert([
        'id' => (string) str()->uuid(), 'tenant_id' => $member->tenant_id, 'member_id' => $member->id, 'label' => 'home', 'line1' => '1 Jalan Telawi',
        'postcode' => '59100', 'city' => 'Kuala Lumpur', 'state' => 'kuala_lumpur', 'is_primary' => $primary, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

test('Preferred Day Part and Preferred Payment are the warehouse\'s, for the page\'s rows only, and export as words (W6 MB-5)', function () {
    $member = Member::factory()->for($this->tenant)->create(['first_name' => 'Aishah', 'last_name' => 'Rahman']);
    WarehouseMarts::profile(['tenant_id' => 3, 'member_id' => $member->id, 'main_day_part' => 'dinner', 'main_payment' => 'duitnow']);
    signInToTenant($this->tenant, ['admin']);

    $this->get('/members')->assertInertia(fn ($page) => $page
        ->where('list.rows.0.mainDayPart', 'dinner')
        ->where('list.rows.0.mainPayment', 'duitnow')
        ->where('sortable', fn ($keys) => ! collect($keys)->contains('mainDayPart') && ! collect($keys)->contains('mainPayment')));

    expect($this->get('/members/export?columns=name,mainDayPart,mainPayment')->streamedContent())->toBe(implode("\n", [
        'Name,"Preferred Day Part","Preferred Payment"', '"Aishah Rahman",Evening,DuitNow', '',
    ]));
});

test('Addresses counts a Member\'s delivery addresses, and filters and sorts (W6 MB-5)', function () {
    $two = Member::factory()->for($this->tenant)->create();
    $one = Member::factory()->for($this->tenant)->create();
    $none = Member::factory()->for($this->tenant)->create();
    addressOf($two, true);
    addressOf($two, false);
    addressOf($one, true);
    signInToTenant($this->tenant, ['support']);

    $this->get('/members?sort=-addresses')->assertInertia(fn ($page) => $page
        ->where('list.rows.0.id', $two->id)->where('list.rows.0.addresses', 2)
        ->where('list.rows.2.id', $none->id)->where('list.rows.2.addresses', 0));
    expect(membersListed('?filter[addresses]=1..&sort=addresses'))->toBe([$one->id, $two->id]);
});

test('Referrals counts the successful referrals a Member made, and Referred By shows their referrer\'s mobile, filtered by number', function () {
    $aishah = Member::factory()->for($this->tenant)->create(['phone' => '60123456789']);
    $wei = Member::factory()->for($this->tenant)->create(['phone' => '60198765432']);
    $farah = Member::factory()->for($this->tenant)->create();
    $hafiz = Member::factory()->for($this->tenant)->create();
    referredBy($aishah, $wei);
    referredBy($aishah, $farah);
    // Pending: not a successful referral yet, but it says who referred them.
    referredBy($wei, $hafiz, 'pending');
    signInToTenant($this->tenant, ['admin']);

    $rows = [];
    $this->get('/members?sort=-referrals')->assertInertia(function ($page) use (&$rows) {
        $rows = collect($page->toArray()['props']['list']['rows'])->keyBy('id');

        return $page;
    });
    expect($rows[$aishah->id])->toMatchArray(['referrals' => 2, 'referredBy' => null])
        ->and($rows[$wei->id])->toMatchArray(['referrals' => 0, 'referredBy' => '+60123456789'])
        ->and($rows[$hafiz->id])->toMatchArray(['referrals' => 0, 'referredBy' => '+60198765432'])
        ->and(membersListed('?sort=-referrals')[0])->toBe($aishah->id)
        ->and(membersListed('?filter[referrals]=1..'))->toBe([$aishah->id])
        ->and(membersListed('?filter[referredBy]=012-345'))->toEqualCanonicalizing([$wei->id, $farah->id])
        ->and(membersListed('?filter[referredBy]=6789'))->toEqualCanonicalizing([$wei->id, $farah->id]);

    // An anonymised referrer has no mobile: their Member ID.
    $code = CurrentTenant::run(3, fn (): string => $wei->fresh()->code);
    anonymise($wei);
    expect(membersListed('?filter[referredBy]='.strtolower($code)))->toBe([$hafiz->id]);
    $this->get('/members')->assertInertia(fn ($page) => $page->where('list.rows', fn ($rows) => collect($rows)->firstWhere('id', $hafiz->id)['referredBy'] === $code));

    expect($this->get('/members/export?columns=id,referrals,referredBy&filter[referredBy]=0123')->streamedContent())->toContain('"Referred By"')->toContain('+60123456789');
});

test('without the Mobile App there are no referral columns, in the defaults or the export', function () {
    Member::factory()->for($this->tenant)->create();
    signInToTenant($this->tenant, ['admin'], ['cdp']);

    $this->get('/members')->assertInertia(fn ($page) => $page->where('defaultColumns', ['id', 'phone', 'name', 'stage', 'lastVisit', 'tier', 'consent']));
    expect($this->get('/members/export?columns=id,referrals,referredBy')->streamedContent())->toStartWith('"Member ID"'."\n");
});

/**
 * A sent Campaign of the Tenant's, with one WhatsApp send.
 */
function campaignWithWhatsapp(int $tenantId, string $name, User $user): Broadcast
{
    return CurrentTenant::run($tenantId, function () use ($name, $user): Broadcast {
        $campaign = Campaign::query()->create(['name' => $name, 'created_by' => $user->id]);

        return $campaign->broadcasts()->create(['send_at' => now(), 'status' => BroadcastStatus::Sent, 'sent_at' => now(), 'channels' => [MessageChannel::Whatsapp]]);
    });
}

/**
 * A WhatsApp to the Members, in a send or as a test, each Delivery with the status given.
 *
 * @param  array<string, string>  $statuses  by Member ID
 */
function whatsappTo(int $tenantId, ?int $broadcastId, array $statuses, ?int $testBy = null): void
{
    CurrentTenant::run($tenantId, function () use ($broadcastId, $statuses, $testBy): void {
        // A send has one WhatsApp message: more Deliveries join it.
        $message = ($broadcastId === null ? null : WhatsappMessage::query()->where('broadcast_id', $broadcastId)->first()) ?? WhatsappMessage::query()->create([
            'broadcast_id' => $broadcastId, 'test_by' => $testBy, 'template_version_id' => 1, 'template_name' => 'we_miss_you', 'language' => 'en',
            'content' => (new TemplateContent(TemplateCategory::Marketing, 'Hi, we miss you.', HeaderType::Text, 'Hungry House'))->toArray(),
            'fills' => [],
        ]);

        foreach ($statuses as $memberId => $status) {
            WhatsappDelivery::query()->create([
                'whatsapp_message_id' => $message->id, 'member_id' => $memberId, 'status' => $status, 'queued_at' => now(),
                ...($status === 'failed' ? ['failure_reason' => 'not_on_whatsapp', 'failed_at' => now()] : []),
            ]);
        }
    });
}

test('View N Failed Members lists the Members a Campaign\'s WhatsApp failed for, each once: not those it reached, not another Campaign\'s, not a test\'s, and never another Tenant\'s Campaign (CP-27)', function () {
    [$failed, $twice, $delivered, $elsewhere, $tested] = Member::factory()->for($this->tenant)->count(5)->create()->all();
    $theirs = Member::factory()->for($this->other)->create();
    $user = signInToTenant($this->tenant, ['admin']);
    $send = campaignWithWhatsapp(3, 'Come back', $user);
    $followUp = CurrentTenant::run(3, fn () => Broadcast::query()->create(['campaign_id' => $send->campaign_id, 'send_at' => now(), 'status' => BroadcastStatus::Sent, 'sent_at' => now(), 'channels' => [MessageChannel::Whatsapp]]));
    $another = campaignWithWhatsapp(3, 'Lunch deal', $user);
    $kopi = campaignWithWhatsapp(4, 'Kopi treat', $user);
    whatsappTo(3, $send->id, [$failed->id => 'failed', $twice->id => 'failed', $delivered->id => 'delivered']);
    whatsappTo(3, $followUp->id, [$twice->id => 'failed']);
    whatsappTo(3, $another->id, [$elsewhere->id => 'failed']);
    whatsappTo(3, null, [$tested->id => 'failed'], testBy: $user->id);
    whatsappTo(4, $kopi->id, [$theirs->id => 'failed']);

    $listed = membersListed("?whatsappFailed={$send->campaign_id}&sort=id");
    sort($listed);
    $expected = [$failed->id, $twice->id];
    sort($expected);

    expect($listed)->toBe($expected);
    $this->get("/members?whatsappFailed={$send->campaign_id}")->assertInertia(fn ($page) => $page
        ->where('query.whatsappFailed', $send->campaign_id)
        ->where('failedCampaign', ['id' => $send->campaign_id, 'name' => 'Come back'])
        ->where('list.total', 2));
    // The other filters still apply on top.
    expect(membersListed("?whatsappFailed={$send->campaign_id}&q=".urlencode((string) $failed->email)))->toBe([$failed->id]);
    // Another Tenant's Campaign is none of this Tenant's: no Member, and no name.
    expect(membersListed("?whatsappFailed={$kopi->campaign_id}"))->toBe([]);
    $this->get("/members?whatsappFailed={$kopi->campaign_id}")->assertInertia(fn ($page) => $page->where('failedCampaign', ['id' => $kopi->campaign_id, 'name' => null]));
    // A value that does not read is ignored, as every filter's.
    expect(membersListed('?whatsappFailed=abc'))->toHaveCount(5);
    $this->get('/members?whatsappFailed=abc')->assertInertia(fn ($page) => $page->where('failedCampaign', null)->missing('query.whatsappFailed'));

    // The Campaign page's link counts the same Members and lands on them.
    $this->get("/campaigns/{$send->campaign_id}")->assertInertia(fn ($page) => $page
        ->where('failedMembers', ['count' => 2, 'href' => "/members?whatsappFailed={$send->campaign_id}"]));
    $this->get("/campaigns/{$another->campaign_id}")->assertInertia(fn ($page) => $page
        ->where('failedMembers', ['count' => 1, 'href' => "/members?whatsappFailed={$another->campaign_id}"]));
});

test('a Campaign none of whose WhatsApp failed, or seen by staff who see counts only, has no View N Failed Members (CP-27)', function () {
    [$member, $another] = Member::factory()->for($this->tenant)->count(2)->create()->all();
    $user = signInToTenant($this->tenant, ['admin']);
    $send = campaignWithWhatsapp(3, 'Come back', $user);
    whatsappTo(3, $send->id, [$member->id => 'delivered']);

    $this->get("/campaigns/{$send->campaign_id}")->assertInertia(fn ($page) => $page->where('failedMembers', null));

    whatsappTo(3, $send->id, [$another->id => 'failed']);
    $this->get("/campaigns/{$send->campaign_id}")->assertInertia(fn ($page) => $page->where('failedMembers.count', 1));
    signInToTenant($this->tenant, ['marketer']);

    $this->get("/campaigns/{$send->campaign_id}")->assertInertia(fn ($page) => $page->where('failedMembers', null));
});
