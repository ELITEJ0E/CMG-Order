<?php

namespace App\Data\Cards;

use App\Data\Shared\Coverage;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One card of the Add Cards library (card-registry.md, What a card is): what
 * it is, never its figures. Customise lays cards out from these; the card
 * adapters (CardResolver) fill them in.
 */
#[TypeScript(location: ['Cards'])]
class CardDefinitionData extends Data
{
    public function __construct(
        public readonly CardId $id,
        public readonly CardKind $kind,
        /** The library's name for it, as the card's own title reads. */
        public readonly string $title,
        /** What the card shows, where it has a tooltip of its own. */
        public readonly ?string $tooltip,
        public readonly Area $area,
        /**
         * The subheading Add Cards lists it under within its group, in English
         * (the prototype's `bz-lib-page`): mostly the page it comes from, as
         * "Net Sales" or "Fulfilment". Null for a card straight under its group:
         * Today's, and Sales' overview cards.
         */
        public readonly ?string $section,
        /** A chart or table across all four columns instead of two (the prototype's `bz-s2w`). */
        public readonly bool $wide,
        /**
         * Its height on the grid, in rows of a KPI card: 1 for a KPI or Today
         * card, and for a chart or table whose content fits one row (the
         * prototype's `bz-s2h`); 2 for the other charts and tables.
         */
        public readonly int $rows,
        /** @var list<CardFilter> The filters it follows; the rest show "Not filtered by …". */
        public readonly array $filters,
        /** How far its figures run; a cut-off other than the page's shows on the card. */
        public readonly Coverage $coverage,
        /** True once its family has an adapter: Add Cards offers available cards only. */
        public readonly bool $available,
    ) {}

    /**
     * The grid cells it takes, which the 48-cell limit counts (HITL 51 a): a
     * KPI card 1, a Today card 2, a chart or table 2 a row, a wide one 4 a row.
     */
    public function cells(): int
    {
        return match ($this->kind) {
            CardKind::Kpi => 1,
            CardKind::Today => 2,
            CardKind::Chart, CardKind::Table => ($this->wide ? 4 : 2) * $this->rows,
        };
    }
}
