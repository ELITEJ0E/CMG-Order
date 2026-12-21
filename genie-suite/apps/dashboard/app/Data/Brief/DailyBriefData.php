<?php

namespace App\Data\Brief;

use App\Models\DailyBrief;
use App\Models\DailyBriefItem;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Today's Brief on My Dashboard: the Tenant's latest Daily Business Brief, a
 * headline and its items. Each item's context stays on the server for Ask
 * Beely; the card shows only the line.
 */
#[TypeScript(location: ['Brief'])]
class DailyBriefData extends Data
{
    public function __construct(
        public readonly int $id,
        public readonly string $headline,
        /** The trading day it was written from (Y-m-d). */
        public readonly string $closingDate,
        /** When the AI Engine wrote it (ISO 8601). */
        public readonly string $writtenAt,
        /** @var list<DailyBriefItemData> Most urgent first, as the engine ranks them. */
        public readonly array $items,
    ) {}

    public static function fromModel(DailyBrief $brief): self
    {
        return new self(
            id: $brief->id,
            headline: $brief->headline,
            closingDate: $brief->closing_date->format('Y-m-d'),
            writtenAt: $brief->writtenAt()->toIso8601String(),
            items: $brief->items
                ->map(fn (DailyBriefItem $item): DailyBriefItemData => new DailyBriefItemData($item->id, $item->text, $item->status))
                ->values()
                ->all(),
        );
    }
}
