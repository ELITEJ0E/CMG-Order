<?php

namespace App\Sync;

/**
 * A place in an outlet's change feed: the number of the last change a device has. Opaque to the device (base64url of
 * `v1:{outlet}:{number}`), so its form can change; bound to the outlet, so a cursor from another outlet is refused
 * rather than read as this one's.
 */
final readonly class Cursor
{
    private const VERSION = 'v1';

    public function __construct(public string $outletId, public int $number) {}

    /** The cursor a device sent, or null when it is not one of this outlet's. */
    public static function decode(string $cursor, string $outletId): ?self
    {
        $decoded = base64_decode(strtr($cursor, '-_', '+/'), true);
        $parts = $decoded === false ? [] : explode(':', $decoded);

        if (count($parts) !== 3 || $parts[0] !== self::VERSION || $parts[1] !== $outletId || preg_match('/^(0|[1-9]\d{0,17})$/D', $parts[2]) !== 1) {
            return null;
        }

        return new self($outletId, (int) $parts[2]);
    }

    public function encode(): string
    {
        return rtrim(strtr(base64_encode(self::VERSION.":{$this->outletId}:{$this->number}"), '+/', '-_'), '=');
    }
}
