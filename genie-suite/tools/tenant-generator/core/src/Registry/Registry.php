<?php

declare(strict_types=1);

namespace Genie\TenantGenerator\Core\Registry;

use Genie\TenantGenerator\Core\Archetype\Archetype;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * The Registry: demo-tenants.yaml at the repo root, which names each Demo Tenant with its Archetype, random_seed,
 * anchor, days and reserved Tenant ID. Every app's DemoTenantSeeder reads it. Loaded strictly: an unknown key, a
 * missing key, a bad value or a Tenant ID used twice fails with the file and the key's path.
 *
 *     kopitiam:
 *       archetype: kopitiam
 *       random_seed: 42
 *       anchor: today            # or yesterday, or a quoted date, "YYYY-MM-DD"
 *       days: 182
 *       tenant_id: 9001          # reserved: Demo Tenants use 9001 and up
 */
final class Registry
{
    public const FILE = 'demo-tenants.yaml';

    /** Where Demo Tenants are generated, under the repo root (git-ignored). */
    public const DIRECTORY = '.demo-tenants';

    /** Demo Tenants' IDs start here, clear of real Tenants'. */
    public const FIRST_TENANT_ID = 9001;

    /** The anchor that means the day before generation, in the Archetype's time zone. */
    public const YESTERDAY = 'yesterday';

    /** The anchor that means the day of generation, in the Archetype's time zone: the Demo runs through today. */
    public const TODAY = 'today';

    /** The anchors that are words, resolved against the clock by whoever generates (the CLI), never by the core. */
    public const RELATIVE_ANCHORS = [self::TODAY, self::YESTERDAY];

    private const KEYS = ['archetype', 'random_seed', 'anchor', 'days', 'tenant_id'];

    /** @param array<string, RegistryEntry> $entries in the file's order */
    private function __construct(
        private readonly string $path,
        private readonly array $entries,
    ) {}

    /** The Registry in the nearest directory at or above $startDirectory that holds demo-tenants.yaml. */
    public static function find(string $startDirectory): self
    {
        return self::fromFile(self::locate($startDirectory));
    }

    /** The path of demo-tenants.yaml in the nearest directory at or above $startDirectory that holds one. */
    public static function locate(string $startDirectory): string
    {
        $directory = realpath($startDirectory);
        if ($directory === false || ! is_dir($directory)) {
            throw new InvalidRegistry("No directory at {$startDirectory}");
        }
        while (true) {
            if (is_file($directory.'/'.self::FILE)) {
                return $directory.'/'.self::FILE;
            }
            $parent = dirname($directory);
            if ($parent === $directory) {
                throw new InvalidRegistry('No '.self::FILE." in {$startDirectory} or any directory above it");
            }
            $directory = $parent;
        }
    }

    /** The Registry at $path. Each entry's directory is <the file's directory>/.demo-tenants/<name>. */
    public static function fromFile(string $path): self
    {
        $real = realpath($path);
        if ($real === false || ! is_file($real)) {
            throw new InvalidRegistry("No Registry file at {$path}");
        }
        $source = basename($real);
        try {
            $data = Yaml::parse((string) file_get_contents($real), Yaml::PARSE_DATETIME);
        } catch (ParseException $e) {
            throw new InvalidRegistry("{$source}: not valid YAML: {$e->getMessage()}", previous: $e);
        }
        if (! is_array($data) || (array_is_list($data) && $data !== [])) {
            throw new InvalidRegistry("{$source}: the file must be a YAML mapping of Demo Tenants by name");
        }

        $root = dirname($real);
        $entries = [];
        $names = [];
        foreach ($data as $name => $fields) {
            $name = (string) $name;
            $entry = self::entryFrom($source, $root, $name, $fields);
            if (isset($names[$entry->tenantId])) {
                throw new InvalidRegistry("{$source}: {$name}.tenant_id {$entry->tenantId} is also {$names[$entry->tenantId]}'s");
            }
            $names[$entry->tenantId] = $name;
            $entries[$name] = $entry;
        }

        return new self($real, $entries);
    }

    public function path(): string
    {
        return $this->path;
    }

    /** The repo root: the directory that holds the Registry file. */
    public function root(): string
    {
        return dirname($this->path);
    }

    /** @return array<string, RegistryEntry> by name, in the file's order */
    public function entries(): array
    {
        return $this->entries;
    }

