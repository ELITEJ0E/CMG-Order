<?php

namespace App\Segments;

use App\Analytics\Rhythm;

/**
 * One test of a fact, such as "Visits in the last 28 days ≥ 3". Built only by Rules::parse(), so it is always valid
 * against the catalogue.
 *
 * `value` is null for an operator that takes none, an integer (amounts in sen, the top outlet's share in percent),
 * two integers for between, a sorted list for any of or none of, or a channel for consent. `days` is null for no window, or ever.
 */
final readonly class Condition
{
    /**
     * @param  int|list<int>|list<string>|string|null  $value
     */
    public function __construct(
        public Fact $fact,
        public Operator $operator,
        public int|array|string|null $value,
        public ?int $days,
    ) {}

    /**
     * @param  array<string, string>  $errors  messages by path, added to
     */
    public static function parse(mixed $raw, string $path, array &$errors): ?self
    {
        if (! is_array($raw)) {
            $errors[$path] = __('Choose a fact.');

            return null;
        }

        $fact = is_string($raw['fact'] ?? null) ? Fact::tryFrom($raw['fact']) : null;

        if ($fact === null) {
            $errors["{$path}.fact"] = __('Choose a fact.');

            return null;
        }

        $operator = is_string($raw['operator'] ?? null) ? Operator::tryFrom($raw['operator']) : null;

        if ($operator === null || ! in_array($operator, $fact->operators(), true)) {
            $errors["{$path}.operator"] = __('Choose how to compare.');

            return null;
        }

        $count = count($errors);
        $value = self::value($fact, $operator, $raw['value'] ?? null, "{$path}.value", $errors);
        $days = self::days($fact, $operator, $raw['days'] ?? null, "{$path}.days", $errors);

        return count($errors) === $count ? new self($fact, $operator, $value, $days) : null;
    }

    /**
     * @return array{fact: string, operator: string, value?: int|list<int>|list<string>|string, days?: int}
     */
    public function toArray(): array
    {
        return array_filter(
            ['fact' => $this->fact->value, 'operator' => $this->operator->value, 'value' => $this->value, 'days' => $this->days],
            fn (mixed $part): bool => $part !== null,
        );
    }

    /**
     * @param  array<string, string>  $errors
     * @return int|list<int>|list<string>|string|null
     */
    private static function value(Fact $fact, Operator $operator, mixed $value, string $path, array &$errors): int|array|string|null
    {
        if ($operator->takesNoValue()) {
            if ($value !== null) {
                $errors[$path] = __('This condition takes no value.');
            }

            return null;
        }

        if ($operator->comparesNumbers()) {
            return self::numbers($fact, $operator, $value, $path, $errors);
        }

        if ($operator === Operator::Granted || $operator === Operator::NotGranted) {
            if (! in_array($value, Fact::CHANNELS, true)) {
                $errors[$path] = __('Choose a value from the list.');

                return null;
            }

            return $value;
        }

        return self::anyOf($fact, $value, $path, $errors);
    }

    /**
     * @param  array<string, string>  $errors
     * @return int|list<int>|null
     */
    private static function numbers(Fact $fact, Operator $operator, mixed $value, string $path, array &$errors): int|array|null
    {
        $invalid = __('Enter a whole number from :min to :max.', ['min' => 0, 'max' => number_format($fact->maxNumber())]);

        if ($operator !== Operator::Between) {
            $number = self::wholeNumber($value, $fact->maxNumber());

            if ($number === null) {
                $errors[$path] = $invalid;
            }

            return $number;
        }

        $range = is_array($value) && array_is_list($value) && count($value) === 2
            ? array_map(fn (mixed $part): ?int => self::wholeNumber($part, $fact->maxNumber()), $value)
            : [null, null];

        if (in_array(null, $range, true)) {
            $errors[$path] = $invalid;

            return null;
        }

        if ($range[0] > $range[1]) {
            $errors[$path] = __('The first number must not be more than the second.');

            return null;
        }

        return $range;
    }

    /**
     * @param  array<string, string>  $errors
     * @return list<int>|list<string>|null
     */
    private static function anyOf(Fact $fact, mixed $value, string $path, array &$errors): ?array
    {
        if (! is_array($value) || ! array_is_list($value) || $value === []) {
            $errors[$path] = __('Choose at least one value.');

            return null;
        }

        $valid = match ($fact) {
            Fact::LifecycleStage => fn (mixed $part): bool => in_array($part, Fact::STAGES, true),
            Fact::BirthdayMonth => fn (mixed $part): bool => is_int($part) && $part >= 1 && $part <= 12,
            Fact::MainDayPart => fn (mixed $part): bool => is_string($part) && DayPart::tryFrom($part) !== null,
            Fact::VisitCadence => fn (mixed $part): bool => is_string($part) && Rhythm::tryFrom($part) !== null,
            // Genie POS IDs and tier codes: the values found in the Tenant's data (D11).
            default => fn (mixed $part): bool => is_string($part) && trim($part) !== '' && mb_strlen($part) <= 100,
        };

        if (count($value) > 100 || array_filter($value, $valid) !== $value) {
            $errors[$path] = __('Choose a value from the list.');

            return null;
        }

        $values = array_values(array_unique($value));
        sort($values);

        return $values;
    }

    /**
     * @param  array<string, string>  $errors
     */
    private static function days(Fact $fact, Operator $operator, mixed $days, string $path, array &$errors): ?int
    {
        $window = $fact->window($operator);

        if ($window === Window::None || ($window === Window::Optional && $days === null)) {
            if ($days !== null) {
                $errors[$path] = __('This condition takes no number of days.');
            }

            return null;
        }

        $number = self::wholeNumber($days, $fact->maxDays());

        if ($number === null || $number < 1) {
            $errors[$path] = __('Enter a number of days from 1 to :max.', ['max' => $fact->maxDays()]);

            return null;
        }

        return $number;
    }

    private static function wholeNumber(mixed $value, int $max): ?int
    {
        if (is_float($value) && floor($value) === $value) {
            $value = (int) $value;
        }

        return is_int($value) && $value >= 0 && $value <= $max ? $value : null;
    }
}
