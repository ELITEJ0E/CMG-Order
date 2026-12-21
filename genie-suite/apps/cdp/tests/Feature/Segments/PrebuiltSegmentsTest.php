<?php

use App\Automations\AutomationTrigger;
use App\Models\Tenant;
use App\Segments\PrebuiltSegments;
use App\Segments\Segment;
use App\Segments\SegmentFacts;
use App\Segments\SegmentFamily;
use App\Segments\SegmentVersion;
use App\Segments\SyncPrebuiltSegments;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Genie\Auth\Testing\FakeKeycloak;
use Tests\Support\WarehouseMarts;

beforeEach(function () {
    Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    Tenant::factory()->create(['id' => 4, 'name' => 'Kopi Corner']);
});

/**
 * The Tenant's Prebuilt Segments: key => [latest version, archived].
 *
 * @return array<string, array{int, bool}>
 */
function prebuiltOf(int $tenantId): array
{
    return CurrentTenant::run($tenantId, fn (): array => Segment::query()->whereNotNull('prebuilt_key')->with('latestVersion')->orderBy('id')->get()
        ->mapWithKeys(fn (Segment $segment): array => [$segment->prebuilt_key => [$segment->latestVersion->version, $segment->isArchived()]])->all());
}

test('the sync gives every Tenant Genie\'s first set at version 1, and changes nothing when run again', function () {
    $this->artisan('segments:sync-prebuilt')->assertSuccessful();

    $firstSet = [
        'weekly_regulars', 'fortnightly_regulars', 'monthly_regulars', 'occasional_visitors', 'new_joiners',
        'lapsing', 'dormant', 'single_outlet_loyalists', 'birthday_this_month', 'incomplete_profile',
        'active_members', 'all_consented_members', 'orders_at_tea', 'new_members_one_order',
    ];

    foreach ([3, 4] as $tenantId) {
        expect(prebuiltOf($tenantId))->toBe(array_fill_keys($firstSet, [1, false]));
    }

    $weekly = CurrentTenant::run(3, fn () => Segment::query()->where('prebuilt_key', 'weekly_regulars')->first());
    expect($weekly->name)->toBe('Weekly Regulars')->and($weekly->created_by)->toBeNull();

    expect(SyncPrebuiltSegments::forTenant(3))->toBe(0)
        ->and(CurrentTenant::run(3, fn () => SegmentVersion::query()->count()))->toBe(14);
});

test('a changed definition adds a version, a removed key is archived, and a key that comes back is restored', function () {
    SyncPrebuiltSegments::forTenant(3);
    CurrentTenant::run(3, function () {
        // As if an earlier release had defined weekly regulars differently, and had a Segment it no longer has.
        $weekly = Segment::query()->where('prebuilt_key', 'weekly_regulars')->first();
        $weekly->versions()->create(['tenant_id' => 3, 'version' => 2, 'rules' => ['all' => [['fact' => 'usual_gap_days', 'operator' => 'lte', 'value' => 6]]], 'created_at' => now()]);
        $retired = Segment::query()->create(['name' => 'Retired', 'prebuilt_key' => 'retired']);
        $retired->versions()->create(['tenant_id' => 3, 'version' => 1, 'rules' => ['all' => []], 'created_at' => now()]);
        Segment::query()->where('prebuilt_key', 'dormant')->update(['archived_at' => now()]);
    });

    expect(SyncPrebuiltSegments::forTenant(3))->toBe(3);

    $segments = prebuiltOf(3);
    expect($segments['weekly_regulars'])->toBe([3, false])
        ->and($segments['retired'])->toBe([1, true])
        ->and($segments['dormant'])->toBe([1, false])
        ->and(CurrentTenant::run(3, fn () => Segment::query()->where('prebuilt_key', 'weekly_regulars')->first()->rules()->toArray()))
        ->toBe(PrebuiltSegments::definitions()['weekly_regulars']->toArray());

    expect(SyncPrebuiltSegments::forTenant(3))->toBe(0);
});

test('a Tenant new to the CDP gets the Prebuilt Segments at its first sign-in, and only then', function () {
    signInThroughKeycloak(FakeKeycloak::claims(tenantId: 77, tenantName: 'Nasi Co'))->assertRedirect('/');

    expect(prebuiltOf(77))->toHaveCount(14);

    CurrentTenant::run(77, fn () => Segment::query()->where('prebuilt_key', 'lapsing')->update(['archived_at' => now()]));
    $this->post('/logout');
    signInThroughKeycloak(FakeKeycloak::claims(tenantId: 77, tenantName: 'Nasi Co'));

    expect(prebuiltOf(77)['lapsing'])->toBe([1, true]);
});

