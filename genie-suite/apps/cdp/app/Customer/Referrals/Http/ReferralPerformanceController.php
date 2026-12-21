<?php

namespace App\Customer\Referrals\Http;

use App\Customer\BusinessDay;
use App\Customer\Orders\OrderLedger;
use App\Customer\Orders\OrderNames;
use App\Customer\Referrals\Referral;
use App\Customer\Referrals\ReferralInvite;
use App\Customer\Referrals\ReferralPerformance;
use App\Customer\Referrals\ReferralRules;
use Genie\Auth\Access\Permission;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Referral Performance (CDP hi-fi v1.0 `referrals.html`; D5), a Mobile App page, read-only for everyone who sees the
 * CDP: four figures against the period before, the Referral Funnel and Top Referrers, over the same dates as the
 * other analytics. Top Referrers name a Member only to staff who see personal data; others read their Member ID.
 *
 * Each figure opens its page (`invites-sent.html` from the funnel's first step, `signed-up.html`,
 * `successful-referrals.html`, `referral-vouchers-used.html`, `referred-sales.html` from the cards): its trend against
 * the period before, beside the figure the prototype sets it by, and its breakdown.
 */
final class ReferralPerformanceController
{
    public function index(Request $request, OrderLedger $ledger, ReferralPerformance $performance): Response
    {
        $period = $ledger->period($request);
        $personal = Gate::allows(Permission::ViewMemberPersonalData->value);
        $overview = $period === null ? null : $performance->overview($period);

        return Inertia::render('Referrals/Performance', [
            // Nothing yet: the page offers the rules, as the prototype's empty card.
            'hasReferrals' => Referral::query()->exists() || ReferralInvite::query()->exists(),
            'rulesSaved' => ReferralRules::query()->exists(),
            'canEdit' => Gate::allows(Permission::ConfigureLoyalty->value),
            'unavailable' => false,
            'period' => $period?->toArray(),
            'firstOrderOn' => $period?->firstOrderOn->toDateString(),
            'asOf' => BusinessDay::today()->toDateString(),
            'performance' => $overview === null ? null : [
                ...$overview,
                'top' => array_map(fn (array $row): array => [
                    'key' => $row['memberId'],
                    'name' => $personal ? ($row['name'] ?? $row['code']) : $row['code'],
                    'successful' => $row['successful'],
                    'sales' => $row['sales'],
                    'href' => $personal ? "/members/{$row['memberId']}" : null,
                ], $overview['top']),
            ],
        ]);
    }

    public function show(Request $request, string $measure, OrderLedger $ledger, ReferralPerformance $performance, OrderNames $names): Response
    {
        $period = $ledger->period($request);
        $figure = ReferralPerformance::MEASURES[$measure];
        $reading = $period === null ? null : $performance->measure($period, $figure);
        $rules = ReferralRules::query()->first();
        $givesVoucher = fn (?array $reward): bool => ($reward['kind'] ?? null) === 'voucher';

        return Inertia::render('Referrals/Measure', [
            'measure' => $figure,
            'hasReferrals' => Referral::query()->exists() || ReferralInvite::query()->exists(),
            'unavailable' => false,
            'period' => $period?->toArray(),
            'firstOrderOn' => $period?->firstOrderOn->toDateString(),
            'asOf' => BusinessDay::today()->toDateString(),
            'performance' => $reading,
            // Referral Vouchers Issued is set beside Vouchers Used only while the rules reward a side with a Voucher.
            'givesVouchers' => $rules !== null && ($givesVoucher($rules->referrer_reward) || $givesVoucher($rules->member_reward)),
            'outletNames' => $reading === null || ! isset($reading['breakdown']['outlet']) ? [] : $names->of(array_column($reading['breakdown']['outlet'], 'key'))['outlets'],
        ]);
    }
}
