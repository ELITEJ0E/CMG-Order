<?php

declare(strict_types=1);

namespace App\Domain\Staff;

use SensitiveParameter;

/**
 * A PIN's hash: bcrypt at cost 10 in the `$2b$` form, so a device verifies a PIN offline with any standard bcrypt
 * (Dart's included). `$2b$` is PHP's `$2y$` under the name OpenBSD and most libraries use; `password_verify` takes
 * both. At cost 10 a check takes about 50 ms on a tablet, which the PIN pad can afford.
 */
final class PinHash
{
    public const int COST = 10;

    public const string PREFIX = '$2b$';

    public static function make(Pin $pin): string
    {
        return self::PREFIX.substr(password_hash($pin->digits, PASSWORD_BCRYPT, ['cost' => self::COST]), strlen(self::PREFIX));
    }

    /**
     * Whether the PIN typed matches the hash. Any string may be typed: one that is not a valid PIN never matches a
     * valid PIN's hash.
     */
    public static function check(#[SensitiveParameter] string $pin, string $hash): bool
    {
        return password_verify($pin, $hash);
    }
}
