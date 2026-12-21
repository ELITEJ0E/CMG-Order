<?php

namespace App\Analytics\Http;

use App\Analytics\AcquisitionFunnel;
use App\Analytics\BucketRules;
use App\Analytics\JoinCohorts;
use App\Analytics\Lifecycle;
use App\Analytics\MemberMeasure;
use App\Analytics\MemberMeasures;
use App\Analytics\MemberSlips;
use App\Analytics\OutletChoice;
use App\Analytics\Period;
use App\Analytics\RecencyDistribution;
use App\Analytics\Rhythm;
use App\Customer\Loyalty\ProgrammeTerms;
use App\Customer\Orders\OrderNames;
use Genie\Auth\Access\Entitlement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Member Trends and the Recency Distribution (slice 12), for everyone with `cdp.view` (D11): totals only, never a
 * Member. A band's row on either opens its drawer (`RecencyBandController`, v1.1 gaps W20), which names the tiers by
 * the programme's names, so both pages carry them.
 */
final class LifecycleController
{
    /**
     * Member Trends. New Members and the Second-Order Rate follow the outlets picked, by where each Member joined
     * (HITL 16); the rest are the brand's.
     */
    public function index(Request $request, AnalyticsPage $page, Lifecycle $lifecycle, JoinCohorts $cohorts, OutletChoice $outlets, OrderNames $names, ProgrammeTerms $programme): Response
    {
        return Inertia::render('Lifecycle/Index', [
            ...$page->read($request, function (Period $period) use ($request, $lifecycle, $cohorts, $outlets, $names): array {
                $choice = $this->outlets($request, $outlets, $names);

                return [
                    ...$lifecycle->stages($period),
                    'outlets' => $choice,
                    'trends' => $lifecycle->trends($period, Gate::allows(Entitlement::MobileApp->value), $choice['picked']),
                    'cohorts' => $cohorts->latest($period->end, $period->firstOrderOn),
                ];
            }),
            'tierNames' => self::tierNames($programme),
        ]);
    }

    /**
     * The Acquisition Funnel's page (HITL 3 group A, A2), opened from Member Trends' card: the funnel against the period
     * before, then Member Share of Orders by outlet and by order channel, and with the Mobile App App Use the same way
     * (HITL 14). The outlets' names are the POS's, once it sends them.
     */
    public function funnel(Request $request, AnalyticsPage $page, AcquisitionFunnel $funnel, OrderNames $names): Response
    {
        return Inertia::render('Lifecycle/Funnel', $page->read($request, fn (Period $period): array => [
            'funnel' => $reading = $funnel->read($period, Gate::allows(Entitlement::MobileApp->value)),
            'outletNames' => $names->of(array_values(array_unique([
                ...array_column($reading['breakdown']['outlet'], 'key'),
                ...array_column($reading['appUse']['outlet'] ?? [], 'key'),
            ])))['outlets'],
        ]));
    }

    /**
     * A Member Trends figure's page (HITL 3 group A, A2), opened from its card: the figure day by day against the
     * period before, the lines it can be set beside, and its breakdown. The tiers' names are the programme's; the
     * outlets' are the POS's, once it sends them. New Members' and the Second-Order Rate's pages offer the Outlets
     * filter and follow it; the others keep the pick only to take it back to Member Trends.
     */
    public function measure(Request $request, MemberMeasure $measure, AnalyticsPage $page, MemberMeasures $measures, ProgrammeTerms $programme, OutletChoice $outlets, OrderNames $names): Response
    {
        $tiers = $programme->current()['tiers'];

        return Inertia::render('Lifecycle/Measure', [
            'measure' => $measure->value,
            'parts' => $measure->parts(),
            ...$page->read($request, function (Period $period) use ($request, $measure, $measures, $tiers, $outlets, $names): array {
                $choice = $this->outlets($request, $outlets, $names);
                $reading = $measures->read($measure, $period, array_column($tiers, 'code'), $measure->followsOutlets() ? $choice['picked'] : null);

                return [
                    'outlets' => $choice,
                    'reading' => $reading,
                    'outletNames' => in_array('outlet', $measure->parts(), true)
                        ? $names->of(array_column($reading['breakdown']['outlet'], 'key'))['outlets']
                        : [],
                ];
            }),
            'followsOutlets' => $measure->followsOutlets(),
            'tierNames' => array_column($tiers, 'name', 'code'),
        ]);
    }

    /**
     * Members by Recency Band over the period (the whole base, each band's row opening its drawer), then Members by days
     * quiet on the as-of date, for one Rhythm or all, on days or on multiples of the usual gap; then Where Members Slip,
     * by the outlet they joined at and by order channel (HITL 19). The outlets' names are the POS's, once it sends them.
     */
    public function recency(Request $request, AnalyticsPage $page, Lifecycle $lifecycle, RecencyDistribution $distribution, BucketRules $buckets, MemberSlips $slips, OrderNames $names, ProgrammeTerms $programme): Response
    {
        $rhythm = Rhythm::tryFrom((string) $request->query('rhythm'));
        // On multiples of the usual gap unless days are asked for, as the prototype opens (`recency-detail.html`).
        $axis = $request->query('axis') === 'days' ? 'days' : 'gap';
        $binDays = (int) $request->query('bin', (string) RecencyDistribution::DEFAULT_BIN_DAYS);

        return Inertia::render('Lifecycle/Recency', [
            ...$page->read($request, fn (Period $period): array => [
                ...$lifecycle->stages($period),
                'distribution' => $axis === 'gap'
                    ? $distribution->byGap($period->end, $rhythm)
                    : $distribution->byDays($period->end, $rhythm, $binDays),
                'rhythmCounts' => $distribution->rhythmCounts($period->end),
                'slips' => $slipping = $slips->read($period),
                'outletNames' => $names->of(array_column($slipping['outlet'], 'key'))['outlets'],
            ]),
            'filters' => [
                'rhythm' => $rhythm?->value,
                'axis' => $axis,
                'bin' => in_array($binDays, RecencyDistribution::BIN_DAYS, true) ? $binDays : RecencyDistribution::DEFAULT_BIN_DAYS,
            ],
            'options' => [
                'rhythms' => array_map(fn (Rhythm $option): array => ['key' => $option->value, 'label' => $option->label()], Rhythm::cases()),
                'bins' => RecencyDistribution::BIN_DAYS,
            ],
            'tierNames' => self::tierNames($programme),
            'rhythmSegment' => $rhythm === null || ! AnalyticsPage::canBuild() ? null : $buckets->link(null, $rhythm),
        ]);
    }

    /**
     * The outlets to pick from and those picked in the URL's `outlets`.
     *
     * @return array{options: list<array{id: string, name: string}>, picked: list<string>|null}
     */
    private function outlets(Request $request, OutletChoice $outlets, OrderNames $names): array
    {
        return $outlets->read($request->query('outlets'), fn (array $ids): array => $names->of($ids)['outlets']);
    }

    /**
     * The programme's tier names by code.
     *
     * @return array<string, string>
     */
    private static function tierNames(ProgrammeTerms $programme): array
    {
        return array_column($programme->current()['tiers'], 'name', 'code');
    }
}
