<?php

namespace App\Pipeline;

/**
 * A place in one of the pipeline API's reads (B13): after a change number of an outlet (its orders, its refunds), or
 * after an ID (a whole list: outlets, categories, items). Opaque to the pipeline (base64url of
 * `v1:{resource}:{scope}:{position}`), so its form can change; bound to its resource and outlet, so a cursor of another
 * read is refused rather than read as this one's.
 */
final readonly class PipelineCursor
{
    private const VERSION = 'v1';

    /** The scope of a whole list, which no outlet ID can be. */
    public const LIST = '-';

    /**
     * @param  string  $resource  the read's: `outlets`, `categories`, `items`, `orders`, `refunds`
     * @param  string  $scope  the outlet's ID, or LIST
     * @param  string  $position  the last change number read, or the last ID
     */
    public function __construct(public string $resource, public string $scope, public string $position) {}

    /** The cursor the pipeline sent, or null when it is not one this read gave. */
    public static function decode(string $cursor, string $resource, string $scope): ?self
    {
        $decoded = base64_decode(strtr($cursor, '-_', '+/'), true);
        $parts = $decoded === false ? [] : explode(':', $decoded, 4);

        if (count($parts) !== 4 || $parts[0] !== self::VERSION || $parts[1] !== $resource || $parts[2] !== $scope || $parts[3] === '') {
            return null;
        }

        $valid = $scope === self::LIST
            ? preg_match('/^[\da-f]{8}-[\da-f]{4}-[\da-f]{4}-[\da-f]{4}-[\da-f]{12}$/D', $parts[3]) === 1
            : preg_match('/^(0|[1-9]\d{0,17})$/D', $parts[3]) === 1;

        return $valid ? new self($resource, $scope, $parts[3]) : null;
    }

    /** A change number's cursor. */
    public static function afterChange(string $resource, string $outletId, int $number): self
    {
        return new self($resource, $outletId, (string) $number);
    }

    /** A list's cursor, after the ID. */
    public static function afterId(string $resource, string $id): self
    {
        return new self($resource, self::LIST, $id);
    }

    /** The change number it is after (a cursor of an outlet's read). */
    public function number(): int
    {
        return (int) $this->position;
    }

    public function encode(): string
    {
        return rtrim(strtr(base64_encode(self::VERSION.":{$this->resource}:{$this->scope}:{$this->position}"), '+/', '-_'), '=');
    }
}
