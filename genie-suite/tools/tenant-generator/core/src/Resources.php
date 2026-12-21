<?php

declare(strict_types=1);

namespace Genie\TenantGenerator\Core;

/**
 * The package's bundled YAML: Archetypes, catalogues and areas, under core/resources.
 *
 * @internal
 */
final class Resources
{
    public static function path(string $kind, string $name): string
    {
        if (preg_match('/^[a-z0-9][a-z0-9-]*$/', $name) !== 1) {
            throw new \InvalidArgumentException("Not a resource name: '{$name}' (lower-case letters, digits and hyphens)");
        }

        return self::directory($kind).'/'.$name.'.yaml';
    }

    /** @return list<string> the names of every bundled resource of this kind */
    public static function names(string $kind): array
    {
        $names = array_map(
            static fn (string $file): string => basename($file, '.yaml'),
            glob(self::directory($kind).'/*.yaml') ?: [],
        );
        sort($names);

        return $names;
    }

    private static function directory(string $kind): string
    {
        return dirname(__DIR__).'/resources/'.$kind;
    }
}
