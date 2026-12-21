<?php

namespace App\Analytics;

/**
 * A Lifecycle Stage as the warehouse holds it (slice 8, D3), in the order the pages list them: the stages a Visit
 * starts, calm to alarming, then Members who never visited.
 */
enum Stage: string
{
    case Active = 'active';
    case Lapsing = 'lapsing';
    case AtRisk = 'at_risk';
    case Dormant = 'dormant';
    case NeverVisited = 'never_visited';

    public function label(): string
    {
        return match ($this) {
            self::Active => __('Active'),
            self::Lapsing => __('Lapsing'),
            self::AtRisk => __('At risk'),
            self::Dormant => __('Dormant'),
            self::NeverVisited => __('Never visited'),
        };
    }

    /**
     * The stages a Member with a Visit can be in.
     *
     * @return list<self>
     */
    public static function visited(): array
    {
        return [self::Active, self::Lapsing, self::AtRisk, self::Dormant];
    }
}
