<?php

declare(strict_types=1);

namespace Genie\Shared\Support;

/**
 * Small framework-agnostic string helpers shared across apps.
 */
final class Str
{
    /**
     * Build a URL-safe slug from arbitrary text.
     */
    public static function slug(string $value, string $separator = '-'): string
    {
        $value = strtolower(trim($value));
        $value = preg_replace('/[^a-z0-9]+/', $separator, $value) ?? '';

        return trim($value, $separator);
    }
}
