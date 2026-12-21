<?php

declare(strict_types=1);

namespace App\Domain\Menu;

/**
 * The tag a menu tile wears. An item without one is a core item, with no tag.
 */
enum ItemBadge: string
{
    /** New in the last 90 days: the tile says "New". */
    case New = 'new';
    /** On the menu for a while only: the tile says "Limited time". */
    case LimitedEdition = 'limited_edition';
}
