<?php

declare(strict_types=1);

namespace App\Domain\Order\Commands;

use App\Domain\Receipt\ReceiptKind;
use App\Domain\Sync\PayloadReader;

/**
 * A receipt asked for on a paid order: printed, emailed to the address given, or shown as a QR e-receipt. Also a
 * reprint from the order history (B8). No receipt is the default and sends nothing. With `payment_id` (B10), the
 * receipt of that one payment, as a split part's paid dialog offers it, on an order still open too.
 *
 * The address is personal data (PDPA): the server keeps it only until the mail is sent, keeps the command without it,
 * and never puts it in the order's document or the change feed.
 */
final readonly class ReceiptRequested implements OrderCommand
{
    /** An address as typed: something, an @, a domain with a dot; the mail server is the real check. */
    public const EMAIL = '/^[^@\s]+@[^@\s]+\.[^@\s]+$/uD';

    public function __construct(public string $orderId, public ReceiptKind $kind, public ?string $email, public ?string $paymentId) {}

    public static function type(): string
    {
        return 'ReceiptRequested';
    }

    public static function fromPayload(array $payload): static
    {
        $reader = PayloadReader::of($payload, 'payload');
        $orderId = $reader->uuid7('order_id');
        $kind = ReceiptKind::from($reader->oneOf('kind', ReceiptKind::values()));
        $email = $reader->isNull('email') ? null : $reader->string('email', 254, 3);
        $paymentId = $reader->isNull('payment_id') ? null : $reader->uuid7('payment_id');

        if ($kind === ReceiptKind::Email && $email === null && $reader->has('email')) {
            $reader->problem('email', 'an email receipt gives the address');
        } elseif ($kind === ReceiptKind::Email && $email !== null && $email !== '' && preg_match(self::EMAIL, $email) !== 1) {
            $reader->problem('email', 'must be an email address');
        } elseif ($kind !== ReceiptKind::Email && $email !== null) {
            $reader->problem('email', 'is for an email receipt: must be null');
        }
        $reader->finish();

        return new self($orderId, $kind, $email, $paymentId);
    }

    public function orderId(): string
    {
        return $this->orderId;
    }

    /**
     * The command as the server keeps it: without the address, which is kept only until the mail is sent.
     *
     * @param  array<string, mixed>  $command  an envelope as sent
     * @return array<string, mixed>
     */
    public static function withoutAddress(array $command): array
    {
        if (($command['type'] ?? null) === self::type() && is_array($command['payload'] ?? null) && array_key_exists('email', $command['payload']) && $command['payload']['email'] !== null) {
            $command['payload']['email'] = null;
        }

        return $command;
    }
}
