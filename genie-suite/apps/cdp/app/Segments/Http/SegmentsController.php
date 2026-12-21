<?php

namespace App\Segments\Http;

use App\Analytics\BucketRules;
use App\Analytics\Http\AnalyticsPage;
use App\Analytics\Period;
use App\Analytics\Rhythm;
use App\Analytics\Stage;
use App\Customer\Loyalty\ProgrammeTiers;
use App\Http\BuilderHandoff;
use App\Models\User;
use App\Segments\DayPart;
use App\Segments\Fact;
use App\Segments\MatchingMembers;
use App\Segments\Operator;
use App\Segments\Rules;
use App\Segments\SaveSegment;
use App\Segments\Segment;
use App\Segments\SegmentComparison;
use App\Segments\SegmentFacts;
use App\Segments\SegmentTrend;
use App\Segments\SegmentVersion;
use App\Warehouse\FactsAsOf;
use Genie\Auth\Access\Entitlement;
use Genie\Auth\Access\Permission;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * All Segments (the *Library*, slice 12), a Segment's page and the builder (slice 8b), for staff with `segments.build`.
 * The live panel previews the rules as they are edited (D10): the count and reach for everyone, and a sample of
 * Members for staff who may see personal data. Prebuilt Segments open read-only, to duplicate (D7).
 */
final class SegmentsController
{
    /** The live panel's sample of matching Members (D10). */
    public const SAMPLE_SIZE = 25;

    /** The Segment page's Members tab lists this many (CDP hi-fi v1.0 `segment.html`). */
    public const PAGE_MEMBERS = 50;

    /** The builder lists this many of the latest versions. */
    private const VERSIONS_SHOWN = 20;

    /**
     * All Segments (CDP hi-fi v1.0 `all-segments.html`): every Segment, archived ones too, each with its rules, its
     * latest run's figures and how many Campaigns and Automations use it (SegmentUses). Few enough to send at once: the
     * page tabs, searches and sorts them itself.
     */
    public function index(SegmentComparison $comparison, SegmentUses $uses, ProgrammeTiers $tiers): Response
    {
        $segments = Segment::query()->with('latestVersion.user')->get()
            ->sortBy(fn (Segment $segment): string => mb_strtolower($segment->displayName()));
        $figures = $comparison->figures($segments);
        $used = $uses->counts($segments);

        return Inertia::render('Segments/Index', [
            'segments' => $segments->map(function (Segment $segment) use ($figures, $used): array {
                $archived = $segment->isArchived();
                $row = $figures['segments'][$segment->id];

                return [
                    'id' => $segment->id,
                    'name' => $segment->displayName(),
                    'description' => $segment->displayDescription(),
                    'prebuilt' => $segment->isPrebuilt(),
                    'family' => $segment->family()?->value,
                    'archived' => $archived,
                    'rules' => $segment->latestVersion->rules()->toArray(),
                    'version' => $segment->latestVersion->version,
                    'savedAt' => $segment->latestVersion->created_at->toIso8601String(),
                    'savedBy' => $segment->latestVersion->user?->name,
                    'uses' => $used[$segment->id],
                    // An archived Segment is no longer run: its last figures would read as today's.
                    'members' => $archived ? null : $row['members'],
                    'share' => $archived ? null : $row['share'],
                    'visitsPerMonth' => $archived ? null : $row['visitsPerMonth'],
                    'spendPerVisit' => $archived ? null : $row['spendPerVisit'],
                    'salesPerMonth' => $archived ? null : $row['salesPerMonth'],
                    'mainDayPart' => $archived ? null : $row['mainDayPart'],
                    'mainChannels' => $archived ? null : $row['mainChannels'],
                ];
            })->values()->all(),
            'asOf' => $figures['asOf'],
            'unavailable' => $figures['unavailable'],
            'tiers' => collect($tiers->current())->pluck('name', 'code')->all(),
            'mobileApp' => Gate::allows(Entitlement::MobileApp->value),
        ]);
    }

