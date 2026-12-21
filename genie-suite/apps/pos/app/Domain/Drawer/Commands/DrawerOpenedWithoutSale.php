<?php

declare(strict_types=1);

namespace App\Domain\Drawer\Commands;

use App\Domain\Sync\PayloadReader;

/**
 * The drawer opened with no sale (change money, a cash count check, …), with the reason the device showed from the
 * outlet's open-drawer reasons. No cash moves. Needs `open_drawer`, by role or approval.
 */
final readonly class DrawerOpenedWithoutSale implements DrawerCommand
{
    public function __construct(public string $drawerSessionId, public string $reason) {}

    public static function type(): string
    {
        return 'DrawerOpenedWithoutSale';
    }

    public static function fromPayload(array $payload): static
    {
        $reader = PayloadReader::of($payload, 'payload');
        $id = $reader->uuid7('drawer_session_id');
        $reason = Read::reason($reader);
        $reader->finish();

        return new self($id, $reason);
    }

    public function drawerSessionId(): string
    {
        return $this->drawerSessionId;
    }
}
