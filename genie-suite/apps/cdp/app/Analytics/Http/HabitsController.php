<?php

namespace App\Analytics\Http;

use App\Analytics\HabitsMeasure;
use App\Analytics\OrderingHabits;
use App\Analytics\OutletChoice;
use App\Analytics\Period;
use App\Customer\Loyalty\ProgrammeTerms;
use App\Customer\Orders\OrderNames;
use Genie\Auth\Access\Entitlement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Ordering Habits (CDP hi-fi v1.0 `habits.html`; HITL 3 group A, A4), for everyone with `cdp.view`: when and what
 * Members order, and who orders only on a discount, at the outlets picked. Discount Reliance comes only with Vouchers,
 * which come with the Mobile App. Orders per Member, the Median Visit Cadence and the Repeat Rate open their pages
 * here; Member Orders opens Member Contribution's (`ContributionController::measure`), as one figure. Totals only.
 */
final class HabitsController
{
    /** The brand-wide figure pages, by their slug. */
    public const array MEASURES = ['orders-per-member', 'visit-cadence', 'repeat-rate'];

    public function index(Request $request, AnalyticsPage $page, OrderingHabits $habits, OutletChoice $outlets, OrderNames $names): Response
    {
        return Inertia::render('Orders/Habits', $page->read($request, function (Period $period) use ($request, $habits, $outlets, $names): array {
            $choice = $outlets->read($request->query('outlets'), fn (array $ids): array => $names->of($ids)['outlets']);
            $reading = $habits->read($period, $choice['picked']);

            if (! Gate::allows(Entitlement::MobileApp->value)) {
                $reading['reliance'] = null;
            }

            return [
                'outlets' => $choice,
                'habits' => $reading,
                'itemNames' => $names->of(itemIds: array_column($reading['together']['items'], 'item'))['items'],
            ];
        }));
    }

    public function measure(Request $request, string $measure, AnalyticsPage $page, OrderingHabits $habits, ProgrammeTerms $programme): Response
    {
        $figure = HabitsMeasure::from($measure);

        return Inertia::render('Orders/HabitsMeasure', [
            'measure' => $figure->value,
            'parts' => $figure->parts(),
            ...$page->read($request, fn (Period $period): array => ['reading' => $habits->measure($figure, $period)]),
            'tierNames' => array_column($programme->current()['tiers'], 'name', 'code'),
        ]);
    }
}
