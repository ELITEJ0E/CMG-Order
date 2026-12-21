<?php

namespace App\Analytics\Http;

use App\Analytics\BucketRules;
use App\Analytics\Period;
use App\Analytics\RecencyBand;
use App\Analytics\Stage;
use Genie\Auth\Access\Entitlement;
use Genie\Auth\Access\Permission;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Recency's band drawer (CDP v1.1 gaps W20; prototype v1.1 `recency-band.js`), read when a band row opens it on Member
 * Trends or Recency, for everyone who sees them (D11), on the page's period: the band's figures (`RecencyBand`), and
 * the ways out to its Members.
 *
 * - Message These Members, with `campaigns.manage`: a band with a Segment of its own (Lapsing's and Dormant's
 *   Prebuilt) opens the builder with it (`/campaigns/create?segment=`); any other opens Add Campaign's goals with the
 *   band named, which it does not read, as v1.1's builder does not (`campaign-builder.html:36`).
 * - Save as Segment, with `segments.build`: that Segment ("Open Segment"), or the builder filled in with the stage.
 * - View These Members, for everyone: All Members on the stage's tab (today's stage).
 */
final class RecencyBandController
{
    public function __invoke(Request $request, Stage $stage, AnalyticsPage $page, RecencyBand $band, BucketRules $buckets): JsonResponse
    {
        $read = $page->read($request, fn (Period $period): array => [
            'band' => $band->read($period, $stage, Gate::allows(Entitlement::MobileApp->value)),
        ]);
        abort_if($read['unavailable'], 503);
        $figures = $read['band'] ?? null;
        $segment = $buckets->segment($stage);

        return response()->json([
            'period' => $read['period'] === null ? null : [
                'start' => $read['period']['start'],
                'end' => $read['period']['end'],
                'dayBefore' => $figures['dayBefore'] ?? null,
            ],
            'stage' => $stage->value,
            'members' => $figures['members'] ?? 0,
            'share' => $figures['share'] ?? null,
            'days' => $figures['days'] ?? null,
            'trend' => $figures['trend'] ?? ['band' => [], 'all' => []],
            'cameFrom' => $figures['cameFrom'] ?? null,
            'wentTo' => $figures['wentTo'] ?? null,
            'tiers' => $figures['tiers'] ?? null,
            'channels' => $figures['channels'] ?? [],
            'actions' => [
                'message' => Gate::allows(Permission::ManageCampaigns->value)
                    ? route('campaigns.create', $segment === null ? ['stage' => $stage->value] : ['segment' => $segment], false)
                    : null,
                'segment' => AnalyticsPage::canBuild() ? $buckets->link($stage) : null,
                'members' => route('members.index', ['filter' => ['stage' => $stage->value]], false),
            ],
        ]);
    }
}
