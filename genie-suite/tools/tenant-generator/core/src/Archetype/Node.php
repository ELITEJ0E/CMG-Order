<?php

declare(strict_types=1);

namespace Genie\TenantGenerator\Core\Archetype;

/**
 * One mapping of a parsed YAML file, read strictly: every message names the file and the key's path.
 *
 * @internal
 */
final class Node
{
    /** @param array<mixed> $data */
    private function __construct(
        private readonly array $data,
        private readonly string $source,
        private readonly string $path,
    ) {}

    public static function root(mixed $data, string $source): self
    {
        if (! is_array($data) || array_is_list($data) && $data !== []) {
            throw new InvalidArchetype("{$source}: the file must be a YAML mapping");
        }

        return new self($data, $source, '');
    }

    /** @param list<string> $allowed every key the mapping may have; any other fails */
    public function only(array $allowed): self
    {
        foreach (array_keys($this->data) as $key) {
            if (! in_array((string) $key, $allowed, true)) {
                $this->fail('is an unknown key (allowed: '.implode(', ', $allowed).')', (string) $key);
            }
        }

        return $this;
    }

    public function map(string $key): self
    {
        $value = $this->required($key);
        if (! is_array($value) || (array_is_list($value) && $value !== [])) {
            $this->fail('must be a mapping', $key);
        }

        return new self($value, $this->source, $this->at($key));
    }

    /** Whether a key that takes more than one form holds a list. */
    public function isList(string $key): bool
    {
        $value = $this->required($key);

        return is_array($value) && array_is_list($value);
    }

    /** @return list<self> */
    public function listOfMaps(string $key): array
    {
        $value = $this->required($key);
        if (! is_array($value) || ! array_is_list($value)) {
            $this->fail('must be a list', $key);
        }

        $nodes = [];
        foreach ($value as $index => $item) {
            if (! is_array($item) || array_is_list($item)) {
                $this->fail('must be a mapping', "{$key}[{$index}]");
            }
            $nodes[] = new self($item, $this->source, $this->at("{$key}[{$index}]"));
        }

        return $nodes;
    }

    /** @return list<string> */
    public function listOfStrings(string $key): array
    {
        $value = $this->required($key);
        if (! is_array($value) || ! array_is_list($value)) {
            $this->fail('must be a list', $key);
        }
        foreach ($value as $index => $item) {
            if (! is_string($item) || $item === '') {
                $this->fail('must be a non-empty string', "{$key}[{$index}]");
            }
        }

        return $value;
    }

    /** @return list<string> */
    public function keys(): array
    {
        return array_map('strval', array_keys($this->data));
    }

    public function string(string $key, ?string $pattern = null, string $patternMeaning = ''): string
    {
        $value = $this->required($key);
        if (! is_string($value) || trim($value) === '') {
            $this->fail('must be a non-empty string', $key);
        }
        if ($pattern !== null && preg_match($pattern, $value) !== 1) {
            $this->fail("must be {$patternMeaning} (got '{$value}')", $key);
        }

        return $value;
    }

    public function int(string $key, int $min, ?int $max = null): int
    {
        $value = $this->required($key);
        if (! is_int($value)) {
            $this->fail('must be a whole number (got '.self::show($value).')', $key);
        }
        $this->inRange($key, $value, $min, $max);

        return $value;
    }

    public function number(string $key, float $min, ?float $max = null, bool $exclusiveMin = false, bool $exclusiveMax = false): float
    {
        $value = $this->required($key);
        if (! is_int($value) && ! is_float($value)) {
            $this->fail('must be a number (got '.self::show($value).')', $key);
        }
        $value = (float) $value;
        if (! is_finite($value) || $value < $min || ($exclusiveMin && $value === $min)) {
            $this->fail('must be '.($exclusiveMin ? 'more than' : 'at least')." {$min} (got {$value})", $key);
        }
        if ($max !== null && ($value > $max || ($exclusiveMax && $value === $max))) {
            $this->fail('must be '.($exclusiveMax ? 'less than' : 'at most')." {$max} (got {$value})", $key);
        }

        return $value;
    }

    /** An amount in major units with at most two decimals, returned in minor units (sen). */
    public function money(string $key): int
    {
        $major = $this->number($key, 0.0, exclusiveMin: true);
        $minor = $major * 100;
        if (abs($minor - round($minor)) > 1e-6) {
            $this->fail("must have at most two decimals (got {$major})", $key);
        }

        return (int) round($minor);
    }

    /** A time of day "HH:MM", returned in minutes after midnight. */
    public function timeOfDay(string $key): int
    {
        $value = $this->string($key, '/^([01]\d|2[0-3]):[0-5]\d$/', 'a time "HH:MM"');

        return (int) substr($value, 0, 2) * 60 + (int) substr($value, 3, 2);
    }

    /**
     * Shares that sum to 1, keyed by names from $allowed.
     *
     * @param  list<string>  $allowed
     * @return array<string, float> in the file's order
     */
    public function mix(string $key, array $allowed): array
    {
        $node = $this->map($key)->only($allowed);
        if ($node->data === []) {
            $this->fail('must name at least one of: '.implode(', ', $allowed), $key);
        }

        $mix = [];
        foreach ($node->keys() as $name) {
            $mix[$name] = $node->number($name, 0.0, 1.0);
        }
        $sum = array_sum($mix);
        if (abs($sum - 1.0) > 1e-9) {
            $this->fail('must sum to 1 (got '.round($sum, 6).')', $key);
        }

        return $mix;
    }

    public function fail(string $message, ?string $key = null): never
    {
        $path = $key === null ? $this->path : $this->at($key);

        throw new InvalidArchetype($this->source.': '.($path === '' ? '' : $path.' ').$message);
    }

    private function required(string $key): mixed
    {
        if (! array_key_exists($key, $this->data)) {
            $this->fail('is missing', $key);
        }

        return $this->data[$key];
    }

    private function inRange(string $key, int $value, int $min, ?int $max): void
    {
        if ($value < $min || ($max !== null && $value > $max)) {
            $this->fail('must be '.($max === null ? "at least {$min}" : "between {$min} and {$max}")." (got {$value})", $key);
        }
    }

    private function at(string $key): string
    {
        return $this->path === '' ? $key : "{$this->path}.{$key}";
    }

    private static function show(mixed $value): string
    {
        return is_scalar($value) ? var_export($value, true) : get_debug_type($value);
    }
}
