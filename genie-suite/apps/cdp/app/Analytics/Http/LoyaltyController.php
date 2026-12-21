<?php

namespace App\Analytics\Http;

use App\Analytics\BucketRules;
use App\Analytics\Loyalty;
use App\Analytics\LoyaltyMeasures;
use App\Analytics\Period;
use App\Customer\Loyalty\PointEntry;
use App\Customer\Loyalty\ProgrammeTerms;
use Genie\Auth\Access\Entitlement;
use Genie\Auth\Access\Permission;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Loyalty Performance (slice 12, D2; CDP hi-fi `rewards.html`): the programme's points and tiers, for everyone with
 * `cdp.view` (D11), totals only. A tier's row opens its page (`tier.html`), which offers *Save as Segment*. While the
 * programme is off there is nothing to show, and the page says so, with a way to its settings for `loyalty.configure`.
 *
 * Each KPI card opens its figure's page (CDP v1.1 gaps W10; prototype v1.1 `points-issued.html` and the others, and
 * `redemption-rate.html` and `redeeming-members.html`, which only the top bar's search finds): the figure's trend
 * against the period before, beside the figures the prototype sets it by, and its breakdowns. Points Used's points
 * taken off bills open the Cash Uses drawer (App\Customer\Loyalty\Http\CashUsesController).
 */
final class LoyaltyController
{
    public function index(Request $request, AnalyticsPage $page, Loyalty $loyalty, ProgrammeTerms $programme): Response
    {
        $terms = $programme->current();
        $settings = Gate::allows(Permission::ConfigureLoyalty->value) ? route('loyalty.show', absolute: false) : null;

        if (! $terms['enabled']) {
            return Inertia::render('Loyalty/Analytics', [
                'enabled' => false,
                'settingsHref' => $settings,
                'unavailable' => false, 'asOf' => null, 'firstOrderOn' => null, 'period' => null,
            ]);
        }

        return Inertia::render('Loyalty/Analytics', [
            'enabled' => true,
            'settingsHref' => $settings,
            // Before any Member earns or spends a point the page has nothing of its own to show (v1.1 `rewards.html`'s empty).
            'pointsActivity' => PointEntry::query()->exists(),
            'terms' => [
                'pointsToCash' => $terms['pointsToCash'],
                'redemptionPoints' => $terms['redemptionPoints'],
                'redemptionUnit' => $terms['redemptionUnit'],
                'minimumPoints' => $terms['minimumPoints'],
            ],
            ...$page->read($request, fn (Period $period): array => [
                'points' => $loyalty->points($period, $terms),
                'tiers' => $loyalty->tiers($period, $terms),
            ]),
        ]);
    }

    /**
     * A figure's page (CDP v1.1 gaps W10). Points Used splits its points by Reward Type only where Members can spend
     * them on Rewards, with the Mobile App (prototype v1.1 `points-used.html`). While the programme is off there is
     * nothing to show, as on Loyalty Performance.
     */
    public function measure(Request $request, string $measure, AnalyticsPage $page, LoyaltyMeasures $measures, ProgrammeTerms $programme): Response
    {
        $terms = $programme->current();
        $figure = LoyaltyMeasures::MEASURES[$measure];
        $settings = Gate::allows(Permission::ConfigureLoyalty->value) ? route('loyalty.show', absolute: false) : null;

        if (! $terms['enabled']) {
            return Inertia::render('Loyalty/Measure', [
                'measure' => $figure,
                'enabled' => false,
                'settingsHref' => $settings,
                'unavailable' => false, 'asOf' => null, 'firstOrderOn' => null, 'period' => null,
            ]);
        }

        $rewards = Gate::allows(Entitlement::MobileApp->value);

        return Inertia::render('Loyalty/Measure', [
            'measure' => $figure,
            'enabled' => true,
            'settingsHref' => $settings,
            'terms' => [
                'pointsToCash' => $terms['pointsToCash'],
                'redemptionPoints' => $terms['redemptionPoints'],
                'redemptionUnit' => $terms['redemptionUnit'],
                'minimumPoints' => $terms['minimumPoints'],
            ],
            ...$page->read($request, fn (Period $period): array => [
                'performance' => $measures->read($period, $terms, $figure, $rewards),
            ]),
        ]);
    }

    /**
     * A tier's page (HITL 3 group C, C1; CDP hi-fi `tier.html`), opened from a tier's row on Loyalty Performance as
     * its slide-in: the tier's points over the dates against the period before (Tier Trend), and its profile, its
     * share of the Members, their sales and the points outstanding, and its rules. The figures are those of the
     * Members on the tier on the as-of date, as Loyalty Performance's tiers are. Its actions: the tier's Members on
     * All Members (`members.view_personal`), *Save as Segment* (`segments.build`) and its settings
     * (`loyalty.configure`). Its header (prototype v1.1 `tier.html`, HITL 76) gives its place in the ladder, and links
     * its Members and its rules. A tier the programme has not got, or a programme that is off, has no page.
     */
    public function tier(Request $request, string $tier, AnalyticsPage $page, Loyalty $loyalty, ProgrammeTerms $programme, BucketRules $buckets): Response
    {
        $terms = $programme->current();
        $index = array_search($tier, array_column($terms['tiers'], 'code'), true);
        abort_if(! $terms['enabled'] || $index === false, 404);
        $rules = $terms['tiers'][$index];

        return Inertia::render('Loyalty/Tier', [
            'tier' => [
                'code' => $rules['code'],
                'name' => $rules['name'],
                'entry' => $index === 0,
                // Its place in the ladder, from the entry tier up: the header's *Tier N of M*.
                'position' => $index + 1,
                'count' => count($terms['tiers']),
                // Qualifying points in the period the programme counts (HITL 35).
                'fromPoints' => $rules['fromPoints'],
                'period' => $terms['tierPeriod'],
                // Points for each RM 1 spent on the tier: the base rate times its multiplier.
                'earnRate' => round((float) $terms['pointsPerRinggit'] * $rules['multiplierBp'] / 10000, 2),
            ],
            'redemption' => ['points' => $terms['redemptionPoints'], 'unit' => $terms['redemptionUnit']],
            ...$page->read($request, function (Period $period) use ($loyalty, $terms, $tier): array {
                $tiers = collect($loyalty->tiers($period, $terms));
                $mine = $tiers->firstWhere('key', $tier);

                return [
                    'points' => $loyalty->tierPoints($period, $terms, $tier),
                    'profile' => [
                        'members' => $mine['members'],
                        'allMembers' => (int) $tiers->sum('members'),
                        'sales' => $mine['sales'],
                        'allSales' => (int) $tiers->sum('sales'),
                        'points' => $mine['points'],
                        'allPoints' => (int) $tiers->sum('points'),
                        'liability' => $loyalty->worth($mine['points'], $terms),
                    ],
                ];
            }),
            'membersHref' => Gate::allows(Permission::ViewMemberPersonalData->value) ? '/members?'.http_build_query(['filter' => ['tier' => $tier]]) : null,
            'segment' => AnalyticsPage::canBuild() ? $buckets->link(tier: $tier) : null,
            // The tier's own editor (HITL 40), and Loyalty Rules, where the header's Qualifies and Earn Rate are set.
            'editHref' => Gate::allows(Permission::ConfigureLoyalty->value) ? route('loyalty.edit', ['part' => 'tiers', 'tier' => $tier], false) : null,
            'rulesHref' => Gate::allows(Permission::ConfigureLoyalty->value) ? route('loyalty.show', [], false) : null,
        ]);
    }
}
