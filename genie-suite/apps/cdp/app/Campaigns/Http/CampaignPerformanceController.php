<?php

namespace App\Campaigns\Http;

use App\Analytics\Http\AnalyticsPage;
use App\Analytics\Period;
use App\Automations\Automation;
use App\Campaigns\Campaign;
use App\Campaigns\CampaignMeasure;
use App\Campaigns\CampaignPerformance;
use Genie\Auth\Access\Entitlement;
use Genie\Auth\Access\Permission;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Campaign Performance (CDP prototype v1.1 `campaign-performance.html`; K9): what the Campaigns and Automations that
 * sent in the chosen dates did, against the period before. Analytics, read-only for everyone with `cdp.view`, from the
 * warehouse as of the last Closed Day, like the other analytics pages.
 *
 * Each figure card opens the figure's page (`members-messaged.html`, `response-rate.html`, `attributable-sales.html`,
 * `total-cost.html`, `overall-roi.html`): its trend against the period before, beside another figure or up to four
 * Campaigns and Automations (Compare campaigns, in the URL's `with`, which reloads `compared` only), and its
 * breakdown.
 */
final class CampaignPerformanceController
{
    public function index(Request $request, AnalyticsPage $page, CampaignPerformance $performance): Response
    {
        return Inertia::render('Campaigns/Performance', [
            ...$page->read($request, fn (Period $period): array => ['performance' => $performance->overview($period)]),
            ...$this->shared(),
        ]);
    }

    public function show(Request $request, CampaignMeasure $measure, AnalyticsPage $page, CampaignPerformance $performance): Response
    {
        $mobileApp = Gate::allows(Entitlement::MobileApp->value);

        return Inertia::render('Campaigns/Measure', [
            'measure' => $measure->value,
            'parts' => $measure->parts(),
            ...$page->read($request, fn (Period $period): array => [
                'reading' => $performance->measure($measure, $period, $mobileApp),
                'compareWith' => fn (): array => $performance->compareWith(),
                'compared' => fn (): array => $performance->compared($period, Period::picks($request)),
            ]),
            ...$this->shared(),
        ]);
    }

    /**
     * With nothing sent yet the page says so, and offers Add Campaign to staff who run them; without the Mobile App
     * there are no Vouchers, so neither the Voucher discount nor its ROI.
     *
     * @return array{hasCampaigns: bool, mobileApp: bool, canManage: bool}
     */
    private function shared(): array
    {
        return [
            'hasCampaigns' => Campaign::query()->exists() || Automation::query()->whereNotNull('first_fired_at')->exists(),
            'mobileApp' => Gate::allows(Entitlement::MobileApp->value),
            'canManage' => Gate::allows(Permission::ManageCampaigns->value),
        ];
    }
}
