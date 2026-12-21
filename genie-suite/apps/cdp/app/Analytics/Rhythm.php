<?php

namespace App\Analytics;

/**
 * A Member's Rhythm (slice 12, D9): their Usual Gap in the Prebuilt Segments' bands, so a Rhythm on a page and its
 * Prebuilt Segment are always the same Members. The bands compare whole days, as the rules do.
 */
enum Rhythm: string
{
    case Weekly = 'weekly';
    case Fortnightly = 'fortnightly';
    case Monthly = 'monthly';
    case Occasional = 'occasional';
    case NotKnownYet = 'not_known_yet';

    /**
     * The rule line that picks the band's Members, as a Segment names it (CDP prototype v1.1 `seg-model.js`): "Visit
     * Cadence is Weekly Regulars". The Prebuilt Segments and *Save as Segment* use it.
     *
     * @return array{fact: string, operator: string, value: list<string>}
     */
    public function rule(): array
    {
        return ['fact' => 'visit_cadence', 'operator' => 'in', 'value' => [$this->value]];
    }

    /**
     * The band by the Usual Gap: the conditions `sql()` writes, and so what `rule()` tests.
     *
     * @return array{fact: string, operator: string, value?: int|list<int>}
     */
    private function condition(): array
    {
        return match ($this) {
            self::Weekly => ['fact' => 'usual_gap_days', 'operator' => 'lte', 'value' => 7],
            self::Fortnightly => ['fact' => 'usual_gap_days', 'operator' => 'between', 'value' => [8, 14]],
            self::Monthly => ['fact' => 'usual_gap_days', 'operator' => 'between', 'value' => [15, 30]],
            self::Occasional => ['fact' => 'usual_gap_days', 'operator' => 'gte', 'value' => 31],
            self::NotKnownYet => ['fact' => 'usual_gap_days', 'operator' => 'unknown'],
        };
    }

    /**
     * The band of a Usual Gap column in SQL, by the same conditions, whole days as the rules round them: each Member's
     * Rhythm in a breakdown (Member Trends' figure pages, HITL 3 group A).
     */
    public static function sql(string $column): string
    {
        $days = "round({$column})";
        $when = array_map(function (self $rhythm) use ($column, $days): string {
            $condition = $rhythm->condition();
            $test = match ($condition['operator']) {
                'lte' => "{$days} <= {$condition['value']}",
                'gte' => "{$days} >= {$condition['value']}",
                'between' => "{$days} between {$condition['value'][0]} and {$condition['value'][1]}",
                'unknown' => "{$column} is null",
            };

            return "when {$test} then '{$rhythm->value}'";
        }, self::cases());

        return 'case '.implode(' ', $when).' end';
    }

    public function label(): string
    {
        return match ($this) {
            self::Weekly => __('Weekly'),
            self::Fortnightly => __('Fortnightly'),
            self::Monthly => __('Monthly'),
            self::Occasional => __('Occasional'),
            self::NotKnownYet => __('Not known yet'),
        };
    }
}
