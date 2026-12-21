<?php

declare(strict_types=1);

namespace App\Domain\Table;

/**
 * The floor plan's board: 1600 × 1100 px, with every table's top left corner on the 24 px grid and the whole table on
 * the board. A table turns by 90 degrees only, and only a Long one.
 */
final class FloorBoard
{
    public const WIDTH = 1600;

    public const HEIGHT = 1100;

    public const GRID = 24;

    /** @var list<int> */
    public const ROTATIONS = [0, 90];

    /**
     * What is wrong with placing a table of `$shape` at `$x`, `$y` turned by `$rotation`, by field (`x`, `y`,
     * `rotation`); empty when it fits.
     *
     * @return array<string, string>
     */
    public static function problems(TableShape $shape, int $x, int $y, int $rotation): array
    {
        $problems = [];

        if (! in_array($rotation, self::ROTATIONS, true)) {
            $problems['rotation'] = 'A table turns by 0 or 90 degrees.';
        } elseif ($rotation !== 0 && ! $shape->canTurn()) {
            $problems['rotation'] = 'Only a long table turns.';
        }

        [$width, $height] = $shape->size(in_array($rotation, self::ROTATIONS, true) ? $rotation : 0);

        foreach (['x' => [$x, self::WIDTH - $width], 'y' => [$y, self::HEIGHT - $height]] as $axis => [$value, $max]) {
            if ($value % self::GRID !== 0) {
                $problems[$axis] = "The table's {$axis} is on the ".self::GRID.' px grid.';
            } elseif ($value < 0 || $value > $max) {
                $problems[$axis] = "The table's {$axis} keeps it on the board: 0 to {$max}.";
            }
        }

        return $problems;
    }
}
