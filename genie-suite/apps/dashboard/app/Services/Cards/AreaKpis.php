<?php

namespace App\Services\Cards;

use App\Data\Cards\Area;
use App\Data\Cards\CardId;
use App\Data\Members\MemberNotesData;
use App\Data\Rewards\RewardNotesData;
use App\Data\Shared\MetricData;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Members\MemberKpis;
use App\Services\Members\MemberMeasure;
use App\Services\Members\MemberScope;
use App\Services\Menu\MenuKpis;
use App\Services\Menu\MenuMeasure;
use App\Services\Operations\OperationsKpis;
use App\Services\Operations\OperationsMeasure;
use App\Services\Operations\OutletOperationsQuery;
use App\Services\Rewards\RewardKpis;
use App\Services\Rewards\RewardMeasure;
use App\Services\Sales\SalesKpis;
use App\Services\Sales\SalesMeasure;
use InvalidArgumentException;

/**
 * An area's measures and their figures, read from its KPI service as its
 * page reads it, for the card families over them (KPI, trend). Reading
 * them one way keeps the arguments, and so the once() hash, the same:
 * a KPI card and a trend card of one area share one read.
 */
final class AreaKpis
{
    public function __construct(
        private readonly SalesKpis $salesKpis,
        private readonly OperationsKpis $operationsKpis,
        private readonly OutletOperationsQuery $outletOperations,
        private readonly MenuKpis $menuKpis,
        private readonly MemberKpis $memberKpis,
        private readonly RewardKpis $rewardKpis,
    ) {}

    /**
     * The areas whose measures have a KPI service, with their measures.
     *
     * @return array<string, list<SalesMeasure|OperationsMeasure|MenuMeasure|MemberMeasure|RewardMeasure>>
     */
    public static function measures(): array
    {
        return [
            Area::Sales->value => SalesMeasure::cases(),
            Area::Operations->value => OperationsMeasure::cases(),
            Area::Menu->value => MenuMeasure::cases(),
            Area::Members->value => MemberMeasure::cases(),
            Area::Rewards->value => RewardMeasure::cases(),
        ];
    }

    /**
     * A measure's card, `{area}.{measure}` with a suffix (`.trend`), when the
     * library has one: Recipe Cost per Unit has none, nor do some trends.
     */
    public static function card(Area $area, SalesMeasure|OperationsMeasure|MenuMeasure|MemberMeasure|RewardMeasure $measure, string $suffix = ''): ?CardId
    {
        return CardId::tryFrom("{$area->value}.{$measure->value}{$suffix}");
    }

    /**
     * The area's figures keyed by metric id, and the notes its page words
     * under them. Operations names the outlet behind each figure, as on its
     * page; Members reads without channel or order type, as its page does.
     *
     * @return array{metrics: array<string, MetricData>, notes: MemberNotesData|RewardNotesData|null}
     */
    public function for(Area $area, DashboardFilters $filters): array
    {
        return match ($area) {
            Area::Sales => ['metrics' => $this->salesKpis->for($filters), 'notes' => null],
            Area::Operations => [
                'metrics' => $this->operationsKpis->for($filters, $this->outletOperations->byOutlet($filters)),
                'notes' => null,
            ],
            Area::Menu => ['metrics' => $this->menuKpis->for($filters), 'notes' => null],
            Area::Members => $this->memberKpis->for(MemberScope::of($filters)),
            // RewardKpis applies the Members scope itself.
            Area::Rewards => $this->rewardKpis->for($filters),
            default => throw new InvalidArgumentException("{$area->value} has no KPI service"),
        };
    }
}
