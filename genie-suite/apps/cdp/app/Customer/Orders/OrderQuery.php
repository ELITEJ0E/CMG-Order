<?php

namespace App\Customer\Orders;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Expression;

/**
 * What All Orders is asked for in its URL (slice 12d, D8): the filters, the search, the sort, the page and its size. A
 * value that does not read is ignored, as if it were not there, so an edited or old link still opens.
 */
final readonly class OrderQuery
{
    public const array PER_PAGE = [25, 50, 100];

    /** The CDP hi-fi's page size (`transactions.html`). */
    public const int DEFAULT_PER_PAGE = 50;

    public const string DEFAULT_SORT = '-date';

    /** An order whose Member's ID, `CUS-000001`, holds the words: a walk-in's never does. */
    private const string MEMBER_CODE_LIKE = "exists (select from members where members.id = pos_orders.member_id and members.code ilike ? escape '\\')";

    /**
     * @param  array<string, string>  $filters  by column value, as they read in the URL
     */
    private function __construct(
        public array $filters,
        public OrderColumn $sort,
        public bool $descending,
        public int $perPage,
        public int $page,
        /** Words typed in the list's search: part of an order number, a Member ID or an outlet. */
        public string $search = '',
    ) {}

    /**
     * @param  array<string, mixed>  $query  the request's query string
     */
    public static function from(array $query): self
    {
        $filters = [];

        foreach (is_array($query['filter'] ?? null) ? $query['filter'] : [] as $key => $value) {
            $column = OrderColumn::tryFrom((string) $key);

            if ($column?->filter() !== null && is_string($value) && trim($value) !== '' && mb_strlen($value) <= 500) {
                $filters[$column->value] = trim($value);
            }
        }

        $sort = is_string($query['sort'] ?? null) ? $query['sort'] : self::DEFAULT_SORT;
        $column = OrderColumn::tryFrom(ltrim($sort, '-'));
        $perPage = filter_var($query['per'] ?? null, FILTER_VALIDATE_INT);
        $search = is_string($query['q'] ?? null) ? trim($query['q']) : '';

        return new self(
            $filters,
            $column ?? OrderColumn::Date,
            $column === null || str_starts_with($sort, '-'),
            in_array($perPage, self::PER_PAGE, true) ? $perPage : self::DEFAULT_PER_PAGE,
            max(1, (int) filter_var($query['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['default' => 1]])),
            mb_strlen($search) <= 100 ? $search : '',
        );
    }

    /**
     * The orders matching every filter and the search.
     *
     * @param  Builder<PosOrder>  $orders
     * @return Builder<PosOrder>
     */
    public function filter(Builder $orders): Builder
    {
        if ($this->search !== '') {
            self::search($orders, $this->search);
        }

        foreach ($this->filters as $key => $value) {
            $column = OrderColumn::from($key);
            $sql = $column->sql();

            match ($column->filter()) {
                OrderFilterKind::Contains => $orders->whereRaw("{$sql} ilike ? escape '\\'", ['%'.self::escapeLike($value).'%']),
                OrderFilterKind::OneOf => self::oneOf($orders, $column, $value),
                OrderFilterKind::Member => self::member($orders, $value),
                OrderFilterKind::Dates => self::range($orders, $sql, $value, self::date(...)),
                OrderFilterKind::Count => self::range($orders, $sql, $value, self::count(...)),
                OrderFilterKind::Money => self::range($orders, $sql, $value, self::sen(...)),
                null => null,
            };
        }

        return $orders;
    }

    /**
     * The orders in the list's sort, or in exactly the opposite order when `$reversed`: the list's last rows first.
     *
     * @param  Builder<PosOrder>  $orders
     * @return Builder<PosOrder>
     */
    public function sort(Builder $orders, bool $reversed = false): Builder
    {
        $direction = $this->descending !== $reversed ? 'desc' : 'asc';
        $nulls = $this->sort->nullable() ? ($reversed ? ' nulls first' : ' nulls last') : '';

        foreach ($this->sort->sortSql() as $sql) {
            $orders->orderByRaw("{$sql} {$direction}{$nulls}");
        }

        return $orders->orderBy('pos_orders.id', $direction);
    }

    /**
     * This query without one column's filter: what a tab on that column counts under the rest.
     */
    public function without(OrderColumn $column): self
    {
        $filters = $this->filters;
        unset($filters[$column->value]);

        return new self($filters, $this->sort, $this->descending, $this->perPage, $this->page, $this->search);
    }

    /**
     * Whether any filter or the search narrows the list.
     */
    public function narrows(): bool
    {
        return $this->filters !== [] || $this->search !== '';
    }

    /**
     * The URL's query for this list, without the page: for the way back from an order, and the export.
     *
     * @return array<string, mixed>
     */
    public function toQuery(): array
    {
        return array_filter([
            'filter' => $this->filters ?: null,
            'q' => $this->search ?: null,
            'sort' => ($this->descending ? '-' : '').$this->sort->value,
            'per' => $this->perPage,
        ]);
    }

    /**
     * @param  Builder<PosOrder>  $orders
     */
    private static function oneOf(Builder $orders, OrderColumn $column, string $value): void
    {
        $values = array_values(array_unique(array_filter(array_map('trim', explode(',', $value)), fn (string $one): bool => $one !== '')));

        if ($column === OrderColumn::CapturedOffline) {
            $values = array_map(fn (string $one): bool => $one === 'yes', array_intersect($values, ['yes', 'no']));
        }

        // An order paid in more than one way is found by any of them.
        if ($column === OrderColumn::Payment) {
            $orders->whereExists(fn ($query) => $query->selectRaw('1')->from('pos_order_payments')
                ->whereColumn('pos_order_payments.tenant_id', 'pos_orders.tenant_id')
                ->whereColumn('pos_order_payments.pos_order_id', 'pos_orders.pos_order_id')
                ->whereIn('pos_order_payments.method', $values));

            return;
        }

        if ($column === OrderColumn::Tier && in_array('none', $values, true)) {
            $orders->where(fn (Builder $query) => $query->whereIn('pos_orders.tier', array_diff($values, ['none']))->orWhereNull('pos_orders.tier'));

            return;
        }

        $orders->whereIn(new Expression($column->sql()), $values);
    }

    /**
     * The list's search: an order whose number, Member ID (`CUS-000001`) or outlet holds the words. The outlet is its ID until the
     * outlets have names (OrderNames); then the search takes the IDs of the outlets whose names hold the words.
     *
     * @param  Builder<PosOrder>  $orders
     */
    private static function search(Builder $orders, string $words): void
    {
        $like = '%'.self::escapeLike($words).'%';

        $orders->where(fn (Builder $query) => $query
            ->whereRaw(OrderColumn::Order->sql()." ilike ? escape '\\'", [$like])
            ->orWhereRaw(self::MEMBER_CODE_LIKE, [$like])
            ->orWhereRaw(OrderColumn::Outlet->sql()." ilike ? escape '\\'", [$like]));
    }

    /**
     * `member`, `walk_in` or both, then part of a Member ID: `member:cus-0001`.
     *
     * @param  Builder<PosOrder>  $orders
     */
    private static function member(Builder $orders, string $value): void
    {
        [$kinds, $id] = array_pad(explode(':', $value, 2), 2, '');
        $kinds = array_values(array_intersect(['member', 'walk_in'], explode(',', $kinds)));
        $id = trim($id);

        // Part of an ID finds Members' orders only.
        if ($id !== '') {
            $orders->whereRaw(self::MEMBER_CODE_LIKE, ['%'.self::escapeLike($id).'%']);
        } elseif ($kinds === ['member']) {
            $orders->whereNotNull('pos_orders.member_id');
        } elseif ($kinds === ['walk_in']) {
            $orders->whereNull('pos_orders.member_id');
        }
    }

    /**
     * `from..to`, either end open.
     *
     * @param  Builder<PosOrder>  $orders
     * @param  callable(string): (string|int|null)  $read
     */
    private static function range(Builder $orders, string $sql, string $value, callable $read): void
    {
        [$from, $to] = array_pad(explode('..', $value, 2), 2, '');
        $from = $read(trim($from));
        $to = $read(trim($to));

        if ($from !== null) {
            $orders->whereRaw("{$sql} >= ?", [$from]);
        }

        if ($to !== null) {
            $orders->whereRaw("{$sql} <= ?", [$to]);
        }
    }

    private static function date(string $value): ?string
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts) !== 1 || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            return null;
        }

        return $value;
    }

    private static function count(string $value): ?int
    {
        return preg_match('/^-?\d{1,12}$/', $value) === 1 ? (int) $value : null;
    }

    private static function sen(string $value): ?int
    {
        return preg_match('/^\d{1,10}(\.\d{1,2})?$/', $value) === 1 ? (int) round((float) $value * 100) : null;
    }

    private static function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
