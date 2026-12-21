<?php

namespace App\Http\Controllers;

use App\Data\Brief\DailyBriefData;
use App\Data\Brief\DailyBriefDemoData;
use App\Data\Cards\Area;
use App\Data\Cards\CardId;
use App\Data\Shared\Coverage;
use App\Http\Controllers\Concerns\ProvidesDashboardPage;
use App\Models\DashboardLayout;
use App\Models\User;
use App\Services\AiEngine\DailyBriefs;
use App\Services\Cards\CardRegistry;
use App\Services\Cards\CardResolver;
use App\Services\Dashboard\DashboardFilters;
use App\Support\CdpAccess;
use Illuminate\Http\Request;
use Inertia\DeferProp;
use Inertia\Inertia;
use Inertia\Response;

/**
 * My Dashboard (hi-fi v1.2, /): the user's layout of cards from the Add Cards
 * library (card-registry.md): the one Customise saved, else the standard board.
 *
 * The page comes back with its frame, filters, `layout` (the card ids in
 * order) and `library` (the definitions the plan offers). The cards' figures
 * are deferred, one prop per area holding that area's cards keyed by id
 * (`areaCards()`), fetched once the page is up: an area's cards fill in as
 * soon as its figures are read (HITL 51 a). Today's Brief is written ahead,
 * so it comes with the page.
 */
class DashboardController extends Controller
{
    use ProvidesDashboardPage;

    public function dashboardView(
        Request $request,
        CardRegistry $registry,
        CardResolver $resolver,
        DailyBriefs $dailyBriefs,
    ): Response {
        $filters = DashboardFilters::fromRequest($request);
        $tenantId = $filters->tenantId();
        $library = $registry->forPlan(CdpAccess::granted($request));
        /** @var User $user */
        $user = $request->user();
        $layout = DashboardLayout::boardFor($user, $registry, $library);

        return Inertia::render('Dashboard/DashboardView', $this->dashboardPageProps($request, Coverage::LastSync, [
            'layout' => array_map(fn (CardId $id) => $id->value, $layout),
            'library' => fn (): array => $library,
            // What Customise's Reset to Default puts back.
            'standardBoard' => array_map(fn (CardId $id) => $id->value, CardRegistry::STANDARD_BOARD),
            // The grid cells a layout may fill, which Add Cards counts down.
            'cellLimit' => CardRegistry::CELLS,
            'brief' => fn (): ?DailyBriefData => in_array(CardId::TodayBrief, $layout, true)
                ? $resolver->resolve([CardId::TodayBrief], $filters)[CardId::TodayBrief->value]
                : null,
            'briefDemo' => fn (): ?DailyBriefDemoData => $tenantId === null || ! config('ai_engine.daily_brief.demo')
                ? null
                : new DailyBriefDemoData(
                    writing: $dailyBriefs->writing($tenantId) !== null,
                    error: $dailyBriefs->lastFailure($tenantId)?->error_message,
                    closingDate: (string) config('ai_engine.daily_brief.demo_closing_date'),
                    earlier: DailyBriefDemoData::earlierFor($tenantId),
                ),
            ...$this->areaCards($layout, $resolver, $filters),
        ]));
    }

    /**
     * The layout's figures, one deferred prop per area it touches
     * (`salesCards`, …), each holding that area's cards keyed by id. Today's
     * Brief is left out: it comes with the page as `brief`.
     *
     * Each area is its own deferred group, so its own request, and its cards
     * show as soon as its figures are read rather than with the slowest
     * area's. The areas read no figure in common, and a partial reload reads
     * no filter option, so splitting them reads nothing twice: each request
     * only boots again (card-registry.md, Loading it).
     *
     * @param  list<CardId>  $layout
     * @return array<string, DeferProp>
     */
    private function areaCards(array $layout, CardResolver $resolver, DashboardFilters $filters): array
    {
        $props = [];

        foreach (Area::cases() as $area) {
            $cards = array_values(array_filter(
                $layout,
                fn (CardId $id) => $id !== CardId::TodayBrief && $id->area() === $area,
            ));

            if ($cards !== []) {
                $props["{$area->value}Cards"] = Inertia::defer(
                    fn () => $resolver->resolve($cards, $filters),
                    $area->value,
                );
            }
        }

        return $props;
    }
}
