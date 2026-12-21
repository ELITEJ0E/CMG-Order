<?php

namespace App\Services\Cards\Adapters;

use App\Data\Cards\CardId;
use App\Data\Sales\MixRowData;
use App\Data\Sales\MixSegmentRowData;
use App\Data\Sales\MixSpreadRowData;
use App\Services\Cards\CardAdapter;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Sales\SalesMix;
use App\Services\Sales\SalesMixLens;
use App\Services\Sales\SalesMixPage;
use InvalidArgumentException;

/**
 * The mix cards, each lens's four: its mix on Sales (`sales.{lens}-mix`,
 * MixRowData from SalesMix), and its page's three panels (`sales.{mix}`
 * the segments, `.share-over-time` the same segments with their shares
 * through the period, `.by-outlet` the segments with the outlet and region
 * spreads), from SalesMixPage, which reads once per lens however many of
 * the three are on the board.
 */
final class MixCards implements CardAdapter
{
    public function __construct(
        private readonly SalesMix $salesMix,
        private readonly SalesMixPage $salesMixPage,
    ) {}

    public static function cards(): array
    {
        $cards = array_map(fn (SalesMixLens $lens) => self::mix($lens), SalesMixLens::cases());

        foreach (SalesMixLens::cases() as $lens) {
            $cards = [...$cards, self::segments($lens), self::shareOverTime($lens), self::byOutlet($lens)];
        }

        return $cards;
    }

    /**
     * @return array<string, list<MixRowData>|list<MixSegmentRowData>|array{segments: list<MixSegmentRowData>, byOutlet: list<MixSpreadRowData>, byRegion: list<MixSpreadRowData>}>
     */
    public function resolve(array $cards, DashboardFilters $filters): array
    {
        $figures = [];

        foreach ($cards as $card) {
            [$lens, $panel] = self::panel($card);

            $figures[$card->value] = match ($panel) {
                'mix' => $this->salesMix->for($filters, $lens),
                'segments', 'share-over-time' => $this->salesMixPage->for($filters, $lens)['segments'],
                'by-outlet' => $this->salesMixPage->for($filters, $lens),
            };
        }

        return $figures;
    }

    /**
     * The lens a card is over and which of its panels it draws.
     *
     * @return array{0: SalesMixLens, 1: 'mix'|'segments'|'share-over-time'|'by-outlet'}
     */
    private static function panel(CardId $card): array
    {
        foreach (SalesMixLens::cases() as $lens) {
            $panel = match ($card) {
                self::mix($lens) => 'mix',
                self::segments($lens) => 'segments',
                self::shareOverTime($lens) => 'share-over-time',
                self::byOutlet($lens) => 'by-outlet',
                default => null,
            };

            if ($panel !== null) {
                return [$lens, $panel];
            }
        }

        throw new InvalidArgumentException("{$card->value} is not a mix card");
    }

    private static function mix(SalesMixLens $lens): CardId
    {
        return CardId::from("sales.{$lens->value}-mix");
    }

    private static function segments(SalesMixLens $lens): CardId
    {
        return CardId::from("sales.{$lens->path()}");
    }

    private static function shareOverTime(SalesMixLens $lens): CardId
    {
        return CardId::from("sales.{$lens->path()}.share-over-time");
    }

    private static function byOutlet(SalesMixLens $lens): CardId
    {
        return CardId::from("sales.{$lens->path()}.by-outlet");
    }
}
