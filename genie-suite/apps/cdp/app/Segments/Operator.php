<?php

namespace App\Segments;

/**
 * How a condition compares a fact. Stored in Segment Versions, so a case's value never changes.
 */
enum Operator: string
{
    // Dates: in the last N days, not in them (but at some time), or never.
    case Within = 'within';
    case NotWithin = 'not_within';
    case Never = 'never';

    // Numbers.
    case AtLeast = 'gte';
    case AtMost = 'lte';
    case Equals = 'eq';
    case Between = 'between';

    // Values: any of the listed ones, or a value but none of them.
    case AnyOf = 'in';
    case NoneOf = 'not_in';

    // The usual gap with one day visited (slice 10, D3).
    case Unknown = 'unknown';

    // The birth month: the month of the business day after the as-of date.
    case CurrentMonth = 'current_month';

    // Consent on one channel.
    case Granted = 'granted';
    case NotGranted = 'not_granted';

    // A yes-or-no fact (slice 13g, D20).
    case Yes = 'yes';
    case No = 'no';

    public function comparesNumbers(): bool
    {
        return in_array($this, [self::AtLeast, self::AtMost, self::Equals, self::Between], true);
    }

    public function takesNoValue(): bool
    {
        return in_array($this, [self::Within, self::NotWithin, self::Never, self::Unknown, self::CurrentMonth, self::Yes, self::No], true);
    }
}
