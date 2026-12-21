<?php

namespace App\Customer\Loyalty\Http;

use App\Analytics\Http\AnalyticsPage;
use App\Analytics\LoyaltyMeasures;
use App\Analytics\Period;
use App\Customer\Loyalty\CashUses;
use App\Customer\Loyalty\LoyaltyChannel;
use App\Customer\Loyalty\ProgrammeTerms;
use App\Customer\Loyalty\ProgrammeVersion;
use Genie\Auth\Access\Entitlement;
use Genie\Auth\Access\Permission;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Points Used's Cash Uses drawer (CDP v1.1 gaps W10; prototype v1.1 `points-used.html` `cashUses`), read when it
 * opens, for everyone who sees Loyalty Performance: the points taken off bills in the chosen dates, what they took off
 * at the programme's rate now (D16), the orders they came off, the programme's rate, the points by Order Channel (the
 * warehouse's, as the page's), and the latest uses within the same dates, live from the Points Ledger. A use names its
 * Member, and opens their page, only for staff who see personal data; others read the Member ID. And the order channels
 * where Members cannot spend points as cash (the prototype's "Kiosk does not offer points-to-cash."): the till, which
 * never takes them (POS contract v0.4), and any channel Loyalty Rules leave out (HITL 37); the Mobile App's only with
 * the Mobile App.
 */
final class CashUsesController
{
    /** The uses the drawer lists, as the prototype's. */
    private const int LATEST = 10;

    public function __invoke(Request $request, AnalyticsPage $page, LoyaltyMeasures $measures, CashUses $uses, ProgrammeTerms $programme): JsonResponse
    {
        $terms = $programme->current();
        abort_unless($terms['enabled'], 404);
        $personal = Gate::allows(Permission::ViewMemberPersonalData->value);

        $read = $page->read($request, fn (Period $period): array => [
            'cash' => $measures->cash($period, $terms),
            'latest' => $uses->latest($period->start(), $period->end, $personal, self::LATEST),
        ]);
        abort_if($read['unavailable'], 503);

        $version = ProgrammeVersion::current();
        $mobileApp = Gate::allows(Entitlement::MobileApp->value);
        $notOffered = array_values(array_map(
            fn (LoyaltyChannel $channel): string => $channel->value,
            array_filter(LoyaltyChannel::EARNING, fn (LoyaltyChannel $channel): bool => ($mobileApp || ! $channel->needsMobileApp()) && ! $version->spendsIn($channel)),
        ));

        return response()->json([
            'period' => $read['period'] === null ? null : ['start' => $read['period']['start'], 'end' => $read['period']['end']],
            'redemption' => ['points' => $terms['redemptionPoints'], 'unit' => $terms['redemptionUnit']],
            'notOffered' => $notOffered,
            'cash' => $read['cash'] ?? ['points' => 0, 'discount' => 0, 'uses' => 0, 'channels' => []],
            'latest' => $read['latest'] ?? [],
        ]);
    }
}
