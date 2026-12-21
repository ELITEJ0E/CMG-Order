<?php

namespace App\Analytics;

/**
 * A Member Trends figure with a page of its own (CDP hi-fi v1.0 `members-total.html` … `went-quiet.html`, HITL 3
 * group A, A2), by its page's name. Each draws its own line and the lines it can be set beside, then its breakdown.
 */
enum MemberMeasure: string
{
    case Total = 'members-total';
    case New = 'new-members';
    case Active = 'active-members';
    case ActiveRate = 'active-rate';
    case SecondOrderRate = 'second-order-rate';
    case Lapsing = 'lapsing';
    case CameBack = 'came-back';
    case WentQuiet = 'went-quiet';

    /**
     * Its own line first, then the ones Compare with can set beside it (each prototype page's `compares`).
     *
     * @return list<string>
     */
    public function lines(): array
    {
        return match ($this) {
            self::Total => ['total', 'new', 'active'],
            self::New => ['new', 'secondOrderRate', 'orderedAgain'],
            self::Active => ['active', 'activeRate', 'new', 'cameBack', 'wentQuiet'],
            self::ActiveRate => ['activeRate', 'active', 'total'],
            self::SecondOrderRate => ['secondOrderRate', 'cohort', 'orderedAgain', 'average'],
            self::Lapsing => ['lapsing', 'wentQuiet', 'cameBack'],
            self::CameBack => ['cameBack', 'wentQuiet', 'new', 'cameBackRate'],
            self::WentQuiet => ['wentQuiet', 'cameBack', 'new', 'wentQuietRate'],
        };
    }

    /**
     * Its breakdown's tabs, in the prototype's order.
     *
     * @return list<string>
     */
    public function parts(): array
    {
        return match ($this) {
            self::Total => ['tier', 'stage', 'joinSource'],
            self::New => ['outlet', 'joinSource', 'firstChannel'],
            self::Active => ['tier', 'channel', 'movement', 'rhythm'],
            self::ActiveRate => ['tier'],
            self::SecondOrderRate => ['outlet', 'joinSource', 'firstChannel'],
            self::Lapsing => ['tier', 'channel'],
            self::CameBack => ['from', 'tier', 'rhythm'],
            self::WentQuiet => ['to', 'tier', 'rhythm', 'channel'],
        };
    }

    /**
     * Whether it is a share of Members, which does not add up: its breakdown gives each part's own rate over its weight.
     */
    public function isRate(): bool
    {
        return in_array($this, [self::ActiveRate, self::SecondOrderRate], true);
    }

    /**
     * Whether it is Members on a day (read on the period's last day, against the day before the period) rather than
     * a flow over the dates (against the period before).
     */
    public function isStock(): bool
    {
        return in_array($this, [self::Total, self::Active, self::ActiveRate, self::Lapsing], true);
    }

    /**
     * Whether it follows the outlets picked, by where each Member joined (CDP hi-fi `cards-lifecycle.js`; HITL 16):
     * New Members and the Second-Order Rate. The rest are the brand's.
     */
    public function followsOutlets(): bool
    {
        return in_array($this, [self::New, self::SecondOrderRate], true);
    }
}
