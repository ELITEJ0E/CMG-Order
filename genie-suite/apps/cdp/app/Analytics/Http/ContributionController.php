<?php

namespace App\Analytics\Http;

use App\Analytics\Contribution;
use App\Analytics\OutletChoice;
use App\Analytics\Period;
use App\Customer\Loyalty\ProgrammeTerms;
use App\Customer\Orders\OrderNames;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Member Contribution (CDP hi-fi v1.0 `contribution.html`; HITL 3 group A, A3), for everyone with `cdp.view`: how much
 * of the business comes from Members, and how Members spend against guests, at the outlets picked. Each figure card
 * opens its page (`member-share.html`, `member-sales.html`, `guest-sales.html`, `member-aov.html`): the figure day by
 * day against the period before, the lines it can be set beside, and its breakdown. Ordering Habits' Member Orders
 * (`member-orders.html`) is one more of them. Totals only, never a Member.
 */
final class ContributionController
{
    /** A figure page's slug, the prototype's file name. */
    public const array MEASURES = ['member-share', 'member-sales', 'guest-sales', 'member-aov'];

    public function index(Request $request, AnalyticsPage $page, Contribution $contribution, OutletChoice $outlets, OrderNames $names): Response
    {
        return Inertia::render('Orders/Contribution', $this->read($request, $page, $contribution, $outlets, $names));
    }

    public function measure(Request $request, string $measure, AnalyticsPage $page, Contribution $contribution, OutletChoice $outlets, OrderNames $names, ProgrammeTerms $programme): Response
    {
        return Inertia::render('Orders/ContributionMeasure', [
            'measure' => $measure,
            ...$this->read($request, $page, $contribution, $outlets, $names),
            'tierNames' => array_column($programme->current()['tiers'], 'name', 'code'),
        ]);
    }

    /**
     * The period, the outlets to pick from and those picked, and the reading for them.
     *
     * @return array<string, mixed>
     */
    private function read(Request $request, AnalyticsPage $page, Contribution $contribution, OutletChoice $outlets, OrderNames $names): array
    {
        return $page->read($request, function (Period $period) use ($request, $contribution, $outlets, $names): array {
            $choice = $outlets->read($request->query('outlets'), fn (array $ids): array => $names->of($ids)['outlets']);
            $reading = $contribution->read($period, $choice['picked']);

            return [
                'outlets' => $choice,
                'contribution' => $reading,
                'outletNames' => $names->of(array_column($reading['breakdown']['outlet'], 'key'))['outlets'],
            ];
        });
    }
}
