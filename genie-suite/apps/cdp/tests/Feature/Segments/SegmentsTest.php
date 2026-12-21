<?php

use App\Broadcasting\BroadcastStatus;
use App\Campaigns\Campaign;
use App\Customer\Members\Member;
use App\Messaging\MessageChannel;
use App\Models\Tenant;
use App\Segments\EvaluateSegment;
use App\Segments\EvaluateSegments;
use App\Segments\Segment;
use App\Segments\SegmentVersion;
use App\Segments\SyncPrebuiltSegments;
use App\Tenancy\CurrentTenant;
use App\Warehouse\WarehouseDatabase;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Support\WarehouseMarts;

beforeEach(function () {
    WarehouseMarts::fresh();
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    $this->travelTo('2026-10-27T02:00:00Z');
});

/**
 * The builder's form: a Segment of the Tenant's own with these rules.
 *
 * @param  list<array<string, mixed>>  $lines
 * @return array<string, mixed>
 */
function segmentForm(string $name = 'Lapsed regulars', array $lines = [['fact' => 'lifecycle_stage', 'operator' => 'in', 'value' => ['lapsing', 'at_risk']]]): array
{
    return ['name' => $name, 'description' => 'Worth a nudge.', 'rules' => ['all' => $lines]];
}

/**
 * @return list<array{int, array<string, mixed>, int|null}> [version, rules, user ID]
 */
function segmentVersions(Segment $segment): array
{
    return CurrentTenant::run(3, fn (): array => SegmentVersion::query()->where('segment_id', $segment->id)->orderBy('version')->get()
        ->map(fn (SegmentVersion $version): array => [$version->version, $version->rules()->toArray(), $version->user_id])->all());
}

function onlySegment(): Segment
{
    return CurrentTenant::run(3, fn (): Segment => Segment::query()->whereNull('prebuilt_key')->latest('id')->firstOrFail());
}

function prebuilt(string $key): Segment
{
    return CurrentTenant::run(3, fn (): Segment => Segment::query()->where('prebuilt_key', $key)->firstOrFail());
}

test('admins and marketers build Segments; support and analysts see Compare and get a 403 on every other route', function (string $role, bool $allowed) {
    SyncPrebuiltSegments::forTenant(3);
    $lapsing = prebuilt('lapsing');
    signInToTenant($this->tenant, [$role]);

    // Compare is for everyone with cdp.view (slice 12, D11).
    $this->get('/members')->assertInertia(fn ($page) => $page->where('nav.segments', true)->where('nav.segmentLibrary', $allowed));
    $this->get('/segments')->assertInertia(fn ($page) => $page->component('Segments/Compare')->where('canBuild', $allowed));

    $status = fn (int $ok): int => $allowed ? $ok : 403;
    $this->get('/segments/library')->assertStatus($status(200));
    $this->get('/segments/create')->assertStatus($status(200));
    $this->get("/segments/{$lapsing->id}")->assertStatus($status(200));
    $this->get("/segments/{$lapsing->id}/edit")->assertStatus($status(200));
    $this->postJson('/segments/preview', ['rules' => ['all' => []]])->assertStatus($status(200));
    $this->get("/segments/create?copy={$lapsing->id}")->assertStatus($status(200));
    $this->post('/segments', segmentForm())->assertStatus($status(302));

    if (! $allowed) {
        $own = CurrentTenant::run(3, fn () => Segment::query()->create(['name' => 'Theirs']));
        CurrentTenant::run(3, fn () => $own->versions()->create(['tenant_id' => 3, 'version' => 1, 'rules' => ['all' => []], 'created_at' => now()]));
        $this->put("/segments/{$own->id}", segmentForm())->assertForbidden();
        $this->post("/segments/{$own->id}/archive")->assertForbidden();
        $this->post("/segments/{$own->id}/restore")->assertForbidden();
    }
})->with([['admin', true], ['marketer', true], ['support', false], ['analyst', false]]);