    public function has(string $name): bool
    {
        return isset($this->entries[$name]);
    }

    /** @throws InvalidRegistry when the Registry names no such Demo Tenant */
    public function entry(string $name): RegistryEntry
    {
        return $this->entries[$name]
            ?? throw new InvalidRegistry("The Registry names no Demo Tenant '{$name}' (it names: ".(implode(', ', array_keys($this->entries)) ?: 'none').')');
    }

    /** The entry seeded as this Tenant ID, or null. */
    public function forTenant(int $tenantId): ?RegistryEntry
    {
        foreach ($this->entries as $entry) {
            if ($entry->tenantId === $tenantId) {
                return $entry;
            }
        }

        return null;
    }

    private static function entryFrom(string $source, string $root, string $name, mixed $fields): RegistryEntry
    {
        $fail = static fn (string $message): never => throw new InvalidRegistry("{$source}: {$name}{$message}");

        if (preg_match('/^[a-z0-9][a-z0-9-]*$/', $name) !== 1) {
            $fail(' is not a Demo Tenant name (lower-case letters, digits and hyphens)');
        }
        if (! is_array($fields) || (array_is_list($fields) && $fields !== [])) {
            $fail(' must be a mapping');
        }
        foreach (array_keys($fields) as $key) {
            if (! in_array((string) $key, self::KEYS, true)) {
                $fail(".{$key} is an unknown key (allowed: ".implode(', ', self::KEYS).')');
            }
        }
        foreach (self::KEYS as $key) {
            if (! array_key_exists($key, $fields)) {
                $fail(".{$key} is missing");
            }
        }

        $archetype = $fields['archetype'];
        if (! is_string($archetype) || ! in_array($archetype, Archetype::available(), true)) {
            $fail('.archetype must be a bundled Archetype\'s name ('.implode(', ', Archetype::available()).'; got '.self::show($archetype).')');
        }
        $seed = $fields['random_seed'];
        if (! is_int($seed) || $seed < 0) {
            $fail('.random_seed must be a whole number ≥ 0 (got '.self::show($seed).')');
        }
        $anchor = self::anchor($fields['anchor']) ?? $fail('.anchor must be "'.self::TODAY.'", "'.self::YESTERDAY.'" or a quoted date "YYYY-MM-DD" (got '.self::show($fields['anchor']).')');
        $days = $fields['days'];
        if (! is_int($days) || $days < 1) {
            $fail('.days must be a whole number ≥ 1 (got '.self::show($days).')');
        }
        $tenantId = $fields['tenant_id'];
        if (! is_int($tenantId) || $tenantId < self::FIRST_TENANT_ID) {
            $fail('.tenant_id must be a whole number ≥ '.self::FIRST_TENANT_ID.', the IDs reserved for Demo Tenants (got '.self::show($tenantId).')');
        }

        return new RegistryEntry($name, $archetype, $seed, $anchor, $days, $tenantId, $root.'/'.self::DIRECTORY.'/'.$name);
    }

    /**
     * An anchor as a date YYYY-MM-DD: "today" is $now's date in $timezone, "yesterday" the day before it, and a date
     * is returned as written. The core never reads the clock: the caller passes $now.
     */
    public static function resolveAnchor(string $anchor, \DateTimeImmutable $now, string $timezone): string
    {
        $today = $now->setTimezone(new \DateTimeZone($timezone));

        return match ($anchor) {
            self::TODAY => $today->format('Y-m-d'),
            self::YESTERDAY => $today->modify('-1 day')->format('Y-m-d'),
            default => $anchor,
        };
    }

    /**
     * "today", "yesterday", or a real date "YYYY-MM-DD", quoted. An unquoted YAML date is refused: the parser has already
     * rolled an impossible one over (2026-02-31 arrives as 2026-03-03), so it cannot be checked.
     */
    private static function anchor(mixed $value): ?string
    {
        if ($value instanceof \DateTimeInterface || is_int($value)) {
            return null;
        }
        if (in_array($value, self::RELATIVE_ANCHORS, true)) {
            return $value;
        }
        if (! is_string($value)) {
            return null;
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value, new \DateTimeZone('UTC'));

        return $date !== false && $date->format('Y-m-d') === $value ? $value : null;
    }

    private static function show(mixed $value): string
    {
        return is_scalar($value) ? var_export($value, true) : get_debug_type($value);
    }
}
