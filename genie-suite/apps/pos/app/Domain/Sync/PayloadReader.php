<?php

declare(strict_types=1);

namespace App\Domain\Sync;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Reads one JSON object of a command (decoded to an array) field by field, strictly: the right JSON type (an integer
 * is never a float or a string), within its bounds, and no field the schema does not have. Each problem is noted by
 * its JSON path, and `finish()` refuses the command with all of them, so a client sees every mistake at once. A field
 * read wrong answers a placeholder (0, '', false), which is never used: `finish()` throws first.
 *
 * The rules are those of the JSON Schemas in resources/contracts/sync, which the fixtures' runner checks them against.
 */
final class PayloadReader
{
    /** A UUID in its canonical lowercase form. */
    private const UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D';

    /** A UUIDv7, as a device makes for its records and commands. */
    private const UUID7 = '/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D';

    /** RFC 3339 with an offset (`Z` or ±hh:mm) and up to microseconds. */
    private const TIMESTAMP = '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d{1,6})?(Z|[+-]\d{2}:\d{2})$/D';

    /** A calendar date, as a business date is sent. */
    private const DATE = '/^\d{4}-\d{2}-\d{2}$/D';

    /** @var array<string, true> */
    private array $read = [];

    /** @var list<self> */
    private array $children = [];

    /**
     * @param  array<string, mixed>  $data
     * @param  \ArrayObject<string, string>  $problems  shared by a reader and the readers of its nested objects
     */
    private function __construct(private readonly array $data, private readonly string $path, private readonly \ArrayObject $problems) {}

    /** A reader of `$value`, which must be a JSON object, at `$path` (`payload`, or `` for the envelope). */
    public static function of(mixed $value, string $path = ''): self
    {
        return self::reader($value, $path, new \ArrayObject);
    }

    /** Refuses the command with every problem noted, if any, here or in a nested object. */
    public function finish(): void
    {
        $this->noteUnknownFields();

        if (count($this->problems) > 0) {
            throw CommandRejected::malformed($this->problems->getArrayCopy());
        }
    }

    /**
     * Whether the field is present and null, marking it read: for a nullable field, read as
     * `$reader->isNull('x') ? null : $reader->string('x', 40)`. A missing field is not null: its read notes it.
     */
    public function isNull(string $key): bool
    {
        if (! array_key_exists($key, $this->data) || $this->data[$key] !== null) {
            return false;
        }
        $this->read[$key] = true;

        return true;
    }

    /** Whether the field is present (null counts as present). */
    public function has(string $key): bool
    {
        return array_key_exists($key, $this->data);
    }

    public function uuid(string $key): string
    {
        return $this->matching($key, self::UUID, 'a UUID in lowercase');
    }

    /** A UUIDv7, for the IDs a device makes. */
    public function uuid7(string $key): string
    {
        return $this->matching($key, self::UUID7, 'a UUIDv7 in lowercase');
    }

    public function int(string $key, int $min, int $max): int
    {
        $value = $this->value($key);

        if (! is_int($value) || $value < $min || $value > $max) {
            $this->problem($key, "must be an integer from {$min} to {$max}");

            return 0;
        }

        return $value;
    }

    /** An amount in sen, zero or more. */
    public function sen(string $key): int
    {
        return $this->int($key, 0, 1_000_000_000);
    }

    public function string(string $key, int $maxLength, int $minLength = 0): string
    {
        $value = $this->value($key);

        if (! is_string($value) || ! mb_check_encoding($value, 'UTF-8') || mb_strlen($value) < $minLength || mb_strlen($value) > $maxLength) {
            $this->problem($key, $minLength > 0 ? "must be a string of {$minLength} to {$maxLength} characters" : "must be a string of at most {$maxLength} characters");

            return '';
        }

        return $value;
    }

    public function bool(string $key): bool
    {
        $value = $this->value($key);

        if (! is_bool($value)) {
            $this->problem($key, 'must be true or false');

            return false;
        }

        return $value;
    }

    /**
     * One of `$allowed` (string values).
     *
     * @param  list<string>  $allowed
     */
    public function oneOf(string $key, array $allowed): string
    {
        $value = $this->value($key);

        if (! is_string($value) || ! in_array($value, $allowed, true)) {
            $this->problem($key, 'must be one of: '.implode(', ', $allowed));

            return $allowed[0];
        }

        return $value;
    }

    /** An RFC 3339 time with its offset, as the device's clock gave it. */
    /**
     * A calendar date, `YYYY-MM-DD`, that exists (a business date: the outlet's day, which has no time or zone). The
     * placeholder for a wrong one is `1970-01-01`.
     */
    public function date(string $key): string
    {
        $value = $this->value($key);
        $date = is_string($value) && preg_match(self::DATE, $value) === 1 ? DateTimeImmutable::createFromFormat('!Y-m-d', $value) : false;

        if ($date === false || $date->format('Y-m-d') !== $value) {
            $this->problem($key, 'must be a date, as 2026-12-10');

            return '1970-01-01';
        }

        return $value;
    }