test('saving a new Segment creates version 1, and saving changed rules adds version 2 and leaves version 1 as it was', function () {
    $user = signInToTenant($this->tenant, ['marketer']);

    $this->post('/segments', segmentForm())->assertRedirect()->assertSessionHas('status');
    $segment = onlySegment();
    $first = segmentVersions($segment)[0];

    expect($first[0])->toBe(1)->and($first[2])->toBe($user->id)->and($segment->created_by)->toBe($user->id);

    $this->put("/segments/{$segment->id}", segmentForm(lines: [
        ['fact' => 'lifecycle_stage', 'operator' => 'in', 'value' => ['lapsing', 'at_risk']],
        ['any' => [['fact' => 'visits', 'operator' => 'gte', 'value' => 3], ['fact' => 'spend', 'operator' => 'gte', 'value' => 20000]]],
    ]))->assertRedirect("/segments/{$segment->id}")->assertSessionHas('status', 'Segment saved as version 2.');

    $versions = segmentVersions($segment);

    expect($versions)->toHaveCount(2)
        ->and($versions[0])->toBe($first)
        ->and($versions[1][0])->toBe(2)
        ->and($versions[1][1]['all'])->toHaveCount(2);

    expect(fn () => CurrentTenant::run(3, fn () => SegmentVersion::query()->where('version', 1)->update(['rules' => ['all' => []]])))
        ->toThrow(QueryException::class, 'never updated or deleted');
});

test('renaming or describing a Segment adds no version', function () {
    signInToTenant($this->tenant, ['marketer']);
    $this->post('/segments', segmentForm());
    $segment = onlySegment();

    $this->put("/segments/{$segment->id}", [...segmentForm('Lapsing regulars'), 'description' => ''])
        ->assertSessionHas('status', 'Segment saved. The rules did not change, so it stays at version 1.');

    expect(segmentVersions($segment))->toHaveCount(1)
        ->and($segment->refresh()->name)->toBe('Lapsing regulars')
        ->and($segment->description)->toBeNull();
});

test('a new Segment\'s first run is queued as it is saved, from the builder, a duplicate or a hand-off', function () {
    WarehouseMarts::refresh('2026-10-26');
    Queue::fake([EvaluateSegment::class]);
    signInToTenant($this->tenant, ['marketer']);
    SyncPrebuiltSegments::forTenant(3);
    $queued = fn (Segment $segment) => Queue::assertPushed(EvaluateSegment::class, fn (EvaluateSegment $job): bool => $job->tenantId === 3 && $job->segmentId === $segment->id);

    $this->post('/segments', segmentForm())->assertRedirect();
    $saved = onlySegment();
    $queued($saved);
    Queue::assertPushedTimes(EvaluateSegment::class, 1);

    $this->post('/segments', [...segmentForm('Copy of Lapsing'), 'copy_of' => prebuilt('lapsing')->id])->assertRedirect();
    $queued(onlySegment());

    $this->post('/segments', [...segmentForm('Handed back'), 'handoff' => ['from' => 'campaign', 'field' => 'seg', 'tab' => 'Tabc123']])->assertRedirect();
    $queued(onlySegment());
    Queue::assertPushedTimes(EvaluateSegment::class, 3);

    // An edit runs at the next as-of date: runs are one per Segment per date.
    $this->put("/segments/{$saved->id}", segmentForm(lines: [['fact' => 'lifecycle_stage', 'operator' => 'in', 'value' => ['lapsing']]]))->assertRedirect();
    Queue::assertPushedTimes(EvaluateSegment::class, 3);
});

test('before the first nightly build no first run is queued, and the toast gives the version saved', function () {
    Queue::fake([EvaluateSegment::class]);
    signInToTenant($this->tenant, ['marketer']);

    $this->post('/segments', segmentForm())->assertSessionHas('status', 'Segment saved as version 1.');

    Queue::assertNothingPushed();
});

