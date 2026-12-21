<?php

declare(strict_types=1);

namespace App\Domain\Kitchen;

/**
 * Where a kitchen round is on the Queue (B12a, the prototype's f03): New, Preparing, Ready, then Collected, which takes
 * it off the board (for a table, the runner took it out). It moves forward only, from any device at the outlet: a move
 * to the round's status or behind it changes nothing (another device was there first), a skip forward is applied. The
 * one way back is the Undo after Collected (`RoundUncollected`), to Ready. A channel's order uses it too (B12b).
 */
enum KitchenStatus: string
{
    case New = 'new';
    case Preparing = 'preparing';
    case Ready = 'ready';
    case Collected = 'collected';

    /** Its place on the Queue, from 0 (New). */
    public function rank(): int
    {
        return match ($this) {
            self::New => 0,
            self::Preparing => 1,
            self::Ready => 2,
            self::Collected => 3,
        };
    }

    public function isAfter(self $other): bool
    {
        return $this->rank() > $other->rank();
    }

    /** Whether the kitchen has made it: its lines are served (Ready or Collected). */
    public function isServed(): bool
    {
        return $this->rank() >= self::Ready->rank();
    }
}
