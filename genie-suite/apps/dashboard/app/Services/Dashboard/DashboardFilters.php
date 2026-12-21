<?php

namespace App\Services\Dashboard;

use Genie\Period\Compare;
use Genie\Period\CompareAlign;
use Genie\Period\CompareMode;
use Genie\Period\PeriodToken;
use Illuminate\Contracts\Support\HasOnceHash;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class DashboardFilters implements HasOnceHash
{
    public const ALL_OUTLETS = 'all-outlets';

    public const ALL_CHANNELS = 'all-channels';

    public const ALL_ORDER_TYPES = 'all-order-types';

    /** The comparisons and matches, as `genie/period` names them (CompareMode, CompareAlign; its Compare does the math). */
    public const COMPARE_PREVIOUS = CompareMode::Previous->value;

    public const COMPARE_YEAR = CompareMode::Year->value;

    public const COMPARE_CUSTOM = CompareMode::Custom->value;

    public const ALIGN_WEEKDAY = CompareAlign::Weekday->value;

    public const ALIGN_DATE = CompareAlign::Date->value;

    /** Match By: `weekday` or `date`; without one, the period's own (defaultAlign()). */
    public string $align;

    /**
     * Whether the period is Today, the business date still open. Every scope
     * derived from these filters keeps it, so a single earlier day read for
     * this period (its comparison, the same day a year before) stops at the
     * hour today's figures reach (MartScope, LiveHour; HITL 39).
     */
    public readonly bool $periodIsToday;

    /**
     * @param  list<string>  $outlets
     * @param  list<string>  $channels
     * @param  list<string>  $orderTypes
     */
    public function __construct(
        public array $outlets = [],
        public array $channels = [],
        public array $orderTypes = [],
        public string $period = 'monthly',
        public ?string $startDate = null,
        public ?string $endDate = null,
        public ?string $compareStartDate = null,
        public ?string $compareEndDate = null,
        public ?int $tenantId = null,
        public ?string $compare = null,
        ?string $align = null,
    ) {
        $this->tenantId ??= self::resolveTenantId();

        if ($this->startDate === null && $this->endDate === null) {
            $defaults = self::lastTwentyEightDaysRanges();
            $this->period = PeriodToken::periodFor($defaults['startDate'], $defaults['endDate']);
            $this->startDate = $defaults['startDate'];
            $this->endDate = $defaults['endDate'];
            $this->compareStartDate ??= $defaults['compareStartDate'];
            $this->compareEndDate ??= $defaults['compareEndDate'];
        }

        $start = self::parseDateString($this->startDate);
        $this->periodIsToday = $start !== null
            && $start === self::parseDateString($this->endDate)
            && $start === BusinessDay::today()->toDateString();

        $this->align = CompareAlign::tryFrom($align ?? '')?->value ?? $this->defaultAlign();
        $this->compare = CompareMode::tryFrom($this->compare ?? '')?->value ?? $this->detectCompareMode();
    }

    /**
     * Filters from the URL. The short form is what the app writes:
     * `period=2026-07&compare=year&outlets=140001,140008`, where `period` and
     * `compare` are PeriodTokens and each key is there only when it differs
     * from the default. The long form (`startDate`, `endDate`,
     * `compareStartDate`, `compareEndDate`, `outlets[]`) is still read, for
     * older links, and never written.
     */
    public static function fromRequest(Request $request): self
    {
        if (! $request->hasAny(['startDate', 'endDate'])) {
            return self::fromShortQuery($request);
        }

        $startDate = self::parseDateString(is_string($request->input('startDate')) ? $request->input('startDate') : null);
        $endDate = self::parseDateString(is_string($request->input('endDate')) ? $request->input('endDate') : null);
        $compareStartDate = self::parseDateString(is_string($request->input('compareStartDate')) ? $request->input('compareStartDate') : null);
        $compareEndDate = self::parseDateString(is_string($request->input('compareEndDate')) ? $request->input('compareEndDate') : null);

        if (($startDate === null) xor ($endDate === null)) {
            throw ValidationException::withMessages([
                'startDate' => 'Both startDate and endDate are required.',
            ]);
        }

        if (($compareStartDate === null) xor ($compareEndDate === null)) {
            throw ValidationException::withMessages([
                'compareStartDate' => 'Both compareStartDate and compareEndDate are required.',
            ]);
        }

        $filters = new self(
            outlets: self::listInput($request, 'outlets', self::ALL_OUTLETS),
            channels: self::listInput($request, 'channels', self::ALL_CHANNELS),
            orderTypes: self::listInput($request, 'orderTypes', self::ALL_ORDER_TYPES),
            period: $request->string('period', 'monthly')->toString(),
            startDate: $startDate,
            endDate: $endDate,
            compareStartDate: $compareStartDate,
            compareEndDate: $compareEndDate,
            tenantId: self::resolveTenantId($request),
        );

        if ($startDate !== null && $endDate !== null && $compareStartDate === null && $compareEndDate === null) {
            [$filters->compareStartDate, $filters->compareEndDate] = Compare::previousPeriod(
                $filters->startDate, $filters->endDate, CompareAlign::Weekday, BusinessDay::today(),
            );
        }

        return $filters;
    }

    /**
     * The short form: no `period` is the default period, no `compare` the
     * previous period, no list all of them. What the period is (a day, week,
     * month or custom) follows from its range.
     */
    private static function fromShortQuery(Request $request): self
    {
        $range = PeriodToken::parse(is_string($request->input('period')) ? $request->input('period') : null);
        $compare = is_string($request->input('compare')) ? $request->input('compare') : null;
        $align = is_string($request->input('align')) ? $request->input('align') : null;

        $filters = new self(
            outlets: self::listInput($request, 'outlets', self::ALL_OUTLETS),
            channels: self::listInput($request, 'channels', self::ALL_CHANNELS),
            orderTypes: self::listInput($request, 'orderTypes', self::ALL_ORDER_TYPES),
            period: $range === null ? 'custom' : PeriodToken::periodFor(...$range),
            startDate: $range[0] ?? null,
            endDate: $range[1] ?? null,
            tenantId: self::resolveTenantId($request),
            align: $align,
        );

        $custom = PeriodToken::parse($compare);
        $mode = match (true) {
            $compare === self::COMPARE_YEAR => self::COMPARE_YEAR,
            $custom !== null => self::COMPARE_CUSTOM,
            default => self::COMPARE_PREVIOUS,
        };

        return $filters->comparedBy($mode, $custom);
    }

    /**
     * A list filter from either `outlets=a,b` or the older `outlets[]=a&outlets[]=b`.
     *
     * @return list<string>
     */
    private static function listInput(Request $request, string $key, string $sentinel): array
    {
        $value = $request->input($key);
        $raw = match (true) {
            is_array($value) => $value,
            is_string($value) => explode(',', $value),
            default => [],
        };

        return self::normalizeMulti(array_values($raw), $sentinel);
    }

    /**
     * Rehydrate filters previously persisted via toArray() (e.g. on a queued job's stored payload).
     *
     * @param  array<string, mixed>  $stored
     */
    public static function fromArray(array $stored, ?int $tenantId): self
    {
        return new self(
            outlets: self::normalizeMulti(
                is_array($stored['outlets'] ?? null) ? $stored['outlets'] : [],
                self::ALL_OUTLETS,
            ),
            channels: self::normalizeMulti(
                is_array($stored['channels'] ?? null) ? $stored['channels'] : [],
                self::ALL_CHANNELS,
            ),
            orderTypes: self::normalizeMulti(
                is_array($stored['orderTypes'] ?? null) ? $stored['orderTypes'] : [],
                self::ALL_ORDER_TYPES,
            ),
            period: is_string($stored['period'] ?? null) ? $stored['period'] : 'monthly',
            startDate: self::parseDateString(is_string($stored['startDate'] ?? null) ? $stored['startDate'] : null),
            endDate: self::parseDateString(is_string($stored['endDate'] ?? null) ? $stored['endDate'] : null),
            compareStartDate: self::parseDateString(is_string($stored['compareStartDate'] ?? null) ? $stored['compareStartDate'] : null),
            compareEndDate: self::parseDateString(is_string($stored['compareEndDate'] ?? null) ? $stored['compareEndDate'] : null),
            tenantId: $tenantId,
            compare: is_string($stored['compare'] ?? null) ? $stored['compare'] : null,
            align: is_string($stored['align'] ?? null) ? $stored['align'] : null,
        );
    }

    public static function resolveTenantId(?Request $request = null): ?int
    {
        $user = Auth::user();

        if ($user !== null && isset($user->tenant_id)) {
            return (int) $user->tenant_id;
        }

        return null;
    }

    /**
     * @param  list<string>  $raw
     * @return list<string>
     */
    public static function normalizeOutlets(array $raw): array
    {
        return self::normalizeMulti($raw, self::ALL_OUTLETS);
    }

    /**
     * @param  list<string>  $raw
     * @return list<string>
     */
    public static function normalizeMulti(array $raw, string $sentinel): array
    {
        return collect($raw)
            ->filter(fn ($id) => is_string($id) && $id !== '' && $id !== $sentinel)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * What once() keys a memoized read by (the shared services, bound
     * scoped): every property, the Tenant and `periodIsToday` included, so
     * two scopes share a result only when every query would read alike.
     * toArray() would not do: it drops both.
     */
    public function onceHash(): string
    {
        return hash('xxh128', serialize(get_object_vars($this)));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'outlets' => $this->outlets === [] ? [self::ALL_OUTLETS] : $this->outlets,
            'channels' => $this->channels === [] ? [self::ALL_CHANNELS] : $this->channels,
            'orderTypes' => $this->orderTypes === [] ? [self::ALL_ORDER_TYPES] : $this->orderTypes,
            'period' => $this->period,
            'startDate' => $this->startDate,
            'endDate' => $this->endDate,
            'compareStartDate' => $this->compareStartDate,
            'compareEndDate' => $this->compareEndDate,
            'compare' => $this->compare,
            'align' => $this->align,
        ];
    }

    /**
     * The same scope compared another way: `$mode` sets the compare dates
     * from the period (a custom mode takes `$custom`), matched by `$align`.
     *
     * @param  array{0: string, 1: string}|null  $custom
     */
    public function comparedBy(string $mode, ?array $custom = null, ?string $align = null): self
    {
        $filters = clone $this;
        $filters->align = CompareAlign::tryFrom($align ?? '')?->value ?? $this->align;
        $filters->compare = CompareMode::tryFrom($mode)?->value ?? self::COMPARE_PREVIOUS;

        if ($filters->compare === self::COMPARE_CUSTOM && $custom === null) {
            $filters->compare = self::COMPARE_PREVIOUS;
        }

        if ($filters->startDate === null || $filters->endDate === null) {
            return $filters;
        }

        [$filters->compareStartDate, $filters->compareEndDate] = Compare::range(
            CompareMode::from($filters->compare),
            $filters->startDate,
            $filters->endDate,
            CompareAlign::from($filters->align),
            BusinessDay::today(),
            $custom,
        );

        return $filters;
    }

    /** The match a period opens on: Exact Date to date (This Month, Year to Date), else Day of Week. */
    public function defaultAlign(): string
    {
        return $this->startDate !== null && $this->endDate !== null
            ? Compare::defaultAlign($this->startDate, $this->endDate, BusinessDay::today())->value
            : self::ALIGN_WEEKDAY;
    }

    /**
     * What the compare dates are, for filters built from dates alone (older
     * links, stored payloads): the comparison and match that give them, the
     * match held first. Dates no comparison gives are a custom range.
     */
    private function detectCompareMode(): string
    {
        if ($this->startDate === null || $this->endDate === null
            || $this->compareStartDate === null || $this->compareEndDate === null) {
            return self::COMPARE_PREVIOUS;
        }

        $other = $this->align === self::ALIGN_DATE ? self::ALIGN_WEEKDAY : self::ALIGN_DATE;

        $today = BusinessDay::today();

        foreach ([$this->align, $other] as $align) {
            foreach ([CompareMode::Previous, CompareMode::Year] as $mode) {
                $dates = Compare::range($mode, $this->startDate, $this->endDate, CompareAlign::from($align), $today);

                if ($dates === [$this->compareStartDate, $this->compareEndDate]) {
                    $this->align = $align;

                    return $mode->value;
                }
            }
        }

        return self::COMPARE_CUSTOM;
    }

    /**
     * The short form of these filters (see QUERY_KEYS): only what differs from
     * the default, so the default view is a bare path. Matches the frontend's
     * filtersToQuery().
     *
     * @return array<string, string>
     */
    public function queryParameters(): array
    {
        $params = [];
        $default = new self(tenantId: $this->tenantId);

        if ($this->startDate !== null && $this->endDate !== null
            && ($this->startDate !== $default->startDate || $this->endDate !== $default->endDate)) {
            $params['period'] = PeriodToken::format($this->startDate, $this->endDate);
        }

        $compare = $this->compareToken();

        if ($compare !== null) {
            $params['compare'] = $compare;
        }

        if ($this->align !== $this->defaultAlign()) {
            $params['align'] = $this->align;
        }

        foreach (['outlets' => $this->outlets, 'channels' => $this->channels, 'orderTypes' => $this->orderTypes] as $key => $ids) {
            if ($ids !== []) {
                $params[$key] = implode(',', $ids);
            }
        }

        return $params;
    }

    /** `url` with these filters' short query, commas left readable. */
    public function appendTo(string $url): string
    {
        $query = collect($this->queryParameters())
            ->map(fn (string $value, string $key) => $key.'='.str_replace('%2C', ',', rawurlencode($value)))
            ->join('&');

        return $query === '' ? $url : $url.(str_contains($url, '?') ? '&' : '?').$query;
    }

    /** Null for the previous period (the default), `year`, or the custom range. */
    private function compareToken(): ?string
    {
        return match ($this->compare) {
            self::COMPARE_YEAR => $this->compare,
            self::COMPARE_CUSTOM => $this->compareStartDate !== null && $this->compareEndDate !== null
                ? PeriodToken::format($this->compareStartDate, $this->compareEndDate)
                : null,
            default => null,
        };
    }

    /**
     * @return list<string>
     */
    public function outletIds(): array
    {
        return $this->outlets;
    }

    /**
     * @return list<string>
     */
    public function channelIds(): array
    {
        return $this->channels;
    }

    /**
     * @return list<string>
     */
    public function orderTypeIds(): array
    {
        return $this->orderTypes;
    }

    public function tenantId(): ?int
    {
        return $this->tenantId;
    }

    public function usesMonthlyMart(): bool
    {
        return $this->period === 'monthly';
    }

    public function monthNumber(): ?int
    {
        $anchor = $this->monthAnchor();

        return $anchor?->month;
    }

    public function yearNumber(): ?int
    {
        $anchor = $this->monthAnchor();

        return $anchor?->year;
    }

    public function monthAnchor(): ?Carbon
    {
        $parsed = self::parseDateString($this->startDate);

        return $parsed === null ? null : Carbon::parse($parsed)->startOfDay();
    }

    /**
     * @return array{start: Carbon, end: Carbon}|null
     */
    public function dateRange(): ?array
    {
        $start = self::parseDateString($this->startDate);
        $end = self::parseDateString($this->endDate);

        if ($start === null || $end === null) {
            return null;
        }

        $startDate = Carbon::parse($start)->startOfDay();
        $endDate = Carbon::parse($end)->endOfDay();

        if ($startDate->greaterThan($endDate)) {
            [$startDate, $endDate] = [$endDate->copy()->startOfDay(), $startDate->copy()->endOfDay()];
        }

        return [
            'start' => $startDate,
            'end' => $endDate,
        ];
    }

    /**
     * @return array{start: Carbon, end: Carbon}|null
     */
    public function compareDateRange(): ?array
    {
        $start = self::parseDateString($this->compareStartDate);
        $end = self::parseDateString($this->compareEndDate);

        if ($start === null || $end === null) {
            return null;
        }

        $startDate = Carbon::parse($start)->startOfDay();
        $endDate = Carbon::parse($end)->endOfDay();

        if ($startDate->greaterThan($endDate)) {
            [$startDate, $endDate] = [$endDate->copy()->startOfDay(), $startDate->copy()->endOfDay()];
        }

        return [
            'start' => $startDate,
            'end' => $endDate,
        ];
    }

    /**
     * @return array{start: Carbon, end: Carbon}|null
     */
    public function previousDateRange(): ?array
    {
        $compareRange = $this->compareDateRange();

        if ($compareRange !== null) {
            return $compareRange;
        }

        if ($this->dateRange() === null) {
            return null;
        }

        [$start, $end] = Compare::previousPeriod(
            $this->startDate, $this->endDate, CompareAlign::from($this->align), BusinessDay::today(),
        );

        return ['start' => Carbon::parse($start)->startOfDay(), 'end' => Carbon::parse($end)->endOfDay()];
    }

    /**
     * The same scope over the comparison period, or null when there is none.
     * Its kind (a day, a week, a month, custom) is the compare dates' own, so
     * a month compared with a custom range reads the daily marts for it.
     */
    public function comparison(): ?self
    {
        $range = $this->previousDateRange();

        return $range === null ? null : $this->withDateRange(
            $range,
            PeriodToken::periodFor($range['start']->toDateString(), $range['end']->toDateString()),
        );
    }

    public function withDateRange(array $range, ?string $period = null): self
    {
        $filters = clone $this;
        $filters->period = $period ?? $this->period;
        $filters->startDate = $range['start']->toDateString();
        $filters->endDate = $range['end']->toDateString();

        return $filters;
    }

    /** The same scope across every order type, as the live band reads it. */
    public function withoutOrderTypes(): self
    {
        $filters = clone $this;
        $filters->orderTypes = [];

        return $filters;
    }

    /** The same scope across every channel and order type, as the member figures read it. */
    public function withoutDimensions(): self
    {
        $filters = $this->withoutOrderTypes();
        $filters->channels = [];

        return $filters;
    }

    /** Pin mart queries to a single outlet without changing other filter dimensions. */
    public function withPinnedOutlet(string $outletId): self
    {
        $filters = clone $this;
        $filters->outlets = [$outletId];

        return $filters;
    }

    public static function parseDateString(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        $parsed = Carbon::createFromFormat('Y-m-d', $value);

        return $parsed === false ? null : $parsed->toDateString();
    }

    /**
     * The default period on every page (Period and Comparison Guidelines
     * §5.1): Last 28 Days, the 28 days to `$reference` (today by default,
     * so far, D12), against the 28 days before.
     *
     * @return array{
     *     startDate: string,
     *     endDate: string,
     *     compareStartDate: string,
     *     compareEndDate: string,
     * }
     */
    public static function lastTwentyEightDaysRanges(?Carbon $reference = null): array
    {
        $end = ($reference ?? BusinessDay::today())->copy()->startOfDay();
        $start = $end->copy()->subDays(27);

        return [
            'startDate' => $start->toDateString(),
            'endDate' => $end->toDateString(),
            'compareStartDate' => $start->copy()->subDays(28)->toDateString(),
            'compareEndDate' => $start->copy()->subDay()->toDateString(),
        ];
    }
}
