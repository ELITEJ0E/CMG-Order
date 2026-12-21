<?php

declare(strict_types=1);

namespace App\Domain\Receipt;

use DateTimeImmutable;

/**
 * A receipt asked for on a paid order, or of one payment of an order (B10: a split part's receipt, while the order is
 * still open): its kind, who asked and when. An email's address is not here: it is personal data, kept only until the
 * mail is sent, and never in an order's document or the change feed.
 */
final readonly class ReceiptRequest
{
    public function __construct(
        public ReceiptKind $kind,
        public string $staffId,
        public DateTimeImmutable $requestedAt,
        public string $commandId,
        public ?string $paymentId,
    ) {}
}
