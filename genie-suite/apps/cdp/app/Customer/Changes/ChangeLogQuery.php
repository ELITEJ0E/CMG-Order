<?php

namespace App\Customer\Changes;

use App\Customer\BusinessDay;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * The Change Log page's view of the log (CDP hi-fi v1.0 `changelog.html`, HITL 64), read from its URL: the area tab,
 * a search, the staff who made the changes, a span of days, the sort by When and the page. A Tenant without the
 * Mobile App reads none of its changes.
 */
final readonly class ChangeLogQuery
{
    public const int PER_PAGE = 25;

    /**
     * @param  list<int>  $who
     */
    private function __construct(
        public ?ChangeArea $area,
        public string $search,
        public array $who,
        public ?CarbonImmutable $from,
        public ?CarbonImmutable $to,
        public bool $oldestFirst,
        public int $page,
        public bool $mobileApp,
    ) {}

    /**
     * @param  array<string, mixed>  $query
     */
    public static function from(array $query, bool $mobileApp): self
    {
        $who = is_string($query['who'] ?? null) ? explode(',', $query['who']) : [];

        return new self(
            area: is_string($query['area'] ?? null) ? ChangeArea::tryFrom($query['area']) : null,
            search: is_string($query['q'] ?? null) ? mb_substr(trim($query['q']), 0, 100) : '',
            who: array_values(array_unique(array_map(intval(...), array_filter($who, ctype_digit(...))))),
            from: self::day($query['from'] ?? null),
            to: self::day($query['to'] ?? null),
            oldestFirst: ($query['sort'] ?? null) === 'when',
            page: max(1, (int) (is_numeric($query['page'] ?? null) ? $query['page'] : 1)),
            mobileApp: $mobileApp,
        );
    }

    /**
     * The log the Tenant reads: without the Mobile App, none of its areas, nor its banners.
     *
     * @return Builder<ChangeLogEntry>
     */
    public function visible(): Builder
    {
        return ChangeLogEntry::query()->when(! $this->mobileApp, fn (Builder $log) => $log
            ->whereNotIn('area', ChangeArea::mobileApp())
            ->where(fn (Builder $kept) => $kept->whereNull('subject_type')->orWhere('subject_type', '<>', 'banner')));
    }

    /**
     * The log under every filter but the area tab's, which each tab counts within.
     *
     * @return Builder<ChangeLogEntry>
     */
    public function filtered(): Builder
    {
        $log = $this->visible();

        if ($this->search !== '') {
            $like = '%'.addcslashes($this->search, '%_\\').'%';
            // Staff are in the CDP's own database, the log in the Customer API's: who matches the words, first.
            $staff = User::query()->whereRaw("name ilike ? escape '\\'", [$like])->pluck('id')->all();

            $log->where(fn (Builder $any) => $any
                ->whereRaw("subject_name ilike ? escape '\\'", [$like])
                ->orWhere('subject_id', $this->search)
                ->orWhereIn('user_id', $staff));
        }

        if ($this->who !== []) {
            $log->whereIn('user_id', $this->who);
        }

        // A day is a business day, in Kuala Lumpur, as every date the CDP shows.
        if ($this->from !== null) {
            $log->where('recorded_at', '>=', $this->from->shiftTimezone(BusinessDay::TIMEZONE)->utc());
        }

        if ($this->to !== null) {
            $log->where('recorded_at', '<', $this->to->addDay()->shiftTimezone(BusinessDay::TIMEZONE)->utc());
        }

        return $log;
    }

    /**
     * @return Builder<ChangeLogEntry>
     */
    public function rows(): Builder
    {
        $log = $this->filtered();

        if ($this->area !== null) {
            $log->where('area', $this->area);
        }

        return $log->orderBy('recorded_at', $this->oldestFirst ? 'asc' : 'desc')->orderBy('id', $this->oldestFirst ? 'asc' : 'desc');
    }

    /**
     * The URL's query as the page keeps it.
     *
     * @return array{area: string|null, q: string, who: list<int>, from: string|null, to: string|null, sort: string|null, page: int}
     */
    public function toArray(): array
    {
        return [
            'area' => $this->area?->value,
            'q' => $this->search,
            'who' => $this->who,
            'from' => $this->from?->toDateString(),
            'to' => $this->to?->toDateString(),
            'sort' => $this->oldestFirst ? 'when' : null,
            'page' => $this->page,
        ];
    }

    private static function day(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }

        $day = CarbonImmutable::createFromFormat('!Y-m-d', $value);

        return $day === false || $day->toDateString() !== $value ? null : $day;
    }
}
