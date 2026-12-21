<?php

declare(strict_types=1);

namespace App\Domain\Drawer\Commands;

use App\Domain\Sync\DatedCommand;
use App\Domain\Sync\PayloadReader;

/**
 * The device's counter's drawer opened for trading, with its opening float, under the device's business day: a new
 * session, named by the ID the device made. Needs `add_float` (the float is cash put in), by role or approval. A
 * counter has one open session: count it before opening the next.
 */
final readonly class DrawerOpened implements DatedCommand, DrawerCommand
{
    public function __construct(public string $drawerSessionId, public string $businessDate, public int $openingFloat) {}

    public static function type(): string
    {
        return 'DrawerOpened';
    }

    public static function fromPayload(array $payload): static
    {
        $reader = PayloadReader::of($payload, 'payload');
        $id = $reader->uuid7('drawer_session_id');
        $businessDate = $reader->date('business_date');
        $float = $reader->int('opening_float', 0, Read::MAX_AMOUNT);
        $reader->finish();

        return new self($id, $businessDate, $float);
    }

    public function drawerSessionId(): string
    {
        return $this->drawerSessionId;
    }

    public function businessDate(): string
    {
        return $this->businessDate;
    }
}
