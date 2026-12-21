<?php

declare(strict_types=1);

namespace App\Domain\Order;

use DateTimeImmutable;

/**
 * The full tax invoice asked for on an order (B14a, TaxInvoiceRequested): its ID (the device's), when and by whom,
 * and the manager whose `issue_tax_invoice` approval it carried (null for a manager's own request, or none: then
 * flagged). Only the request: the invoice's number, LHDN status and link are the server's, on the feed's
 * `tax_invoice` record; the buyer is never here.
 */
final readonly class OrderTaxInvoice
{
    public function __construct(
        public string $id,
        public DateTimeImmutable $requestedAt,
        public string $requestedBy,
        public ?string $approvedBy,
    ) {}

    /** @return array{id: string, requested_at: string, requested_by: string, approved_by: string|null} */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'requested_at' => OrderDocument::time($this->requestedAt),
            'requested_by' => $this->requestedBy,
            'approved_by' => $this->approvedBy,
        ];
    }

    /** @param  array{id: string, requested_at: string, requested_by: string, approved_by: string|null}  $request */
    public static function fromArray(array $request): self
    {
        return new self($request['id'], new DateTimeImmutable($request['requested_at']), $request['requested_by'], $request['approved_by']);
    }
}
