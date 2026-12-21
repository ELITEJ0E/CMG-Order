<?php

namespace App\Services\AiData\Cards;

use App\Data\Cards\CardDefinitionData;
use App\Data\Cards\CardFilter;
use App\Services\AiData\TenantRoster;
use App\Services\Dashboard\DashboardFilterOptions;
use App\Services\Dashboard\DashboardFilters;
use Genie\Period\PeriodToken;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The global filters a card is read under, as the Dashboard's cards take
 * them (plan stage 3, 3): the period, the dates it's compared with, and
 * outlets (as Mask Tokens), channels and order types. With no compare dates
 * the comparison is the period just before, as on the Dashboard. A filter a
 * card can't apply isn't an error: the card answers without it and says so
 * (`notApplied()`).
 */
final class CardFilters
{
    /** The request keys these filters are read from. */
    public const KEYS = ['start_date', 'end_date', 'compare_start_date', 'compare_end_date', 'outlet_tokens', 'channels', 'order_types'];

    /**
     * @param  list<string>  $outletTokens
     * @param  list<string>  $channels
     * @param  list<string>  $orderTypes
     */
    private function __construct(
        public readonly DashboardFilters $dashboard,
        public readonly array $outletTokens,
        public readonly array $channels,
        public readonly array $orderTypes,
    ) {}

    /**
     * The filters of a request, for the grant's Tenant. A list is repeated
     * keys' array or one comma-separated string.
     *
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException naming the allowed values of a bad one
     */
    public static function from(array $input, int $tenantId): self
    {
        foreach (['outlet_tokens', 'channels', 'order_types'] as $list) {
            if (is_string($input[$list] ?? null)) {
                $input[$list] = array_values(array_filter(explode(',', $input[$list]), fn (string $value): bool => $value !== ''));
            }
        }

        $channels = self::options(DashboardFilterOptions::channels($tenantId), DashboardFilters::ALL_CHANNELS);
        $orderTypes = self::options(DashboardFilterOptions::orderTypes($tenantId), DashboardFilters::ALL_ORDER_TYPES);

        $valid = Validator::make($input, [
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'compare_start_date' => ['nullable', 'required_with:compare_end_date', 'date_format:Y-m-d'],
            'compare_end_date' => ['nullable', 'required_with:compare_start_date', 'date_format:Y-m-d', 'after_or_equal:compare_start_date'],
            'outlet_tokens' => ['nullable', 'array'],
            'outlet_tokens.*' => ['string'],
            'channels' => ['nullable', 'array'],
            'channels.*' => ['string', Rule::in($channels)],
            'order_types' => ['nullable', 'array'],
            'order_types.*' => ['string', Rule::in($orderTypes)],
        ], [
            'compare_start_date.required_with' => 'Send compare_start_date and compare_end_date together, or neither.',
            'compare_end_date.required_with' => 'Send compare_start_date and compare_end_date together, or neither.',
            'channels.*.in' => 'The channel must be one of this Tenant\'s: '.implode(', ', $channels).'.',
            'order_types.*.in' => 'The order type must be one of this Tenant\'s: '.implode(', ', $orderTypes).'.',
        ])->validate();

        $outletTokens = array_values(array_unique($valid['outlet_tokens'] ?? []));
        $compare = isset($valid['compare_start_date'], $valid['compare_end_date'])
            ? [$valid['compare_start_date'], $valid['compare_end_date']]
            : null;

        $dashboard = (new DashboardFilters(
            outlets: app(TenantRoster::class)->outletIds($tenantId, $outletTokens),
            channels: array_values(array_unique($valid['channels'] ?? [])),
            orderTypes: array_values(array_unique($valid['order_types'] ?? [])),
            period: PeriodToken::periodFor($valid['start_date'], $valid['end_date']),
            startDate: $valid['start_date'],
            endDate: $valid['end_date'],
            tenantId: $tenantId,
        ))->comparedBy($compare === null ? DashboardFilters::COMPARE_PREVIOUS : DashboardFilters::COMPARE_CUSTOM, $compare);

        return new self($dashboard, $outletTokens, $dashboard->channels, $dashboard->orderTypes);
    }

    /**
     * The filters `$card` applied, in the AI Engine's AnswerFilters shape:
     * the period and its comparison, then the lists that were set.
     *
     * @return array<string, mixed>
     */
    public function applied(CardDefinitionData $card): array
    {
        $applied = [];

        if ($this->takes($card, CardFilter::Period)) {
            $applied['period'] = ['start' => $this->dashboard->startDate, 'end' => $this->dashboard->endDate];
            $applied['compare_period'] = ['start' => $this->dashboard->compareStartDate, 'end' => $this->dashboard->compareEndDate];
        }

        foreach ($this->lists() as $key => [$filter, $values]) {
            if ($values !== [] && $this->takes($card, $filter)) {
                $applied[$key] = $values;
            }
        }

        return $applied;
    }

    /**
     * The filters set that `$card` can't apply: it answered without them.
     * The period is always set.
     *
     * @return list<string>
     */
    public function notApplied(CardDefinitionData $card): array
    {
        $not = $this->takes($card, CardFilter::Period) ? [] : ['period'];

        foreach ($this->lists() as $key => [$filter, $values]) {
            if ($values !== [] && ! $this->takes($card, $filter)) {
                $not[] = $key;
            }
        }

        return $not;
    }

    /** @return array<string, array{0: CardFilter, 1: list<string>}> */
    private function lists(): array
    {
        return [
            'outlet_tokens' => [CardFilter::Outlets, $this->outletTokens],
            'channels' => [CardFilter::Channels, $this->channels],
            'order_types' => [CardFilter::OrderTypes, $this->orderTypes],
        ];
    }

    private function takes(CardDefinitionData $card, CardFilter $filter): bool
    {
        return in_array($filter, $card->filters, true);
    }

    /**
     * @param  list<array{id: string, label: string}>  $options
     * @return list<string>
     */
    private static function options(array $options, string $all): array
    {
        return array_values(array_filter(array_column($options, 'id'), fn (string $id): bool => $id !== $all));
    }
}
