<?php

namespace App\Analytics\Http;

use App\Analytics\Period;
use App\Analytics\ReachableMembers;
use App\Campaigns\CampaignPerformance;
use App\Customer\BusinessDay;
use App\Customer\Members\MemberReach;
use Genie\Auth\Access\Entitlement;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Who a Campaign can reach (CDP v1.1 gaps W6), for everyone with `cdp.view`: totals only, never a Member (D11). All
 * Members' Reachable drawer, and the Reachable Members page it opens. Broadcast channels are SMS, WhatsApp, and app
 * push with the Mobile App (`MemberReach`), counted by consent.
 */
final class ReachController
{
    /**
     * The Reachable Members page (MB-25): the reachable day by day against the period before, beside Total Members,
     * then by broadcast channel.
     */
    public function show(Request $request, AnalyticsPage $page, ReachableMembers $reachable): Response
    {
        $push = Gate::allows(Entitlement::MobileApp->value);

        return Inertia::render('Members/Reachable', [
            ...$page->read($request, fn (Period $period): array => [
                'reading' => $reachable->read($period, $push),
            ]),
            'push' => $push,
        ]);
    }

    /**
     * The Reachable drawer (MB-2): who can be reached today and on which broadcast channels, who cannot and why, and
     * how each broadcast channel's Campaign messages did in the default period (Campaign Performance's Messaging
     * Channels). The Campaign figures are the warehouse's: when it cannot be read the drawer still opens and says so.
     */
    public function channels(AnalyticsPage $page, MemberReach $reach, CampaignPerformance $performance): JsonResponse
    {
        $push = Gate::allows(Entitlement::MobileApp->value);
        $today = $reach->today($push);
        $channels = $today['channels'];
        // Each channel's reach: every Member whose combination has it, so the channels overlap.
        $reachOf = array_combine($channels, array_map(
            fn (string $channel): int => array_sum(array_map(
                fn (array $combination): int => in_array($channel, $combination['channels'], true) ? $combination['members'] : 0,
                $today['combinations'],
            )),
            $channels,
        ));

        $campaigns = $page->read(null, function (Period $period) use ($performance, $channels, $reachOf): array {
            $rows = collect($performance->channels($period))->keyBy('channel');

            return [
                'channels' => array_map(fn (string $channel): array => [
                    ...$rows->get($channel, []),
                    'channel' => $channel,
                    'reachable' => $reachOf[$channel],
                ], $channels),
            ];
        });

        return response()->json([
            'today' => BusinessDay::today()->toDateString(),
            ...$today,
            'push' => $push,
            'performance' => [
                'unavailable' => $campaigns['unavailable'],
                'period' => $campaigns['period'],
                // Before the first build, or with no warehouse, the channels with their reach only.
                'channels' => $campaigns['channels'] ?? array_map(fn (string $channel): array => ['channel' => $channel, 'reachable' => $reachOf[$channel]], $channels),
            ],
        ]);
    }
}
