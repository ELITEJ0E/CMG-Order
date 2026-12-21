<?php

namespace App\Customer\Vouchers;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Database\Eloquent\ComparesCastableAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * A Voucher's times in the day (Terms::$times), as `{starts_at, ends_at}` in that order. Postgres' jsonb keeps an
 * object's keys in its own order (`ends_at` first), so they are put back in this one when read, and a save of the same
 * times is no change (the Change Log, HITL 64).
 *
 * @implements CastsAttributes<list<array{starts_at: string, ends_at: string}>|null, list<array{starts_at: string, ends_at: string}>|null>
 */
final class TimeWindows implements CastsAttributes, ComparesCastableAttributes
{
    /**
     * @param  array<string, mixed>  $attributes
     * @return list<array{starts_at: string, ends_at: string}>|null
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): ?array
    {
        return self::windows($value);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        $windows = self::windows($value);

        return $windows === null ? null : json_encode($windows, JSON_THROW_ON_ERROR);
    }

    public function compare(Model $model, string $key, mixed $firstValue, mixed $secondValue): bool
    {
        return self::windows($firstValue) === self::windows($secondValue);
    }

    /**
     * @return list<array{starts_at: string, ends_at: string}>|null
     */
    private static function windows(mixed $value): ?array
    {
        $windows = is_string($value) ? json_decode($value, true, flags: JSON_THROW_ON_ERROR) : $value;

        return is_array($windows)
            ? array_map(fn (array $window): array => ['starts_at' => (string) $window['starts_at'], 'ends_at' => (string) $window['ends_at']], array_values($windows))
            : null;
    }
}
