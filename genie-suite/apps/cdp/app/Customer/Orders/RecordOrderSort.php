<?php

namespace App\Customer\Orders;

use Illuminate\Database\Eloquent\Builder;

/**
 * How a record page's own list of orders is sorted (prototype v1.1 `data-sort="self"`: a Member's Orders tab, an
 * order's Other Orders): one column from its header, written as All Orders writes its sort (`-date` for newest first),
 * the whole list in the database, a page at a time. A column the list does not offer, or none, is the newest first.
 * Orders that tie keep the newest first, so a page's rows are the same on every read.
 */
final readonly class RecordOrderSort
{
    public const string DEFAULT = '-date';

    private function __construct(
        public string $column,
        public bool $descending,
    ) {}

    /**
     * @param  list<string>  $columns  the list's sortable columns, by their keys
     */
    public static function from(mixed $value, array $columns): self
    {
        $value = is_string($value) ? $value : self::DEFAULT;
        $column = ltrim($value, '-');

        return in_array($column, $columns, true) ? new self($column, str_starts_with($value, '-')) : new self('date', true);
    }

    /**
     * The orders in this sort. A column of All Orders sorts as it does there; `$own` gives the SQL of a column the list
     * has and All Orders has not (a Member's running total).
     *
     * @param  Builder<PosOrder>  $orders
     * @param  array<string, list<string>>  $own
     * @return Builder<PosOrder>
     */
    public function apply(Builder $orders, array $own = []): Builder
    {
        $direction = $this->descending ? 'desc' : 'asc';
        $column = OrderColumn::tryFrom($this->column);
        $nulls = $column?->nullable() ? ' nulls last' : '';

        foreach ($own[$this->column] ?? $column?->sortSql() ?? [] as $sql) {
            $orders->orderByRaw("{$sql} {$direction}{$nulls}");
        }

        return $orders->orderByDesc('pos_orders.completed_at')->orderByDesc('pos_orders.id');
    }

    /**
     * As the URL writes it.
     */
    public function value(): string
    {
        return ($this->descending ? '-' : '').$this->column;
    }
}