    public function timestamp(string $key): DateTimeImmutable
    {
        $value = $this->value($key);
        $time = is_string($value) && preg_match(self::TIMESTAMP, $value) === 1 ? DateTimeImmutable::createFromFormat('Y-m-d\TH:i:s.uP', self::withFraction($value)) : false;

        // PHP rolls 30 February over to March: a real time formats back to the date and time it was read from.
        if ($time === false || $time->format('Y-m-d\TH:i:s') !== substr((string) $value, 0, 19)) {
            $this->problem($key, 'must be an RFC 3339 time with an offset, as 2026-12-10T14:31:05.120+08:00');

            return new DateTimeImmutable('@0', new DateTimeZone('UTC'));
        }

        return $time;
    }

    /** A nested object; null when it is null and `$nullable`, or when it is missing or no object (a problem noted). */
    public function object(string $key, bool $nullable = false): ?self
    {
        $value = $this->value($key);

        if ($value === null && $nullable && $this->has($key)) {
            return null;
        }

        if (! self::isObject($value)) {
            $this->problem($key, 'must be an object');

            return null;
        }

        return $this->child($value, $this->pathOf($key));
    }

    /**
     * A nested object's fields as they are, for another reader to read later (an envelope's payload).
     *
     * @return array<string, mixed>
     */
    public function fields(string $key): array
    {
        $value = $this->value($key);

        if (! self::isObject($value)) {
            $this->problem($key, 'must be an object');

            return [];
        }

        return $value;
    }

    /**
     * A list of objects, of `$min` to `$max` items.
     *
     * @return list<self>
     */
    public function objects(string $key, int $min, int $max): array
    {
        $items = $this->list($key, $min, $max);

        return array_map(fn (int $index) => $this->child($items[$index], $this->pathOf($key).'.'.$index), array_keys($items));
    }

    /**
     * A list of distinct UUIDv7s, of `$min` to `$max` items.
     *
     * @return list<string>
     */
    public function uuid7s(string $key, int $min, int $max): array
    {
        $items = $this->list($key, $min, $max);
        $ids = [];

        foreach ($items as $index => $item) {
            if (! is_string($item) || preg_match(self::UUID7, $item) !== 1) {
                $this->problems[$this->pathOf($key).'.'.$index] = 'must be a UUIDv7 in lowercase';
            } elseif (in_array($item, $ids, true)) {
                $this->problems[$this->pathOf($key).'.'.$index] = 'is listed twice';
            } else {
                $ids[] = $item;
            }
        }

        return $ids;
    }

    /** Notes a problem the caller found with a field it read (`$key` within this object). */
    public function problem(string $key, string $message): void
    {
        $this->problems[$this->pathOf($key)] ??= $message;
    }

    private function child(mixed $value, string $path): self
    {
        return $this->children[] = self::reader($value, $path, $this->problems);
    }

    /**
     * @param  \ArrayObject<string, string>  $problems
     */
    private static function reader(mixed $value, string $path, \ArrayObject $problems): self
    {
        if (! self::isObject($value)) {
            $problems[$path === '' ? '(root)' : $path] ??= 'must be an object';

            return new self([], $path, $problems);
        }

        return new self($value, $path, $problems);
    }

    /** A JSON object as decoded: an array with keys, or an empty one (`{}`). */
    private static function isObject(mixed $value): bool
    {
        return is_array($value) && ($value === [] || ! array_is_list($value));
    }

    /** @return list<mixed> */
    private function list(string $key, int $min, int $max): array
    {
        $value = $this->value($key);

        if (! is_array($value) || ! array_is_list($value) || count($value) < $min || count($value) > $max) {
            $this->problem($key, "must be a list of {$min} to {$max} items");

            return [];
        }

        return $value;
    }

    private function matching(string $key, string $pattern, string $what): string
    {
        $value = $this->value($key);

        if (! is_string($value) || preg_match($pattern, $value) !== 1) {
            $this->problem($key, "must be {$what}");

            return '';
        }

        return $value;
    }

    private function value(string $key): mixed
    {
        $this->read[$key] = true;

        if (! array_key_exists($key, $this->data)) {
            $this->problem($key, 'is required');

            return null;
        }

        return $this->data[$key];
    }

    /** Every field nobody read, here or in a nested object, is one the schema does not have. */
    private function noteUnknownFields(): void
    {
        foreach (array_keys($this->data) as $key) {
            if (! isset($this->read[(string) $key])) {
                $this->problem((string) $key, 'is not a field of this object');
            }
        }

        foreach ($this->children as $child) {
            $child->noteUnknownFields();
        }
    }

    private function pathOf(string $key): string
    {
        return $this->path === '' ? $key : "{$this->path}.{$key}";
    }

    /** The time with a fraction of a second, so one format reads it. */
    private static function withFraction(string $value): string
    {
        return str_contains(substr($value, 19), '.') ? str_replace('Z', '+00:00', $value) : substr($value, 0, 19).'.0'.str_replace('Z', '+00:00', substr($value, 19));
    }
}
