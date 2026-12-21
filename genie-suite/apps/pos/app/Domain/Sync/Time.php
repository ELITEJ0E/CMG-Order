<?php

declare(strict_types=1);

namespace App\Domain\Sync;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

/** Times as every record's document writes them: UTC, with milliseconds (`2026-12-10T06:31:05.120Z`). */
final class Time
{
    public static function format(DateTimeInterface $time): string
    {
        return DateTimeImmutable::createFromInterface($time)->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z');
    }

    public static function nullable(?DateTimeInterface $time): ?string
    {
        return $time === null ? null : self::format($time);
    }

    public static function parse(?string $time): ?DateTimeImmutable
    {
        return $time === null ? null : new DateTimeImmutable($time);
    }
}
