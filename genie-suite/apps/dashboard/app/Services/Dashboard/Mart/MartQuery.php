<?php

namespace App\Services\Dashboard\Mart;

use App\Services\Dashboard\DashboardFilters;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use LogicException;

/**
 * Replaces DailyMartQuery, MonthlyMartQuery and HybridMartQuery. Injected as
 * a constructor dependency rather than extended, because the services that
 * consumed those bases touch between one and six different marts each —
 * inheritance can only ever model one "primary" mart per class, which is
 * exactly why the code this replaces had seven private methods bypassing the
 * shared scope entirely.
 */
final class MartQuery
{
    public function __construct(private readonly MartScope $scope) {}

    public function builder(
        Mart|MartFamily $mart,
        DashboardFilters $filters,
        ?DateWindow $window = null,
        DimensionSet $dimensions = DimensionSet::All,
    ): Builder {
        return $this->scope->apply($this->resolve($mart, $filters), $filters, $window, $dimensions);
    }

    /**
     * @param  array<string, array{expression: string, cast?: 'int'|'float'|'string'}>  $metrics
     * @return array<string, int|float|string>
     */
    public function aggregate(
        Mart|MartFamily $mart,
        DashboardFilters $filters,
        array $metrics,
        ?DateWindow $window = null,
        DimensionSet $dimensions = DimensionSet::All,
    ): array {
        $selects = collect($metrics)
            ->map(fn (array $config, string $key) => "{$config['expression']} as \"{$key}\"")
            ->implode(', ');

        $row = $this->builder($mart, $filters, $window, $dimensions)->selectRaw($selects)->first();

        return self::castRow($row, $metrics);
    }

    /**
     * @param  array<string, string>  $aggregates
     * @param  list<string>  $groupBy
     * @return Collection<int, object>
     */
    public function grouped(
        Mart|MartFamily $mart,
        DashboardFilters $filters,
        array $aggregates,
        array $groupBy,
        string $orderBy,
        string $direction,
        ?int $limit = null,
        ?DateWindow $window = null,
        DimensionSet $dimensions = DimensionSet::All,
    ): Collection {
        $resolved = $this->resolve($mart, $filters);
        $query = $this->groupedQuery($resolved, $filters, $aggregates, $groupBy, $orderBy, $direction, $window, $dimensions);

        if ($limit !== null) {
            $query->limit($limit);
        }

        return $query->get();
    }

    /**
     * @param  array<string, string>  $aggregates
     * @param  list<string>  $groupBy
     */
    public function groupedFirst(
        Mart|MartFamily $mart,
        DashboardFilters $filters,
        array $aggregates,
        array $groupBy,
        string $orderBy,
        string $direction,
        ?DateWindow $window = null,
        DimensionSet $dimensions = DimensionSet::All,
    ): ?object {
        $resolved = $this->resolve($mart, $filters);
        $query = $this->groupedQuery($resolved, $filters, $aggregates, $groupBy, $orderBy, $direction, $window, $dimensions);

        // Monthly grain pushes LIMIT 1 (today's HybridMartQuery/MonthlyMartQuery
        // behaviour); Daily/Hourly select every group ordered and take the first
        // row in PHP (today's DailyMartQuery behaviour). These can pick different
        // rows on a tie in the ORDER BY column — see the groupedFirst tie-breaking
        // characterization test. TODO(commit-4): unify once that's characterized.
        if ($resolved->descriptor()->grain === Grain::Monthly) {
            $query->limit(1);
        }

        return $query->first();
    }

    /**
     * Daily/Hourly grain only — groups by the mart's own date column and
     * returns either a day-keyed map (monthly period, unpadded to the last day
     * with data), a positional list (an explicit override with forcePositional),
     * or a plain ordered list with date labels. See SeriesShaper.
     *
     * @param  array<string, array{expression: string, cast?: 'int'|'float'|'string'}>  $metrics
     * @return array<string, list<int|float>|list<string>|array<string, int|float>>
     */
    public function series(
        Mart $mart,
        DashboardFilters $filters,
        array $metrics,
        ?DateWindow $override = null,
        bool $forcePositional = false,
    ): array {
        $descriptor = $mart->descriptor();

        if ($descriptor->grain === Grain::Monthly) {
            throw new LogicException('MartQuery::series() does not support Grain::Monthly — a monthly mart has no per-day rows to group.');
        }

        $dateColumn = $descriptor->grain->dateColumn();
        $effectiveWindow = $override ?? DateWindow::forFilters($filters, $descriptor->grain);

        $selects = collect($metrics)
            ->map(fn (array $config, string $key) => "{$config['expression']} as \"{$key}\"")
            ->implode(', ');

        $rows = $this->scope->apply($mart, $filters, $effectiveWindow)
            ->selectRaw("{$dateColumn}, {$selects}")
            ->groupBy($dateColumn)
            ->orderBy($dateColumn)
            ->get();

        if ($forcePositional && $override !== null) {
            return SeriesShaper::positional($rows, $metrics, $dateColumn, $override->start(), $override->end());
        }

        if ($filters->usesMonthlyMart() && ! $forcePositional) {
            return SeriesShaper::dayKeyed($rows, $metrics, $dateColumn);
        }

        return SeriesShaper::plain($rows, $metrics, $dateColumn);
    }

    /**
     * @param  array<string, string>  $aggregates
     * @param  list<string>  $groupBy
     */
    private function groupedQuery(
        Mart $mart,
        DashboardFilters $filters,
        array $aggregates,
        array $groupBy,
        string $orderBy,
        string $direction,
        ?DateWindow $window,
        DimensionSet $dimensions,
    ): Builder {
        $aggregateSql = collect($aggregates)
            ->map(fn (string $expression, string $alias) => "{$expression} as \"{$alias}\"")
            ->implode(', ');

        $groupSql = implode(', ', $groupBy);

        return $this->builder($mart, $filters, $window, $dimensions)
            ->selectRaw("{$groupSql}, {$aggregateSql}")
            ->groupBy(...$groupBy)
            ->orderBy($orderBy, $direction);
    }

    private function resolve(Mart|MartFamily $mart, DashboardFilters $filters): Mart
    {
        return $mart instanceof MartFamily ? $mart->resolve($filters) : $mart;
    }

    /**
     * @param  array<string, array{expression: string, cast?: 'int'|'float'|'string'}>  $metrics
     * @return array<string, int|float|string>
     */
    private static function castRow(?object $row, array $metrics): array
    {
        return collect($metrics)->mapWithKeys(function (array $config, string $key) use ($row) {
            $cast = $config['cast'] ?? 'float';
            $raw = $row?->{$key};

            return [$key => match ($cast) {
                'int' => (int) ($raw ?? 0),
                'string' => (string) ($raw ?? ''),
                default => (float) ($raw ?? 0),
            }];
        })->all();
    }
}
