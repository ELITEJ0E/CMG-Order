<?php

namespace App\Data\Cards;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * What a card is, as the Add Cards library's tabs sort them. With `wide` and
 * `rows` it sets the card's size on the grid (CardDefinitionData::cells()).
 */
#[TypeScript(location: ['Cards'])]
enum CardKind: string
{
    /** Today's Brief, Live Updates: two columns, one row. */
    case Today = 'today';

    /** One measure's figure: one column, one row. */
    case Kpi = 'kpi';

    /** Two columns (four if wide), one or two rows. */
    case Chart = 'chart';

    /** Two columns (four if wide), one or two rows. */
    case Table = 'table';
}
