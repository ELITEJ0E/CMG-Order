<?php

declare(strict_types=1);

namespace App\Domain\Split;

/** Why a split was refused; each value is the stable code `InvalidSplit` answers with. */
enum SplitError: string
{
    /** Split equally takes 2 to 6 parts; by amount and by item, at least 2. */
    case PartsOutOfRange = 'split_parts_out_of_range';
    /** A part by amount is zero or less. */
    case AmountNotPositive = 'split_amount_not_positive';
    /** The parts by amount do not add up to the total. */
    case AmountsMismatch = 'split_amounts_mismatch';
    /** The same check is named twice. */
    case DuplicateCheck = 'duplicate_check';
    /** A share names a check the split does not have. */
    case UnknownCheck = 'unknown_check';
    /** A share names a line that is not on the bill. */
    case UnknownLine = 'unknown_line';
    /** A share's weight is below 1. */
    case InvalidShareWeight = 'invalid_share_weight';
    /** A line on the bill is on no check. */
    case LineNotOnACheck = 'line_not_on_a_check';
    /** A check holds no line. */
    case EmptyCheck = 'empty_check';
}