test('the save\'s toast names the Segment and how many Members its saved rules match today, new or edited (v1.1 builder.html)', function () {
    WarehouseMarts::refresh('2026-10-26');
    foreach (['lapsing', 'lapsing', 'at_risk', 'active'] as $stage) {
        WarehouseMarts::profile(['tenant_id' => 3, 'lifecycle_stage' => $stage]);
    }
    WarehouseMarts::profile(['tenant_id' => 4, 'lifecycle_stage' => 'lapsing']);
    Queue::fake([EvaluateSegment::class]);
    signInToTenant($this->tenant, ['marketer']);

    $this->post('/segments', segmentForm())->assertSessionHas('status', 'Segment Lapsed regulars saved; 3 members match today');
    $segment = onlySegment();

    $this->put("/segments/{$segment->id}", segmentForm('At risk', [['fact' => 'lifecycle_stage', 'operator' => 'in', 'value' => ['at_risk']]]))
        ->assertSessionHas('status', 'Segment At risk saved; 1 member matches today');
    $this->put("/segments/{$segment->id}", segmentForm('At risk only', [['fact' => 'lifecycle_stage', 'operator' => 'in', 'value' => ['at_risk']]]))
        ->assertSessionHas('status', 'Segment At risk only saved; 1 member matches today');
    $this->put("/segments/{$segment->id}", segmentForm('Never', [['fact' => 'lifecycle_stage', 'operator' => 'in', 'value' => ['never_visited']]]))
        ->assertSessionHas('status', 'Segment Never saved; 0 members match today');
});

test('when the warehouse cannot be read the save still lands, its toast gives the version, and its first run is queued to retry', function () {
    WarehouseMarts::refresh('2026-10-26');
    Queue::fake([EvaluateSegment::class]);
    signInToTenant($this->tenant, ['marketer']);
    config(['database.connections.'.WarehouseDatabase::CONNECTION.'.database' => 'genie_no_such_warehouse']);
    DB::purge(WarehouseDatabase::CONNECTION);

    $this->post('/segments', segmentForm())->assertRedirect()->assertSessionHas('status', 'Segment saved as version 1.');

    Queue::assertPushed(EvaluateSegment::class, fn (EvaluateSegment $job): bool => $job->segmentId === onlySegment()->id);
});

test('a Segment saved in a tab a Campaign builder opened comes back to the builder\'s address as its done card (W8)', function () {
    signInToTenant($this->tenant, ['marketer']);
    $handoff = ['from' => 'campaign', 'field' => 'seg', 'tab' => 'Tabc123'];

    $this->post('/segments', [...segmentForm(), 'handoff' => $handoff])->assertRedirect('/segments/create?'.http_build_query([...$handoff, 'made' => onlySegment()->id]));
    $segment = onlySegment();

    $this->get('/segments/create?'.http_build_query([...$handoff, 'made' => $segment->id]))->assertInertia(fn ($page) => $page->component('Handoff/Done')
        ->where('made', ['kind' => 'segment', 'id' => $segment->id, 'name' => $segment->name, ...$handoff]));

    // Without the opener, or with a record the Tenant does not have, the builder opens.
    $this->get("/segments/create?made={$segment->id}")->assertInertia(fn ($page) => $page->component('Segments/Edit'));
    $this->get('/segments/create?'.http_build_query([...$handoff, 'made' => $segment->id + 100]))->assertInertia(fn ($page) => $page->component('Segments/Edit'));
});

test('a hand-off that is not well formed is left out, and the save goes to the Segment as before (W8)', function (array $handoff) {
    signInToTenant($this->tenant, ['marketer']);

    $this->post('/segments', [...segmentForm(), 'handoff' => $handoff])->assertRedirect('/segments/'.onlySegment()->id);
})->with([
    'another opener' => [['from' => 'member', 'field' => 'seg', 'tab' => 'T1']],
    'another field' => [['from' => 'campaign', 'field' => 'tier', 'tab' => 'T1']],
    'a tab id that is not one' => [['from' => 'campaign', 'field' => 'seg', 'tab' => 'T1/../x']],
    'no tab' => [['from' => 'campaign', 'field' => 'seg']],
]);

