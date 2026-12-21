<?php

declare(strict_types=1);

namespace App\Domain\Table;

/**
 * A table's shape on the floor plan, which fixes its size on the board (the prototype's `SZ30`: Square 104, Circle
 * 136, Long 176 × 104). Only a Long table turns, standing up as 104 × 176.
 */
enum TableShape: string
{
    case Square = 'square';
    case Circle = 'circle';
    case Long = 'long';

    /** The prototype's shape for a table with no shape of its own: 2 seats Square, 3 or 4 Circle, more Long. */
    public static function forSeats(int $seats): self
    {
        return match (true) {
            $seats <= 2 => self::Square,
            $seats <= 4 => self::Circle,
            default => self::Long,
        };
    }

    public function canTurn(): bool
    {
        return $this === self::Long;
    }

    /**
     * Its width and height on the board, in px, turned by `$rotation` degrees (0 or 90).
     *
     * @return array{0: int, 1: int}
     */
    public function size(int $rotation = 0): array
    {
        $size = match ($this) {
            self::Square => [104, 104],
            self::Circle => [136, 136],
            self::Long => [176, 104],
        };

        return $rotation === 90 ? [$size[1], $size[0]] : $size;
    }
}