    /**
     * A new Segment, filled in with a stage's, a Rhythm's or a tier's rules and a suggested name when the customer
     * analytics' *Save as Segment* opens it (slice 12, D10), or a copy of a Segment when its Duplicate opens it
     * (`?copy=`, CDP prototype v1.1 `builder.html`): its rules and description, named "Copy of …". Staff save it here,
     * so a mis-click or an abandoned copy leaves no Segment behind. A tier the programme no longer has is left out.
     */
    public function create(Request $request, SegmentFacts $facts, ProgrammeTiers $tiers): Response
    {
        // Saved in a tab a Campaign builder opened: the done card (W8).
        $done = BuilderHandoff::done($request, 'segment', function (int $id): ?array {
            $segment = Segment::query()->find($id);

            return $segment === null ? null : ['name' => $segment->displayName()];
        });

        if ($done !== null) {
            return $done;
        }

        $copy = $request->integer('copy') > 0 ? Segment::query()->with('latestVersion')->find($request->integer('copy')) : null;

        if ($copy !== null) {
            return Inertia::render('Segments/Edit', [
                'segment' => null,
                'copyOf' => ['id' => $copy->id, 'name' => $copy->displayName(), 'description' => $copy->displayDescription()],
                'rules' => $copy->latestVersion->rules()->toArray(),
                'suggestedName' => SaveSegment::copyName($copy->displayName()),
                'versions' => [],
                ...$this->builder($facts, $tiers),
            ]);
        }

        $stage = Stage::tryFrom((string) $request->query('stage'));
        $rhythm = Rhythm::tryFrom((string) $request->query('rhythm'));
        $tier = collect($tiers->current())->firstWhere('code', (string) $request->query('tier'));
        $bucket = $stage !== null || $rhythm !== null || $tier !== null;

        return Inertia::render('Segments/Edit', [
            'segment' => null,
            'rules' => $bucket ? BucketRules::rules($stage, $rhythm, $tier['code'] ?? null)->toArray() : ['all' => []],
            'suggestedName' => $bucket ? BucketRules::name($stage, $rhythm, $tier['name'] ?? null) : null,
            'versions' => [],
            ...$this->builder($facts, $tiers),
        ]);
    }

    public function store(SaveSegmentRequest $request, SaveSegment $save, SegmentFacts $facts): RedirectResponse
    {
        $segment = $save->create($request->segmentName(), $request->segmentDescription(), $request->segmentRules(), $this->user($request), $request->copyOf());

        return BuilderHandoff::made($request, 'segments.create', $segment->id)
            ?? to_route('segments.show', $segment)->with('status', $this->saved($request, $facts)
                ?? __('Segment saved as version :version.', ['version' => 1]));
    }