test('names are unique among a Tenant\'s own Segments that are not archived, whatever the case', function () {
    signInToTenant($this->tenant, ['marketer']);
    SyncPrebuiltSegments::forTenant(3);
    $this->post('/segments', segmentForm());
    $segment = onlySegment();

    $this->post('/segments', segmentForm('LAPSED REGULARS'))->assertSessionHasErrors('name');
    // A Prebuilt Segment's name does not count.
    $this->post('/segments', segmentForm('Lapsing'))->assertSessionDoesntHaveErrors();

    $this->post("/segments/{$segment->id}/archive")->assertRedirect('/segments/library');
    $this->post('/segments', segmentForm('Lapsed Regulars'))->assertSessionDoesntHaveErrors();

    // Restoring the archived one would make two of the same name.
    $this->post("/segments/{$segment->id}/restore")->assertSessionHas('error');
    expect($segment->refresh()->isArchived())->toBeTrue();
});

test('an archived Segment is listed as archived, cannot be edited, and can be restored', function () {
    signInToTenant($this->tenant, ['marketer']);
    $this->post('/segments', segmentForm());
    $segment = onlySegment();

    $this->post("/segments/{$segment->id}/archive");

    $this->get('/segments/library')->assertInertia(fn ($page) => $page
        ->has('segments', 1)
        ->where('segments.0.id', $segment->id)
        ->where('segments.0.archived', true));
    $this->put("/segments/{$segment->id}", segmentForm())->assertForbidden();

    $this->post("/segments/{$segment->id}/restore")->assertRedirect("/segments/{$segment->id}");
    expect($segment->refresh()->isArchived())->toBeFalse();
});

test('staff cannot edit, archive or restore a Prebuilt Segment, and duplicating one starts their own at version 1', function () {
    $user = signInToTenant($this->tenant, ['marketer']);
    SyncPrebuiltSegments::forTenant(3);
    $lapsing = prebuilt('lapsing');

    $this->get("/segments/{$lapsing->id}/edit")->assertInertia(fn ($page) => $page
        ->component('Segments/Edit')
        ->where('segment.name', 'Lapsing')
        ->where('segment.prebuilt', true)
        ->where('rules', ['all' => [['fact' => 'lifecycle_stage', 'operator' => 'in', 'value' => ['lapsing']]]])
        ->where('versions.0.by', null));
    $this->put("/segments/{$lapsing->id}", segmentForm())->assertForbidden();
    $this->post("/segments/{$lapsing->id}/archive")->assertForbidden();
    $this->post("/segments/{$lapsing->id}/restore")->assertForbidden();

    // Duplicate opens the builder on an unsaved copy (CDP prototype v1.1 `builder.html`): nothing is saved until Save.
    $rules = ['all' => [['fact' => 'lifecycle_stage', 'operator' => 'in', 'value' => ['lapsing']]]];
    $copyPage = fn (string $name) => fn ($page) => $page
        ->component('Segments/Edit')
        ->where('segment', null)
        ->where('copyOf.id', $lapsing->id)
        ->where('copyOf.name', 'Lapsing')
        ->where('rules', $rules)
        ->where('suggestedName', $name)
        ->where('versions', []);
    $this->get("/segments/create?copy={$lapsing->id}")->assertOk()->assertInertia($copyPage('Copy of Lapsing'));
    expect(CurrentTenant::run(3, fn (): int => Segment::query()->whereNull('prebuilt_key')->count()))->toBe(0);

    $this->post('/segments', ['name' => 'Copy of Lapsing', 'description' => null, 'rules' => $rules, 'copy_of' => $lapsing->id])->assertRedirect();
    $copy = onlySegment();

    expect($copy->name)->toBe('Copy of Lapsing')
        ->and($copy->prebuilt_key)->toBeNull()
        ->and(segmentVersions($copy))->toBe([[1, $rules, $user->id]]);

    // The next copy's name is free to save.
    $this->get("/segments/create?copy={$lapsing->id}")->assertInertia($copyPage('Copy of Lapsing (2)'));

    // A Segment the Tenant does not have opens a plain New Segment.
    $this->get('/segments/create?copy=999999')->assertInertia(fn ($page) => $page->missing('copyOf')->where('suggestedName', null));
});

