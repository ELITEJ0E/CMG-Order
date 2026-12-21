<?php

declare(strict_types=1);

namespace App\Domain\Order;

use App\Domain\Kitchen\KitchenStatus;
use DateTimeImmutable;

/**
 * A kitchen round of an order (B9; a takeaway's too since B12a): the unsent lines sent together, by whom, from which
 * device and when. Its lines carry its ID (`OrderLine::$roundId`). Rounds only append (ADR-050): two devices sending
 * to one table both keep theirs. Each is one card on the Queue and one kitchen ticket: its kitchen `status` (B12a), and
 * when it reached it (`statusAt`; its `sentAt` while New).
 */
final readonly class Round
{
    public function __construct(
        public string $id,
        public DateTimeImmutable $sentAt,
        public string $sentBy,
        public string $deviceId,
        public KitchenStatus $status,
        public DateTimeImmutable $statusAt,
    ) {}

    /** This round at the kitchen status, reached at the time. */
    public function with(KitchenStatus $status, DateTimeImmutable $statusAt): self
    {
        return new self($this->id, $this->sentAt, $this->sentBy, $this->deviceId, $status, $statusAt);
    }
}
