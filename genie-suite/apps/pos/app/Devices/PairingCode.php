<?php

namespace App\Devices;

use SensitiveParameter;

/**
 * The one-time code that pairs a device: 8 characters from an alphabet without 0, 1, I, L and O, so it is read off a
 * screen and typed on a tablet without mistakes. 31⁸ is about 8.5 × 10¹¹ codes, each live for 10 minutes and used
 * once, behind a hard rate limit. Typed codes may be lower case, and spaces and hyphens are ignored.
 */
final class PairingCode
{
    public const ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    public const LENGTH = 8;

    public const LIFETIME_MINUTES = 10;

    public static function generate(): string
    {
        $last = strlen(self::ALPHABET) - 1;

        return implode('', array_map(fn () => self::ALPHABET[random_int(0, $last)], range(1, self::LENGTH)));
    }

    /**
     * The code as generated, from what was typed; null when it cannot be a code.
     */
    public static function normalize(#[SensitiveParameter] string $typed): ?string
    {
        $code = strtoupper(str_replace([' ', '-'], '', $typed));

        return preg_match('/^['.self::ALPHABET.']{'.self::LENGTH.'}$/D', $code) === 1 ? $code : null;
    }

    public static function hash(#[SensitiveParameter] string $code): string
    {
        return hash('sha256', $code);
    }
}
