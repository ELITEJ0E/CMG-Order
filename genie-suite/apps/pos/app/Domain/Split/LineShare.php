<?php

declare(strict_types=1);

namespace App\Domain\Split;

/**
 * A check's share of one line, by weight against the line's other shares. A whole line on one check is one share; a
 * line shared by two checks equally is two shares of weight 1. Weights are whole numbers, so a client shares units
 * by counting them: of a 2× line, unit 1 to check A and unit 2 shared by A and B is A 3, B 1.
 */
final readonly class LineShare
{
    public function __construct(
        public string $lineId,
        public string $checkId,
        public int $weight = 1,
    ) {}
}
