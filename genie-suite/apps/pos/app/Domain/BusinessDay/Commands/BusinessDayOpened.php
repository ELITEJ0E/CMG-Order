<?php

declare(strict_types=1);

namespace App\Domain\BusinessDay\Commands;

use App\Domain\Sync\Command;
use App\Domain\Sync\PayloadReader;

/**
 * The outlet's business day opened at a till, offline if need be: a till must be able to start trading without the
 * network. Needs a manager (`open_business_day`), by role or the envelope's approval. Opening a date another device
 * opened already is a no-op: they are one day.
 */
final readonly class BusinessDayOpened implements Command
{
    public function __construct(public string $businessDate) {}

    public static function type(): string
    {
        return 'BusinessDayOpened';
    }

    public static function fromPayload(array $payload): static
    {
        $reader = PayloadReader::of($payload, 'payload');
        $businessDate = $reader->date('business_date');
        $reader->finish();

        return new self($businessDate);
    }
}
