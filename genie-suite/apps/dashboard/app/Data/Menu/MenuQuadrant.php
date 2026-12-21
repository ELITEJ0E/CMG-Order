<?php

namespace App\Data\Menu;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Where an item sits in Menu Engineering (Kasavana and Smith): popular or
 * not, by its share of units, and profitable or not, by its gross profit per
 * unit.
 */
#[TypeScript(location: ['Menu'])]
enum MenuQuadrant: string
{
    /** Popular and profitable. */
    case Star = 'star';

    /** Popular, less profitable. */
    case Plowhorse = 'plowhorse';

    /** Profitable, less popular. */
    case Puzzle = 'puzzle';

    /** Neither. */
    case Dog = 'dog';

    public static function of(bool $popular, bool $profitable): self
    {
        return match (true) {
            $popular && $profitable => self::Star,
            $popular => self::Plowhorse,
            $profitable => self::Puzzle,
            default => self::Dog,
        };
    }
}
