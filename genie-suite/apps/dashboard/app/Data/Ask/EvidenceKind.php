<?php

namespace App\Data\Ask;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * What an answer's evidence names, as the detail slide-in calls it
 * (`?preview=outlet:` or `?preview=item:`). The engine says "product" for an
 * item.
 */
#[TypeScript(location: ['Ask'])]
enum EvidenceKind: string
{
    case Outlet = 'outlet';
    case Item = 'item';

    public static function fromEngine(mixed $type): ?self
    {
        return match ($type) {
            'outlet' => self::Outlet,
            'product' => self::Item,
            default => null,
        };
    }
}
