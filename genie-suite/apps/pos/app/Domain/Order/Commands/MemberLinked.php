<?php

declare(strict_types=1);

namespace App\Domain\Order\Commands;

use App\Domain\Sync\PayloadReader;

/**
 * A member linked to the order (B11): one the CDP found by mobile number or signed up at the till, named by the CDP's
 * ID. It replaces any member or capture the order had. Allowed until the order's closing business day closes.
 */
final readonly class MemberLinked implements OrderCommand
{
    public function __construct(public string $orderId, public string $memberId) {}

    public static function type(): string
    {
        return 'MemberLinked';
    }

    public static function fromPayload(array $payload): static
    {
        $reader = PayloadReader::of($payload, 'payload');
        $orderId = $reader->uuid7('order_id');
        $memberId = $reader->uuid('member_id');
        $reader->finish();

        return new self($orderId, $memberId);
    }

    public function orderId(): string
    {
        return $this->orderId;
    }
}
