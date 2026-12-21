<?php

namespace App\Services\Cards;

use App\Data\Cards\CardId;
use App\Services\Cards\Adapters\BreakdownCards;
use App\Services\Cards\Adapters\KpiCards;
use App\Services\Cards\Adapters\LiveUpdatesCards;
use App\Services\Cards\Adapters\MixCards;
use App\Services\Cards\Adapters\MoversCards;
use App\Services\Cards\Adapters\OneOffCards;
use App\Services\Cards\Adapters\OutletRankingCards;
use App\Services\Cards\Adapters\TableCards;
use App\Services\Cards\Adapters\TodaysBriefCards;
use App\Services\Cards\Adapters\TrendCards;

/**
 * The card families built so far: a card is `available` (offered in Add
 * Cards, allowed in a layout) once its family's adapter is listed here.
 */
final class CardAdapters
{
    /** @var list<class-string<CardAdapter>> */
    public const FAMILIES = [
        TodaysBriefCards::class,
        LiveUpdatesCards::class,
        KpiCards::class,
        TrendCards::class,
        BreakdownCards::class,
        MixCards::class,
        TableCards::class,
        OneOffCards::class,
        OutletRankingCards::class,
        MoversCards::class,
    ];

    /** @var array<string, class-string<CardAdapter>>|null */
    private static ?array $byCard = null;

    /** @return class-string<CardAdapter>|null */
    public static function for(CardId $card): ?string
    {
        if (self::$byCard === null) {
            self::$byCard = [];

            foreach (self::FAMILIES as $family) {
                foreach ($family::cards() as $id) {
                    self::$byCard[$id->value] = $family;
                }
            }
        }

        return self::$byCard[$card->value] ?? null;
    }
}
