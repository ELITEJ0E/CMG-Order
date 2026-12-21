<?php

namespace App\Customer\Members;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Expression;

/**
 * What All Members is asked for in its URL (slice 15, D8, D9): the filters, the sort, the page and its size. A value
 * that does not read is ignored, as if it were not there, so an edited or old link still opens.
 */
final readonly class MemberListQuery
{
    public const array PER_PAGE = [25, 50, 100];

    /** As CDP hi-fi v1.0's All Members: 50 to a page. */
    public const int DEFAULT_PER_PAGE = 50;

    public const string DEFAULT_SORT = '-joined';

    /**
     * @param  array<string, string>  $filters  by column value, as they read in the URL
     */
    private function __construct(
        public array $filters,
        public MemberColumn $sort,
        public bool $descending,
        public int $perPage,
        public int $page,
        /** Words typed in the list's search: part of a Member ID, mobile number, name or email. */
        public string $search = '',
        /** A Campaign's ID: only the Members its WhatsApp failed for (CP-27, View N Failed Members). */
        public ?int $whatsappFailed = null,
    ) {}

    /**
     * @param  array<string, mixed>  $query  the request's query string
     */
    public static function from(array $query): self
    {
        $filters = [];

        foreach (is_array($query['filter'] ?? null) ? $query['filter'] : [] as $key => $value) {
            $column = MemberColumn::tryFrom((string) $key);

            if ($column?->filter() !== null && is_string($value) && trim($value) !== '' && mb_strlen($value) <= 500) {
                $filters[$column->value] = trim($value);
            }
        }

        $sort = is_string($query['sort'] ?? null) ? $query['sort'] : self::DEFAULT_SORT;
        $column = MemberColumn::tryFrom(ltrim($sort, '-'));
        $column = $column?->sortable() ? $column : null;
        $perPage = filter_var($query['per'] ?? null, FILTER_VALIDATE_INT);
        $search = is_string($query['q'] ?? null) ? trim($query['q']) : '';
        $whatsappFailed = filter_var($query['whatsappFailed'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return new self(
            $filters,
            $column ?? MemberColumn::Joined,
            $column === null || str_starts_with($sort, '-'),
            in_array($perPage, self::PER_PAGE, true) ? $perPage : self::DEFAULT_PER_PAGE,
            max(1, (int) filter_var($query['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['default' => 1]])),
            mb_strlen($search) <= 100 ? $search : '',
            $whatsappFailed === false ? null : $whatsappFailed,
        );
    }

    /**
     * The Segments the Segments filter ticks, by ID.
     *
     * @return list<int>
     */
    public function segmentIds(): array
    {
        $value = $this->filters[MemberColumn::Segments->value] ?? '';

        return array_values(array_unique(array_map('intval', array_filter(explode(',', $value), fn (string $id): bool => ctype_digit(trim($id))))));
    }

    /**
     * Whether the Status filter asks for anonymised Members (the Closed tab, HITL 10b): the list leaves them out unless
     * it does.
     */
    public function closed(): bool
    {
        return in_array(MemberColumn::ANONYMISED, explode(',', $this->filters[MemberColumn::Stage->value] ?? ''), true);
    }

    /**
     * This query with one filter set, for a KPI card (D7).
     */
    public function with(MemberColumn $column, string $value): self
    {
        return new self([...$this->filters, $column->value => $value], $this->sort, $this->descending, $this->perPage, $this->page, $this->search, $this->whatsappFailed);
    }

    /**
     * The Members matching every filter. `$segmentMembers` are the Members of the ticked Segments, read by the
     * caller from the CDP's database.
     *
     * @param  Builder<Member>  $members
     * @param  list<string>|null  $segmentMembers
     * @return Builder<Member>
     */
    public function filter(Builder $members, CarbonImmutable $today, ?array $segmentMembers): Builder
    {
        if ($this->search !== '') {
            self::search($members, $this->search);
        }

        foreach ($this->filters as $key => $value) {
            $column = MemberColumn::from($key);
            $sql = $column->sql($today);

            match ($column->filter()) {
                MemberFilterKind::Contains => $members->whereRaw("{$sql}::text ilike ? escape '\\'", ['%'.self::escapeLike($value).'%']),
                // Referred By holds an anonymised referrer's Member ID, typed with its letters.
                MemberFilterKind::Phone => $column === MemberColumn::ReferredBy && preg_match('/[a-z]/i', $value) === 1
                    ? $members->whereRaw("{$sql} ilike ? escape '\\'", ['%'.self::escapeLike(trim($value)).'%'])
                    : self::phone($members, $value, (string) $sql),
                MemberFilterKind::OneOf => self::oneOf($members, $column, (string) $sql, $value),
                MemberFilterKind::Consent => self::consent($members, $value),
                MemberFilterKind::Segments => $members->whereRaw('members.id = any(?::uuid[])', ['{'.implode(',', $segmentMembers ?? []).'}']),
                MemberFilterKind::Dates => self::range($members, (string) $sql, $value, self::date(...)),
                MemberFilterKind::Count => self::range($members, (string) $sql, $value, self::count(...)),
                MemberFilterKind::Money => self::range($members, (string) $sql, $value, self::sen(...)),
                null => null,
            };
        }

        return $members;
    }

    /**
     * The Members in the list's sort, or in exactly the opposite order when `$reversed`: the list's last rows first.
     *
     * @param  Builder<Member>  $members
     * @return Builder<Member>
     */
    public function sort(Builder $members, CarbonImmutable $today, bool $reversed = false): Builder
    {
        $direction = $this->descending !== $reversed ? 'desc' : 'asc';
        $nulls = $this->sort->nullable() ? ($reversed ? ' nulls first' : ' nulls last') : '';

        foreach ($this->sort->sortSql($today) as $sql) {
            $members->orderByRaw("{$sql} {$direction}{$nulls}");
        }

        return $members->orderBy('members.id', $direction);
    }

    /**
     * The URL's query for this list, without the page: for the way back from a profile, and the export.
     *
     * @return array<string, mixed>
     */
    public function toQuery(): array
    {
        return array_filter([
            'filter' => $this->filters ?: null,
            'sort' => ($this->descending ? '-' : '').$this->sort->value,
            'per' => $this->perPage,
            'q' => $this->search ?: null,
            'whatsappFailed' => $this->whatsappFailed,
        ]);
    }

    /**
     * The list's search: a Member whose Member ID (`CUS-000001`), mobile number, name or email holds the words. A
     * number typed as staff say it (012…) matches the stored 6012…. The top bar's search finds Members the same way.
     *
     * @param  Builder<Member>  $members
     */
    public static function search(Builder $members, string $words): void
    {
        $like = '%'.self::escapeLike($words).'%';
        $name = MemberColumn::NAME_SQL;

        $members->where(function (Builder $query) use ($like, $name, $words): void {
            $query->whereRaw("members.code ilike ? escape '\\'", [$like])
                ->orWhereRaw("{$name} ilike ? escape '\\'", [$like])
                ->orWhereRaw("members.email ilike ? escape '\\'", [$like]);

            if (preg_match('/\d/', $words) === 1) {
                $query->orWhere(fn (Builder $phone) => self::phone($phone, $words));
            }
        });
    }

    /**
     * @param  Builder<Member>  $members
     */
    private static function phone(Builder $members, string $value, string $column = 'members.phone'): void
    {
        $digits = (string) preg_replace('/\D/', '', $value);

        if ($digits === '') {
            return;
        }

        // A number typed as staff say it (012…) is stored with the country code (6012…); a few digits are matched as
        // they are.
        $members->whereRaw("{$column} like ?", ['%'.(strlen($digits) >= 3 ? MalaysianPhone::normalize($value) : $digits).'%']);
    }

    /**
     * @param  Builder<Member>  $members
     */
    private static function oneOf(Builder $members, MemberColumn $column, string $sql, string $value): void
    {
        $values = array_values(array_unique(array_filter(array_map('trim', explode(',', $value)), fn (string $one): bool => $one !== '')));

        if (in_array($column, [MemberColumn::ProfileComplete, MemberColumn::App], true)) {
            $values = array_values(array_intersect($values, ['yes', 'no']));

            if (count($values) === 1) {
                $members->whereRaw($values[0] === 'yes' ? $sql : "not {$sql}");
            }

            return;
        }

        // `none` is a Member without one: no tier, outlet or gender.
        if (in_array('none', $values, true)) {
            $members->where(fn (Builder $query) => $query->whereIn(new Expression($sql), array_values(array_diff($values, ['none'])))->orWhereRaw("{$sql} is null"));

            return;
        }

        $members->whereIn(new Expression($sql), $values);
    }

    /**
     * @param  Builder<Member>  $members
     */
    private static function consent(Builder $members, string $value): void
    {
        $values = array_map('trim', explode(',', $value));
        $channels = array_values(array_intersect(array_map(fn (Channel $channel): string => $channel->value, Channel::cases()), $values));
        $none = in_array('none', $values, true);
        $dnd = in_array('dnd', $values, true);

        if ($channels === [] && ! $none && ! $dnd) {
            return;
        }

        $members->where(function (Builder $query) use ($channels, $none, $dnd): void {
            if ($channels !== []) {
                $query->orWhereRaw(
                    'exists (select from member_current_consents as consents where consents.member_id = members.id and consents.granted and consents.channel = any(?::text[]))',
                    ['{'.implode(',', $channels).'}'],
                );
            }

            // No consent and Do Not Direct Market are apart (CDP v1.1 gaps W6), as the Marketing column shows them.
            if ($none) {
                $query->orWhereRaw('(not exists (select from member_current_consents as consents where consents.member_id = members.id and consents.granted) and not '.MemberColumn::DND_SQL.')');
            }

            if ($dnd) {
                $query->orWhereRaw(MemberColumn::DND_SQL);
            }
        });
    }

    /**
     * `from..to`, either end open.
     *
     * @param  Builder<Member>  $members
     * @param  callable(string): (string|int|null)  $read
     */
    private static function range(Builder $members, string $sql, string $value, callable $read): void
    {
        [$from, $to] = array_pad(explode('..', $value, 2), 2, '');
        $from = $read(trim($from));
        $to = $read(trim($to));

        if ($from !== null) {
            $members->whereRaw("{$sql} >= ?", [$from]);
        }

        if ($to !== null) {
            $members->whereRaw("{$sql} <= ?", [$to]);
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
