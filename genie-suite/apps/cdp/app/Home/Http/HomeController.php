<?php

namespace App\Home\Http;

use App\Analytics\Contribution;
use App\Analytics\Http\AnalyticsPage;
use App\Analytics\Lifecycle;
use App\Analytics\OutletChoice;
use App\Analytics\Period;
use App\Campaigns\CampaignPerformance;
use App\Customer\BusinessDay;
use App\Customer\Orders\OrderNames;
use App\Home\Events;
use App\Home\RecentRecords;
use Genie\Auth\Access\Entitlement;
use Genie\Auth\Access\Permission;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Home (CDP hi-fi v1.0 `home.html`; HITL 3 group A, A5), for everyone with `cdp.view`: a greeting with the shortcuts
 * the person may use, then the figures a marketing head checks each week, each the module's own card (one card, one
 * definition): Member Trends' Active Members and Lapsing, brand-wide, Member Contribution's Member Share of Sales, at
 * the outlets picked, and Campaign Performance's Overall ROI, brand-wide (v1.1 `home.html`; Campaigns are built, so
 * HITL 3's pause no longer holds). Then Coming Up, this week and the next events, which opens
 * the Calendar, and Jump Back In, the records the person opened last.
 */
final class HomeController
{
    public function index(Request $request, AnalyticsPage $page, Lifecycle $lifecycle, Contribution $contribution, OutletChoice $outlets, OrderNames $names, Events $events, RecentRecords $recent, CampaignPerformance $campaigns): Response
    {
        return Inertia::render('Home', [
            'today' => BusinessDay::today()->toDateString(),
            'shortcuts' => self::shortcuts(),
            'events' => $events->around(BusinessDay::today()),
            'recent' => $recent->of($request->user()->getAuthIdentifier()),
            ...$page->read($request, function (Period $period) use ($request, $lifecycle, $contribution, $outlets, $names, $campaigns): array {
                $choice = $outlets->read($request->query('outlets'), fn (array $ids): array => $names->of($ids)['outlets']);

                return [
                    'outlets' => $choice,
                    'stages' => $lifecycle->stages($period)['stages'],
                    'contribution' => $contribution->figures($period, $choice['picked']),
                    'campaigns' => $campaigns->headline($period),
                ];
            }),
        ]);
    }

    /**
     * The Calendar (CDP hi-fi `calendar.html`), reached from Coming Up: the same events over five weeks from this
     * week's Monday, as a month grid with the agenda beside it. The day and the search picked are the page's own, in
     * its address; a day outside the weeks is dropped from it.
     */
    public function calendar(Request $request, Events $events): Response|RedirectResponse
    {
        // A day outside the five weeks, or no day at all, picks nothing: drop it from the address, keeping the search.
        $day = $request->query('d');

        if ($day !== null) {
            [$from, $to] = Events::window(BusinessDay::today());

            if (! is_string($day) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) || $day < $from->toDateString() || $day > $to->toDateString()) {
                return redirect()->route('calendar', $request->except('d'));
            }
        }

        return Inertia::render('Calendar', [
            'today' => BusinessDay::today()->toDateString(),
            'events' => $events->around(BusinessDay::today()),
        ]);
    }

    /**
     * The shortcuts the person may open, in the prototype's order (v1.1 `home.html` `SC`, `SC2`): those on the greeting
     * card, then the rest All Shortcuts lists. A new Banner or Pop-up as Banners and Pop-ups' own routes allow it.
     *
     * @return list<string>
     */
    private static function shortcuts(): array
    {
        return array_keys(array_filter([
            'campaign' => Gate::allows(Permission::ManageCampaigns->value),
            'voucher' => Gate::allows(Entitlement::MobileApp->value) && Gate::allows(Permission::ManageVouchersAndRewards->value),
            'segment' => Gate::allows(Permission::BuildSegments->value),
            'broadcast' => Gate::allows(Permission::ManageCampaigns->value),
            'banner' => Gate::allows(Permission::ManageCampaigns->value),
            'import' => Gate::allows('importMembers'),
        ]));
    }
}
