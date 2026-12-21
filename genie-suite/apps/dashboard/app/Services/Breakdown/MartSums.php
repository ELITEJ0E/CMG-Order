<?php

namespace App\Services\Breakdown;

use App\Services\Dashboard\DashboardFilters;
use App\Services\Dashboard\Mart\Mart;
use App\Services\Dashboard\Mart\MartQuery;
use Closure;
use Illuminate\Database\Eloquent\Builder;

/**
 * Aggregates of one mart summed by a breakdown dimension, keyed by the row's
 * key, each with the row's display name: the figures a measure's breakdown is
 * worked out from.
 */
class MartSums
{
    public function __construct(private readonly MartQuery $martQuery) {}

    /**
     * @param  array<string, string>  $aggregates  alias => SQL aggregate, such as `SUM(net_sales)`
     * @param  (Closure(Builder): mixed)|null  $scope  narrows the rows, such as to menu items
     * @return array<string, array<string, float|string>> each row's `name` and its aggregates as floats
     */
    public function by(Mart $mart, DashboardFilters $filters, BreakdownDimension $dimension, array $aggregates, ?Closure $scope = null): array
    {
        $key = $dimension->keyColumn();
        $selects = collect($aggregates)
            ->map(fn (string $expression, string $alias) => "COALESCE({$expression}, 0) as \"{$alias}\"")
            ->implode(', ');

        return $this->martQuery->builder($mart, $filters)
            ->when($scope !== null, fn (Builder $query) => $scope($query))
            ->selectRaw("{$key} as row_key, {$dimension->labelExpression()} as row_name, {$selects}")
            ->groupBy($key)
            ->toBase()
            ->get()
            ->mapWithKeys(fn (object $row) => [
                (string) $row->row_key => ['name' => filled($row->row_name) ? (string) $row->row_name : (string) $row->row_key]
                    + collect($aggregates)->mapWithKeys(fn (string $_, string $alias) => [$alias => (float) $row->{$alias}])->all(),
            ])
            ->all();
    }
}
