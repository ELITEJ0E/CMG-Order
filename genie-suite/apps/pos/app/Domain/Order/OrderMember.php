<?php

declare(strict_types=1);

namespace App\Domain\Order;

use DateTimeImmutable;

/**
 * The member an order earns for (B11): one per order, linked by MemberLinked (a member the CDP found or signed up:
 * `memberId`, the CDP's UUID) or captured by MemberCaptured (`captured`: the number and consent taken with no CDP to
 * hand, which the CDP turns into a member when the completed order reaches it). Never a phone, a name or an email: a
 * capture's are kept apart, encrypted, until the CDP has the order (App\Cdp\MemberCaptures).
 *
 * `commandId` is the command that linked or captured it; `linkedAt` its `occurred_at`, `linkedBy` its staff member.
 */
final readonly class OrderMember
{
    public function __construct(
        public ?string $memberId,
        public bool $captured,
        public string $commandId,
        public DateTimeImmutable $linkedAt,
        public string $linkedBy,
    ) {}

    /** @return array{member_id: string|null, captured: bool, command_id: string, linked_at: string, linked_by: string} */
    public function toArray(): array
    {
        return [
            'member_id' => $this->memberId,
            'captured' => $this->captured,
            'command_id' => $this->commandId,
            'linked_at' => OrderDocument::time($this->linkedAt),
            'linked_by' => $this->linkedBy,
        ];
    }

    /** @param  array{member_id: string|null, captured: bool, command_id: string, linked_at: string, linked_by: string}  $member */
    public static function fromArray(array $member): self
    {
        return new self($member['member_id'], $member['captured'], $member['command_id'], new DateTimeImmutable($member['linked_at']), $member['linked_by']);
    }
}