test('invalid rules are a 422 with an error on each wrong line, when previewing and when saving', function () {
    signInToTenant($this->tenant, ['marketer']);
    $lines = [
        ['fact' => 'visits', 'operator' => 'gte', 'value' => 3],
        ['any' => [['fact' => 'visits', 'operator' => 'gte', 'value' => 1, 'days' => 0], ['fact' => 'nope', 'operator' => 'in']]],
    ];

    $this->postJson('/segments/preview', ['rules' => ['all' => $lines]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['rules.all.1.any.0.days', 'rules.all.1.any.1.fact'])
        ->assertJsonMissingValidationErrors(['rules.all.0.value']);
    $this->postJson('/segments', segmentForm(lines: $lines))->assertUnprocessable()->assertJsonValidationErrors(['rules.all.1.any.0.days']);

    expect(CurrentTenant::run(3, fn () => Segment::query()->count()))->toBe(0);
});

test('a Segment needs at least one condition to be saved, as the prototype\'s builder; the preview still counts none', function () {
    signInToTenant($this->tenant, ['marketer']);

    $this->postJson('/segments', segmentForm(lines: []))->assertUnprocessable()->assertJsonValidationErrors(['rules.all' => 'Add at least one condition.']);
    $this->postJson('/segments/preview', ['rules' => ['all' => []]])->assertOk();

    expect(CurrentTenant::run(3, fn () => Segment::query()->count()))->toBe(0);
});

test('the preview counts, reaches and averages lifetime spend; only staff who see personal data get the sample, with names from the CDP', function (string $role, bool $sample) {
    WarehouseMarts::refresh('2026-10-26', '2026-10-26T19:00:00Z');
    $named = Member::factory()->create(['tenant_id' => 3, 'first_name' => 'Aisyah', 'last_name' => 'Rahman']);
    WarehouseMarts::profile(['tenant_id' => 3, 'member_id' => $named->id, 'lifecycle_stage' => 'lapsing', 'last_visit_on' => '2026-09-01', 'consent_sms' => true, 'collected_total' => 4250]);
    WarehouseMarts::profile(['tenant_id' => 3, 'lifecycle_stage' => 'active']);
    WarehouseMarts::profile(['tenant_id' => 4, 'lifecycle_stage' => 'lapsing']);
    signInToTenant($this->tenant, [$role]);

    $response = $this->postJson('/segments/preview', segmentForm())->assertOk()->assertJson([
        'asOf' => '2026-10-26',
        'members' => 1,
        'reachable' => ['sms' => 1, 'email' => 0, 'whatsapp' => 0],
        'anyChannel' => 1,
        'averageSpend' => 4250,
        'outside' => null,
    ]);

    expect($response->json('sample'))->toBe($sample ? [[
        'id' => $named->id, 'name' => 'Aisyah Rahman', 'phone' => $named->phone,
        'lastVisitOn' => '2026-09-01', 'stage' => 'lapsing', 'visits' => 0, 'recentVisits' => 0, 'spend' => 4250, 'reachable' => true,
    ]] : null);
})->with([['admin', true], ['marketer', false]]);

test('the preview\'s sample is the 25 most recently seen of the matching Members (CDP prototype v1.1 `builder.html`)', function () {
    WarehouseMarts::refresh('2026-10-26', '2026-10-26T19:00:00Z');
    foreach (range(1, 27) as $day) {
        $member = Member::factory()->create(['tenant_id' => 3]);
        WarehouseMarts::profile(['tenant_id' => 3, 'member_id' => $member->id, 'lifecycle_stage' => 'lapsing', 'last_visit_on' => sprintf('2026-09-%02d', $day)]);
    }
    signInToTenant($this->tenant, ['admin']);

    $sample = $this->postJson('/segments/preview', segmentForm())->assertOk()->assertJson(['members' => 27])->json('sample');

    expect($sample)->toHaveCount(25)
        ->and($sample[0]['lastVisitOn'])->toBe('2026-09-27')
        ->and($sample[24]['lastVisitOn'])->toBe('2026-09-03');
});

test('a search lists the matching Members it finds, or, finding none, those outside with the condition that keeps them out and their own value', function () {
    WarehouseMarts::refresh('2026-10-26', '2026-10-26T19:00:00Z');
    $lapsing = Member::factory()->create(['tenant_id' => 3, 'first_name' => 'Aisyah', 'last_name' => 'Rahman']);
    $active = Member::factory()->create(['tenant_id' => 3, 'first_name' => 'Aina', 'last_name' => 'Tan']);
    $new = Member::factory()->create(['tenant_id' => 3, 'first_name' => 'Ainul', 'last_name' => 'Lee']);
    $gone = Member::factory()->create(['tenant_id' => 3, 'first_name' => 'Ainaa', 'last_name' => 'Wong']);
    WarehouseMarts::profile(['tenant_id' => 3, 'member_id' => $lapsing->id, 'lifecycle_stage' => 'lapsing']);
    WarehouseMarts::profile(['tenant_id' => 3, 'member_id' => $active->id, 'lifecycle_stage' => 'active']);
    WarehouseMarts::profile(['tenant_id' => 3, 'member_id' => $gone->id, 'lifecycle_stage' => 'lapsing', 'anonymised' => true]);
    signInToTenant($this->tenant, ['admin']);

    $found = $this->postJson('/segments/preview', [...segmentForm(), 'q' => 'aisyah'])->assertOk();
    expect(array_column($found->json('sample'), 'id'))->toBe([$lapsing->id])->and($found->json('outside'))->toBeNull()
        ->and($found->json('members'))->toBe(1);

    $outside = $this->postJson('/segments/preview', [...segmentForm(), 'q' => 'ain'])->assertOk();
    expect($outside->json('sample'))->toBe([])
        ->and(collect($outside->json('outside'))->mapWithKeys(fn (array $member): array => [$member['name'] => [$member['anonymised'], $member['line'], $member['condition']['fact'] ?? null, $member['value']]])->all())
        ->toEqualCanonicalizing([
            'Aina Tan' => [false, 0, 'lifecycle_stage', 'active'],
            'Ainul Lee' => [false, null, null, null],
            'Ainaa Wong' => [true, null, null, null],
        ]);

    $this->postJson('/segments/preview', [...segmentForm(), 'q' => 'a'])->assertOk()->assertJson(['outside' => null])->assertJsonCount(1, 'sample');
});

test('before the first refresh the preview has no facts to count', function () {
    signInToTenant($this->tenant, ['marketer']);

    $this->postJson('/segments/preview', segmentForm())->assertOk()
        ->assertExactJson(['asOf' => null, 'members' => null, 'reachable' => null, 'anyChannel' => null, 'averageSpend' => null, 'sample' => null, 'outside' => null]);
});

test('the builder offers the catalogue, the Tenant\'s outlets and the programme\'s tiers', function () {
    WarehouseMarts::refresh('2026-10-26');
    $member = WarehouseMarts::profile(['tenant_id' => 3]);
    WarehouseMarts::daily(['tenant_id' => 3, 'member_id' => $member['member_id'], 'business_date' => '2026-10-20', 'outlet_id' => 'HH-SS15']);
    signInToTenant($this->tenant, ['marketer']);

    $this->get('/segments/create')->assertInertia(fn ($page) => $page
        ->component('Segments/Edit')
        ->where('segment', null)
        ->where('asOf', '2026-10-26')
        ->where('choices.outlets', ['HH-SS15'])
        ->where('choices.tiers.0', ['code' => 'BRONZE', 'name' => 'Bronze'])
        ->where('catalogue.0.key', 'last_visit')
        ->where('catalogue.0.operators.0', ['key' => 'within', 'window' => 'required'])
        ->where('can.viewPersonal', false));
});

test('the list shows each Segment\'s latest version and who saved it, Genie for prebuilt, and its family (HITL 21)', function () {
    SyncPrebuiltSegments::forTenant(3);
    $user = signInToTenant($this->tenant, ['marketer']);
    $this->post('/segments', segmentForm());

    $this->get('/segments/library')->assertInertia(fn ($page) => $page
        ->component('Segments/Index')
        ->has('segments', 15)
        ->where('segments.2.name', 'Birthday This Month')
        ->where('segments.2.prebuilt', true)
        ->where('segments.2.savedBy', null)
        ->where('segments.2.family', 'loyalty')
        ->where('segments.6.name', 'Lapsed regulars')
        ->where('segments.6.family', null)
        ->where('segments.6.version', 1)
        ->where('segments.6.savedBy', $user->name)
        ->where('segments.6.rules', ['all' => [['fact' => 'lifecycle_stage', 'operator' => 'in', 'value' => ['at_risk', 'lapsing']]]])
        ->where('segments.6.archived', false));
});

test('All Segments counts the Campaigns that send to each one, cancelled sends aside, and shows its latest run\'s figures', function () {
    $user = signInToTenant($this->tenant, ['marketer']);
    WarehouseMarts::profile(['tenant_id' => 3, 'lifecycle_stage' => 'lapsing']);
    WarehouseMarts::profile(['tenant_id' => 3, 'lifecycle_stage' => 'active']);
    $this->post('/segments', segmentForm());
    $segment = onlySegment();
    WarehouseMarts::refresh('2026-10-26');
    $this->artisan(EvaluateSegments::class)->assertSuccessful();

    CurrentTenant::run(3, function () use ($segment, $user): void {
        foreach (['Win back' => BroadcastStatus::Sent, 'Nudge' => BroadcastStatus::Scheduled, 'Called off' => BroadcastStatus::Cancelled] as $name => $status) {
            $campaign = Campaign::query()->create(['name' => $name, 'created_by' => $user->id]);
            $campaign->broadcasts()->create([
                'tenant_id' => 3, 'segment_id' => $segment->id, 'segment_version_id' => $segment->latestVersion->id, 'send_at' => now(),
                'status' => $status, 'scheduled_by' => $user->id, 'channels' => [MessageChannel::Sms],
            ]);
        }
    });

    $this->get('/segments/library')->assertInertia(fn ($page) => $page
        ->where('segments.0.name', 'Lapsed regulars')
        ->where('segments.0.uses', 2)
        ->where('segments.0.members', 1)
        ->where('segments.0.share', 0.5)
        ->where('asOf', '2026-10-26'));

    $this->post("/segments/{$segment->id}/archive");

    // An archived Segment is no longer run, so it shows no figures.
    $this->get('/segments/library')->assertInertia(fn ($page) => $page
        ->where('segments.0.archived', true)
        ->where('segments.0.members', null)
        ->where('segments.0.share', null));
});

test('another Tenant\'s Segment is not found', function () {
    Tenant::factory()->create(['id' => 4]);
    $theirs = CurrentTenant::run(4, fn () => Segment::query()->create(['name' => 'Theirs']));
    signInToTenant($this->tenant, ['admin']);

    $this->get("/segments/{$theirs->id}")->assertNotFound();
    $this->post("/segments/{$theirs->id}/archive")->assertNotFound();
});
