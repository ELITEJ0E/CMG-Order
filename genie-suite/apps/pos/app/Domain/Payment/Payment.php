<?php

declare(strict_types=1);

namespace App\Domain\Payment;

use App\Domain\Money\Money;
use DateTimeImmutable;

/**
 * A payment taken on an order, final once taken (ADR-050): a refund is its own record (B8).
 *
 * - `amount` is what it settles of the bill, exact to the sen; the payments of a paid order add up to its total.
 * - `rounding` is cash's 5-sen adjustment on that amount (Bank Negara's rounding, B2's CashRounding), as the device
 *   applied it; zero for every other tender. Each cash payment is rounded on its own, so with mixed tenders only the
 *   cash part is rounded.
 * - `collected()` is what changed hands: the amount and its rounding. `received` is the cash the customer handed over,
 *   and `change()` what they got back; both null for other tenders.
 * - Card, DuitNow and e-wallet payments carry what the terminal or the provider said (`provider`, `approval_code`,
 *   `trace_number`, `reference`), each null when it said nothing. `provider` is a tender option's code (the card type
 *   or e-wallet picked from the catalogue) and `providerName` its name as the till showed it, kept as sold, so a
 *   rename later changes no receipt; both null, or neither. An offline payment (card or e-wallet, recorded from
 *   a standalone slip) also carries the reason, from the outlet's offline payment reasons, as its text.
 * - It is filed under the business day the device had open (`businessDate`), at the counter of the device that took it
 *   (`counterId`), and, for cash, in that counter's open drawer session (`drawerSessionId`; null when it had none,
 *   which is flagged). The drawer counts its amount and rounding (B7).
 * - On a split bill (B10) it names the part it pays (`partId`; null for no part, or "the rest paid as one"), kept as
 *   the device sent it even when the order's split has no such part (flagged). `receiptToken` names its own e-receipt
 *   (`/r/{token}`), made by the device, so a part's receipt prints with its QR before the order completes.
 */
final readonly class Payment
{
    public function __construct(
        public string $id,
        public Tender $tender,
        public Money $amount,
        public Money $rounding,
        public ?Money $received,
        public bool $offline,
        public ?string $reason,
        public ?string $provider,
        public ?string $providerName,
        public ?string $approvalCode,
        public ?string $traceNumber,
        public ?string $reference,
        public string $staffId,
        public DateTimeImmutable $takenAt,
        public string $businessDate,
        public string $counterId,
        public ?string $drawerSessionId,
        public ?string $partId,
        public ?string $receiptToken,
    ) {}

    /** What changed hands: the amount settled and its rounding. */
    public function collected(): Money
    {
        return $this->amount->add($this->rounding);
    }

    /** The change a cash payment gave back; null for other tenders. */
    public function change(): ?Money
    {
        return $this->received?->subtract($this->collected());
    }
}
