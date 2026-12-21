<?php

namespace App\Services\AiEngine;

use App\Data\Brief\BriefItemStatus;

/**
 * The Daily Business Brief, or one of its items, attached to an Ask Beely
 * question (the AI Engine's /ask `attachment`, BriefAttachment). The engine
 * finds the brief by its closing date; items carry only text and status, as
 * the engine rejects any other field. The headline goes with the whole brief
 * only: an item is sent with `headline: null`.
 *
 * It is kept with the question it was asked with (toStored()), a copy with
 * the time the brief was written, so the question's quote reads as it did
 * when asked, whatever brief is written later.
 */
readonly class BriefAttachment
{
    public const TYPE_BRIEF = 'brief';

    public const TYPE_BRIEF_ITEM = 'brief_item';

    /**
     * @param  list<array{text: string, status: BriefItemStatus}>  $items
     */
    private function __construct(
        public string $type,
        public string $closingDate,
        public ?string $headline,
        public array $items,
        /** When the AI Engine wrote the brief (ISO 8601); not sent to the engine. */
        public ?string $writtenAt = null,
    ) {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $closingDate);

        if ($date === false || $date->format('Y-m-d') !== $closingDate) {
            throw new \InvalidArgumentException("Brief closing date must be Y-m-d, got [{$closingDate}].");
        }
    }

    /**
     * The whole brief: its headline and every item.
     *
     * @param  list<array{text: string, status: BriefItemStatus}>  $items
     */
    public static function brief(string $closingDate, string $headline, array $items, ?string $writtenAt = null): self
    {
        return new self(self::TYPE_BRIEF, $closingDate, $headline, $items, $writtenAt);
    }

    /**
     * One item of the brief, on its own: no headline.
     */
    public static function item(string $closingDate, string $text, BriefItemStatus $status, ?string $writtenAt = null): self
    {
        return new self(self::TYPE_BRIEF_ITEM, $closingDate, null, [['text' => $text, 'status' => $status]], $writtenAt);
    }

    /**
     * An attachment kept with a question (toStored()). An item kept with its
     * brief's headline, as items were before 19 Nov 2026, comes back without it.
     *
     * @param  array<string, mixed>  $stored
     */
    public static function fromStored(array $stored): self
    {
        $type = (string) $stored['type'];

        return new self(
            $type,
            (string) $stored['closing_date'],
            $type !== self::TYPE_BRIEF_ITEM && isset($stored['headline']) ? (string) $stored['headline'] : null,
            array_map(
                static fn (array $item): array => ['text' => (string) $item['text'], 'status' => BriefItemStatus::from($item['status'])],
                $stored['items'] ?? [],
            ),
            isset($stored['written_at']) ? (string) $stored['written_at'] : null,
        );
    }

    /**
     * What Ask Beely quotes above the question: the brief's headline, or the item's line.
     */
    public function quoteText(): string
    {
        return $this->type === self::TYPE_BRIEF_ITEM
            ? $this->items[0]['text']
            : (string) $this->headline;
    }

    /**
     * The copy kept with the question: what the engine is sent, and when the brief was written.
     *
     * @return array<string, mixed>
     */
    public function toStored(): array
    {
        return [...$this->toPayload(), 'written_at' => $this->writtenAt];
    }

    /**
     * The engine's attachment: `headline` is always there, null for an item.
     *
     * @return array{type: string, closing_date: string, headline: string|null, items: list<array{text: string, status: string}>}
     */
    public function toPayload(): array
    {
        return [
            'type' => $this->type,
            'closing_date' => $this->closingDate,
            'headline' => $this->headline,
            'items' => array_map(
                static fn (array $item): array => ['text' => $item['text'], 'status' => $item['status']->value],
                $this->items,
            ),
        ];
    }
}