test('every definition is valid, and every key has a name and a description in English, Malay and Chinese', function () {
    $definitions = PrebuiltSegments::definitions();

    expect($definitions)->toHaveCount(14);
    // Added while translations are paused: Malay and Chinese show its English name until they resume.
    $untranslated = ['incomplete_profile', 'active_members', 'all_consented_members', 'orders_at_tea', 'new_members_one_order'];

    foreach (array_keys($definitions) as $key) {
        foreach (['en', 'ms', 'zh_CN'] as $locale) {
            expect(PrebuiltSegments::name($key, $locale))->toBeString()->not->toBeEmpty()
                ->and(PrebuiltSegments::description($key, $locale))->toBeString()->not->toBeEmpty();
        }

        if (! in_array($key, $untranslated, true)) {
            expect(PrebuiltSegments::name($key, 'ms'))->not->toBe(PrebuiltSegments::name($key, 'en'));
        }
    }
});

test('the Rhythm Prebuilt Segments are each one Visit Cadence (CDP prototype v1.1 `builder.html`)', function () {
    $rules = fn (string $key): array => PrebuiltSegments::definitions()[$key]->toArray();

    expect($rules('weekly_regulars'))->toBe(['all' => [['fact' => 'visit_cadence', 'operator' => 'in', 'value' => ['weekly']]]])
        ->and($rules('fortnightly_regulars'))->toBe(['all' => [['fact' => 'visit_cadence', 'operator' => 'in', 'value' => ['fortnightly']]]])
        ->and($rules('monthly_regulars'))->toBe(['all' => [['fact' => 'visit_cadence', 'operator' => 'in', 'value' => ['monthly']]]])
        ->and($rules('occasional_visitors'))->toBe(['all' => [['fact' => 'visit_cadence', 'operator' => 'in', 'value' => ['occasional']]]]);
});

test('Genie gives every Prebuilt Segment the prototype\'s family (HITL 21)', function () {
    expect(collect(array_keys(PrebuiltSegments::definitions()))->mapWithKeys(fn (string $key): array => [$key => PrebuiltSegments::family($key)])->all())->toBe([
        'weekly_regulars' => SegmentFamily::Rhythm,
        'fortnightly_regulars' => SegmentFamily::Rhythm,
        'monthly_regulars' => SegmentFamily::Rhythm,
        'occasional_visitors' => SegmentFamily::Rhythm,
        'new_joiners' => SegmentFamily::Lifecycle,
        'lapsing' => SegmentFamily::Lifecycle,
        'dormant' => SegmentFamily::Lifecycle,
        'single_outlet_loyalists' => SegmentFamily::Location,
        'birthday_this_month' => SegmentFamily::Loyalty,
        'incomplete_profile' => SegmentFamily::DataQuality,
        // v1.1's goal Segments (CP-9), in its families.
        'active_members' => SegmentFamily::Lifecycle,
        'all_consented_members' => SegmentFamily::Lifecycle,
        'orders_at_tea' => SegmentFamily::Value,
        'new_members_one_order' => SegmentFamily::Lifecycle,
    ])->and(PrebuiltSegments::family('gone'))->toBeNull();
});

test('the goals\' own Prebuilt Segments find their Members: Active members, All consented members, Orders at Tea, New members with one order (CP-9)', function () {
    WarehouseMarts::fresh();
    $member = function (string $name, array $facts = []): string {
        return WarehouseMarts::profile(['tenant_id' => 3, 'member_id' => "{$name}-0000", ...$facts])['member_id'];
    };
    $active = $member('active', ['lifecycle_stage' => 'active', 'consent_push' => true]);
    WarehouseMarts::daily(['tenant_id' => 3, 'member_id' => $active, 'business_date' => '2026-10-20', 'visits' => 2]);
    $once = $member('once', ['lifecycle_stage' => 'active', 'consent_sms' => true, 'main_day_part' => 'tea']);
    WarehouseMarts::daily(['tenant_id' => 3, 'member_id' => $once, 'business_date' => '2026-10-20']);
    $member('lapsing', ['lifecycle_stage' => 'lapsing', 'consent_whatsapp' => true, 'main_day_part' => 'lunch']);
    $member('silent', ['consent_email' => true, 'main_day_part' => 'tea']);
    // v1.1's SEG-041: joined in the last 90 days, with at most one Visit.
    $member('first', ['joined_on' => '2026-08-01', 'visits_total' => 1]);
    $member('second', ['joined_on' => '2026-10-01', 'visits_total' => 2]);
    $member('joined', ['joined_on' => '2026-10-25']);
    $member('earlier', ['joined_on' => '2026-07-27', 'visits_total' => 1]);

    $matching = fn (string $key): array => CurrentTenant::run(3, fn (): array => array_map(
        fn (string $id): string => substr($id, 0, -5),
        app(SegmentFacts::class)->memberIds(PrebuiltSegments::definitions()[$key], CarbonImmutable::parse('2026-10-26')),
    ));

    expect($matching('active_members'))->toBe(['active'])
        ->and($matching('all_consented_members'))->toBe(['active', 'lapsing', 'once'])
        ->and($matching('orders_at_tea'))->toBe(['once', 'silent'])
        ->and($matching('new_members_one_order'))->toBe(['first', 'joined']);
});

test('the First order trigger reaches New members with one order, as v1.1\'s AUTO_SEG maps it', function () {
    expect(AutomationTrigger::FirstOrder->prebuiltSegment())->toBe('new_members_one_order')
        ->and(PrebuiltSegments::name('new_members_one_order'))->toBe('New members with one order');
});