    /**
     * A Segment's page (CDP prototype v1.1 `segment.html`): its header's links (Family, Members, Used In, Rule); its
     * rule, Segment Trend over the period, the Campaigns and Automation that use it and who is in it by tier or channel
     * (Overview); or the Members who match today (Members). Each tab reads only what it shows. The warehouse is another
     * database: when it cannot be read the page still opens.
     */
    public function show(Request $request, Segment $segment, AnalyticsPage $page, SegmentTrend $trend, SegmentFacts $facts, MatchingMembers $matching, SegmentUses $uses, ProgrammeTiers $tiers): Response
    {
        $tab = $request->query('tab') === 'members' ? 'members' : 'overview';
        $version = $segment->latestVersion;
        $rules = $version->rules();
        $personal = Gate::allows(Permission::ViewMemberPersonalData->value);

        $read = $page->read($request, function (Period $period, FactsAsOf $asOf) use ($tab, $segment, $rules, $facts, $trend, $matching, $personal): array {
            // The header's Members, and their share of all the Tenant's Members, as the Members tab counts them. The
            // Members tab also says how many of them a channel reaches, as the builder's Can Be Messaged.
            $tally = $tab === 'members' ? $facts->tally($rules, $asOf->date) : null;
            $members = $tally === null ? $facts->count($rules, $asOf->date) : $tally['members'];
            $everyone = $facts->count(Rules::everyone(), $asOf->date);
            $size = ['members' => $members, 'share' => $everyone === 0 ? null : $members / $everyone];

            return $tab === 'overview'
                ? [
                    'size' => $size,
                    'trend' => $trend->read($segment, $period),
                    'breakdown' => [
                        'tier' => $facts->breakdown($rules, $asOf->date, 'tier'),
                        'channel' => $facts->breakdown($rules, $asOf->date, 'main_channel'),
                    ],
                ]
                : [
                    'size' => $size,
                    'members' => [
                        'total' => $members,
                        'reachable' => $tally === null ? 0 : $tally['anyChannel'],
                        'rows' => $personal ? $matching->sample($rules, $asOf->date, self::PAGE_MEMBERS) : null,
                    ],
                ];
        });

        return Inertia::render('Segments/Show', [
            'segment' => [
                'id' => $segment->id,
                'name' => $segment->displayName(),
                'description' => $segment->displayDescription(),
                'prebuilt' => $segment->isPrebuilt(),
                'archived' => $segment->isArchived(),
                'version' => $version->version,
                'family' => $segment->family()?->value,
            ],
            'rules' => $rules->toArray(),
            'tab' => $tab,
            'usedIn' => $uses->of($segment),
            'tiers' => $tiers->current(),
            'can' => [
                'viewPersonal' => $personal,
                'useInCampaign' => Gate::allows(Permission::ManageCampaigns->value) && ! $segment->isArchived(),
            ],
            ...$read,
        ]);
    }

    public function edit(Segment $segment, SegmentFacts $facts, ProgrammeTiers $tiers): Response
    {
        $versions = $segment->versions()->with('user')->orderByDesc('version')->limit(self::VERSIONS_SHOWN)->get();

        return Inertia::render('Segments/Edit', [
            'segment' => [
                'id' => $segment->id,
                'name' => $segment->displayName(),
                'description' => $segment->displayDescription(),
                'prebuilt' => $segment->isPrebuilt(),
                'archived' => $segment->isArchived(),
            ],
            'rules' => $versions->first()->rules()->toArray(),
            'versions' => $versions->map(fn (SegmentVersion $version): array => [
                'version' => $version->version,
                'by' => $version->user?->name,
                'at' => $version->created_at->toIso8601String(),
            ])->all(),
            ...$this->builder($facts, $tiers),
        ]);
    }

    public function update(SaveSegmentRequest $request, Segment $segment, SaveSegment $save, SegmentFacts $facts): RedirectResponse
    {
        abort_if($segment->isPrebuilt() || $segment->isArchived(), 403);

        $before = $segment->latestVersion->version;
        $version = $save->update($segment, $request->segmentName(), $request->segmentDescription(), $request->segmentRules(), $this->user($request));

        return to_route('segments.show', $segment)->with('status', $this->saved($request, $facts) ?? ($version === $before
            ? __('Segment saved. The rules did not change, so it stays at version :version.', ['version' => $version])
            : __('Segment saved as version :version.', ['version' => $version])));
    }

    public function archive(Request $request, Segment $segment, SaveSegment $save): RedirectResponse
    {
        abort_if($segment->isPrebuilt(), 403);

        $save->archive($segment, true, $this->user($request));

        return to_route('segments.library')->with('status', __('Segment archived.'));
    }

    public function restore(Request $request, Segment $segment, SaveSegment $save): RedirectResponse
    {
        abort_if($segment->isPrebuilt(), 403);

        if ($segment->isArchived() && SaveSegment::nameTaken($segment->name)) {
            return back()->with('error', __('You already have a Segment named :name. Rename it, then restore this one.', ['name' => $segment->name]));
        }

        $save->archive($segment, false, $this->user($request));

        return to_route('segments.show', $segment)->with('status', __('Segment restored.'));
    }

