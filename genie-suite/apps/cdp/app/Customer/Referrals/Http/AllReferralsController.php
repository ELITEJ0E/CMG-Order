<?php

namespace App\Customer\Referrals\Http;

use App\Customer\BusinessDay;
use App\Customer\Orders\OrderLedger;
use App\Customer\Referrals\Referral;
use App\Customer\Referrals\ReferralListQuery;
use App\Customer\Referrals\ReferralRules;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * All Referrals (CDP prototype v1.1 `all-referrals.html`; D5), a Mobile App page for staff who see Members' personal
 * data, as it names both: every friend who joined with a code in the chosen dates, who referred them, their first order
 * that qualified and how far it got, highest first order first, a page at a time. A row opens the referrer's profile on its Referrals tab, the friend
 * marked; each Member opens their own.
 */
final class AllReferralsController
{
    public function index(Request $request, OrderLedger $ledger): Response
    {
        $today = BusinessDay::today();
        // As every period, from the Tenant's first POS Order at the earliest; every day before it.
        $period = $ledger->period($request);
        $query = ReferralListQuery::from($request->query(), $period);
        $total = $query->rows()->count();
        $lastPage = max(1, (int) ceil($total / ReferralListQuery::PER_PAGE));
        $page = min($query->page, $lastPage);
        $referrals = $query->rows()->with(['referrer', 'member'])
            ->forPage($page, ReferralListQuery::PER_PAGE)->get();

        return Inertia::render('Referrals/Index', [
            'period' => $period?->toArray(),
            'firstOrderOn' => $period?->firstOrderOn->toDateString(),
            'asOf' => $today->toDateString(),
            'tabs' => $this->tabs($query),
            'list' => [
                'rows' => $referrals->map(fn (Referral $referral): array => ReferralRow::of($referral, $today))->all(),
                'page' => [
                    'page' => $page,
                    'lastPage' => $lastPage,
                    'from' => $total === 0 ? 0 : ($page - 1) * ReferralListQuery::PER_PAGE + 1,
                    'to' => min($total, $page * ReferralListQuery::PER_PAGE),
                    'total' => $total,
                ],
            ],
            'query' => [...$query->toArray(), 'page' => $page],
            'any' => fn (): bool => Referral::query()->exists(),
            'rulesSaved' => fn (): bool => ReferralRules::query()->exists(),
        ]);
    }

    /**
     * All, then each Status, with how many the period and the search leave in it.
     *
     * @return list<array{key: string, count: int}>
     */
    private function tabs(ReferralListQuery $query): array
    {
        $tabs = [['key' => 'all', 'count' => $query->filtered()->count()]];

        foreach (ReferralListQuery::TABS as $tab) {
            $rows = $query->filtered();
            ReferralListQuery::inTab($rows, $tab);
            $tabs[] = ['key' => $tab, 'count' => $rows->count()];
        }

        return $tabs;
    }
}
