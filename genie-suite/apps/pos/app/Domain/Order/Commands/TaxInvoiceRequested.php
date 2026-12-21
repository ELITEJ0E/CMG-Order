<?php

declare(strict_types=1);

namespace App\Domain\Order\Commands;

use App\Domain\Einvoice\Buyer;
use App\Domain\Sync\PayloadReader;

/**
 * A full tax invoice asked for on the order (B14a), for a business buyer, at the checkout or after payment: a manager
 * on their own, or a cashier with a manager's `issue_tax_invoice` approval (without one it is applied and flagged, as
 * the buyer is waiting). The device names the invoice (`tax_invoice_id`, a UUIDv7); the server numbers it once the
 * order is sold (`INV-2026-00418`), and submits it to LHDN. One per order from the till.
 *
 * The buyer's details are personal data (PDPA): the server keeps them encrypted in the invoice only, keeps the command
 * without them, and never puts them in the order's document or the change feed. A problem with one never repeats its
 * value.
 */
final readonly class TaxInvoiceRequested implements OrderCommand
{
    public function __construct(public string $orderId, public string $taxInvoiceId, public Buyer $buyer) {}

    public static function type(): string
    {
        return 'TaxInvoiceRequested';
    }

    public static function fromPayload(array $payload): static
    {
        $reader = PayloadReader::of($payload, 'payload');
        $orderId = $reader->uuid7('order_id');
        $taxInvoiceId = $reader->uuid7('tax_invoice_id');
        $buyerReader = $reader->object('buyer');
        $buyer = $buyerReader === null ? null : Buyer::read($buyerReader);
        $reader->finish();
        assert($buyer !== null);

        return new self($orderId, $taxInvoiceId, $buyer);
    }

    public function orderId(): string
    {
        return $this->orderId;
    }

    /**
     * The command as the server keeps it: without the buyer (the invoice's ID stays), which is kept, encrypted, in
     * the invoice only.
     *
     * @param  array<string, mixed>  $command  an envelope as sent
     * @return array<string, mixed>
     */
    public static function withoutBuyer(array $command): array
    {
        if (($command['type'] ?? null) === self::type() && is_array($command['payload'] ?? null) && array_key_exists('buyer', $command['payload'])) {
            $command['payload']['buyer'] = null;
        }

        return $command;
    }
}