    /**
     * The live panel (D10): computed on each request, never stored. With a search, the sample is the matching Members
     * it finds; when it finds none, up to three it finds outside the Segment, each with the first rule line that keeps
     * them out (CDP hi-fi v1.0 `builder.html`, "Check a Member").
     */
    public function preview(PreviewSegmentRequest $request, SegmentFacts $facts, MatchingMembers $matching): JsonResponse
    {
        $rules = $request->segmentRules();
        $search = $request->search();

        try {
            $asOf = FactsAsOf::latest();

            if ($asOf === null) {
                return response()->json(['asOf' => null, 'members' => null, 'reachable' => null, 'anyChannel' => null, 'averageSpend' => null, 'sample' => null, 'outside' => null]);
            }

            $tally = $facts->tally($rules, $asOf->date);
            $personal = Gate::allows(Permission::ViewMemberPersonalData->value);
            $found = $personal && $search !== null ? $matching->search($search) : null;
            $sample = $personal ? $matching->sample($rules, $asOf->date, self::SAMPLE_SIZE, $found) : null;
            $outside = $found !== null && $sample === [] ? $matching->outside($rules, $asOf->date, $found) : null;
        } catch (QueryException $exception) {
            report($exception);

            return response()->json(['message' => __('The Member facts could not be read just now. Try again in a moment.')], 503);
        }

        return response()->json([
            'asOf' => $asOf->date->toDateString(),
            'members' => $tally['members'],
            'reachable' => $tally['reachable'],
            'anyChannel' => $tally['anyChannel'],
            'averageSpend' => $tally['averageSpend'],
            'sample' => $sample,
            'outside' => $outside,
        ]);
    }

    /**
     * What the builder offers: the catalogue, the values found in the Tenant's facts (D11), and the as-of date.
     *
     * @return array<string, mixed>
     */
    private function builder(SegmentFacts $facts, ProgrammeTiers $tiers): array
    {
        try {
            $asOf = FactsAsOf::latest();
            $choices = $facts->choices();
        } catch (QueryException $exception) {
            report($exception);
            [$asOf, $choices] = [null, ['outlets' => [], 'channels' => [], 'orderTypes' => []]];
        }

        return [
            'catalogue' => array_map(fn (Fact $fact): array => [
                'key' => $fact->value,
                'operators' => array_map(fn (Operator $operator): array => [
                    'key' => $operator->value,
                    'window' => strtolower($fact->window($operator)->name),
                ], $fact->operators()),
                'maxDays' => $fact->maxDays(),
                'maxNumber' => $fact->maxNumber(),
            ], Fact::cases()),
            'presetDays' => Fact::PRESET_DAYS,
            'choices' => [
                ...$choices,
                'stages' => Fact::STAGES,
                'dayParts' => array_column(DayPart::cases(), 'value'),
                'consentChannels' => Fact::CHANNELS,
                'tiers' => $tiers->current(),
            ],
            'asOf' => $asOf?->date->toDateString(),
            'can' => ['viewPersonal' => Gate::allows(Permission::ViewMemberPersonalData->value)],
        ];
    }

    /**
     * A save's toast, new or edited (CDP prototype v1.1 `builder.html`): the Segment, and how many Members its saved
     * rules match today, as its page counts them. Null before the first nightly build, or when the warehouse cannot be
     * read just now: the toast then gives the version saved.
     */
    private function saved(SaveSegmentRequest $request, SegmentFacts $facts): ?string
    {
        try {
            $asOf = FactsAsOf::latest();
            $members = $asOf === null ? null : $facts->count($request->segmentRules(), $asOf->date);
        } catch (QueryException $exception) {
            report($exception);

            return null;
        }

        return $members === null ? null : trans_choice(
            '{1} Segment :name saved; 1 member matches today|[0,*] Segment :name saved; :count members match today',
            $members,
            ['name' => $request->segmentName(), 'count' => number_format($members)],
        );
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
