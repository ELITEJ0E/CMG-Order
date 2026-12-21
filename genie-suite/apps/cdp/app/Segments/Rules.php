<?php

namespace App\Segments;

/**
 * A Segment's rules (D4): every line must match, and a line is a condition or a group where any one condition is
 * enough. One level only, so `A AND (B OR C)` can be built and `(A AND B) OR (C AND D)` cannot. No lines match every
 * Member. Stored in Segment Versions as
 *
 *     { "all": [ condition | { "any": [condition, …] } ] }
 *
 * where a condition is { "fact", "operator", "value"?, "days"? }.
 */
final readonly class Rules
{
    public const MAX_LINES = 30;

    public const MAX_GROUP = 10;

    /**
     * @param  list<Condition|list<Condition>>  $lines  a list is a group
     */
    private function __construct(public array $lines) {}

    /**
     * No lines: every Member, as Compare's baseline counts them (slice 12, D15).
     */
    public static function everyone(): self
    {
        return new self([]);
    }

    /**
     * @throws InvalidRules with a message for each path that is wrong (`all.1.any.0.value`)
     */
    public static function parse(mixed $tree): self
    {
        $errors = [];

        if (! is_array($tree) || ! is_array($tree['all'] ?? null) || ! array_is_list($tree['all'])) {
            throw new InvalidRules(['all' => __('The rules could not be read.')]);
        }

        if (count($tree['all']) > self::MAX_LINES) {
            throw new InvalidRules(['all' => __('A Segment has at most :max lines.', ['max' => self::MAX_LINES])]);
        }

        $lines = [];

        foreach ($tree['all'] as $index => $line) {
            $path = "all.{$index}";

            if (! is_array($line) || ! array_key_exists('any', $line)) {
                $lines[] = Condition::parse($line, $path, $errors);

                continue;
            }

            $group = $line['any'];

            if (! is_array($group) || ! array_is_list($group) || $group === []) {
                $errors[$path] = __('A group needs at least one condition.');

                continue;
            }

            if (count($group) > self::MAX_GROUP) {
                $errors[$path] = __('A group has at most :max conditions.', ['max' => self::MAX_GROUP]);

                continue;
            }

            $conditions = [];

            foreach ($group as $position => $condition) {
                if (is_array($condition) && array_key_exists('any', $condition)) {
                    $errors["{$path}.any.{$position}"] = __('A group cannot hold another group.');

                    continue;
                }

                $conditions[] = Condition::parse($condition, "{$path}.any.{$position}", $errors);
            }

            $lines[] = $conditions;
        }

        if ($errors !== []) {
            throw new InvalidRules($errors);
        }

        /** @var list<Condition|list<Condition>> $lines */
        return new self($lines);
    }

    /**
     * Every condition, in groups or not.
     *
     * @return list<Condition>
     */
    public function conditions(): array
    {
        return array_merge(...array_map(fn (Condition|array $line): array => is_array($line) ? $line : [$line], $this->lines));
    }

    /**
     * @return array{all: list<array<string, mixed>>}
     */
    public function toArray(): array
    {
        return ['all' => array_map(
            fn (Condition|array $line): array => is_array($line)
                ? ['any' => array_map(fn (Condition $condition): array => $condition->toArray(), $line)]
                : $line->toArray(),
            $this->lines,
        )];
    }

    /**
     * These rules and one more condition every Member must match: a Campaign's Preferred Outlet (PreferredOutlets).
     */
    public function and(Condition $condition): self
    {
        return new self([...$this->lines, $condition]);
    }

    public function equals(self $other): bool
    {
        return $this->toArray() === $other->toArray();
    }
}
