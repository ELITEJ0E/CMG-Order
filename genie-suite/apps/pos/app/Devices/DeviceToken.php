<?php

namespace App\Devices;

use SensitiveParameter;

/**
 * A device's credential on the terminal API: 40 random bytes, base64url, after a `posd_` prefix that secret scanners
 * can match. It is shown once, when the device pairs; the POS keeps only its SHA-256, which is enough to look it up
 * (the token is random, so no salt or slow hash is needed).
 */
final class DeviceToken
{
    public const PREFIX = 'posd_';

    private const BYTES = 40;

    public static function generate(): string
    {
        return self::PREFIX.rtrim(strtr(base64_encode(random_bytes(self::BYTES)), '+/', '-_'), '=');
    }

    public static function hash(#[SensitiveParameter] string $token): string
    {
        return hash('sha256', $token);
    }
}
