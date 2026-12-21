<?php

declare(strict_types=1);

namespace App\Domain\Menu;

enum ModifierViolationCode: string
{
    /** A group the item requires has nothing chosen. */
    case RequiredGroupMissing = 'required_group_missing';
    /** A group has some choices, but fewer than its min. */
    case UnderMin = 'under_min';
    /** A group has more choices (quantities counted) than its max. */
    case OverMax = 'over_max';
    /** The item offers no such group. */
    case UnknownGroup = 'unknown_group';
    /** The group has no such option. */
    case UnknownOption = 'unknown_option';
    /** An option chosen more than once does not take a quantity. */
    case QuantityNotAllowed = 'quantity_not_allowed';
}
