<?php

declare(strict_types=1);

namespace Genie\TenantGenerator\Core\Format;

/**
 * The format's JSON encoding: keys in the caller's order, slashes and Unicode unescaped, no floats.
 *
 * @internal
 */
final class Json
{
    private const FLAGS = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR;

    /** One JSONL line, with its "\n". */
    public static function line(array $value): string
    {
        return json_encode($value, self::FLAGS)."\n";
    }

    /** A whole .json file: pretty-printed, with a final newline. */
    public static function document(array $value): string
    {
        return json_encode($value, self::FLAGS | JSON_PRETTY_PRINT)."\n";
    }

    /** @return array<mixed> */
    public static function decodeObject(string $json): array
    {
        $value = json_decode($json, true, 64, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        if (! is_array($value) || (array_is_list($value) && $value !== [])) {
            throw new \JsonException('not a JSON object');
        }

        return $value;
    }
}
