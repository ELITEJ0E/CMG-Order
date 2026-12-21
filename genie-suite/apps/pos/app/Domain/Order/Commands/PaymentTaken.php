<?php

declare(strict_types=1);

namespace App\Domain\Order\Commands;

use App\Domain\Money\Money;
use App\Domain\Payment\CatalogTenderOption;
use App\Domain\Payment\Tender;
use App\Domain\Sync\DatedCommand;
use App\Domain\Sync\PayloadReader;

/**
 * A payment taken on an open order (App\Domain\Payment\Payment): a device-made ID, the tender, and the amount it
 * settles of the bill. Several make a mixed payment; the order is completed by OrderCompleted.
 *
 * - **Cash** carries the 5-sen `rounding` the device applied to the amount (−2 to +2 sen) and the cash `received`,
 *   which covers the amount and its rounding; the change is worked out from them.
 * - **Card, DuitNow QR, e-wallet** pay the amount exactly (`rounding` 0, `received` null) and carry what the terminal
 *   or provider said, each null when it said nothing: `provider` (the card type or the e-wallet: a tender option's
 *   code from the catalogue), `approval_code`, `trace_number`, `reference`. A provider comes with its name as the
 *   till showed it (`provider_name`, optional while null), kept as sold.
 * - **Offline** (`offline: true`, card or e-wallet only): recorded from a standalone slip, with the `reason` from the
 *   outlet's offline payment reasons (its text).
 *
 * A card attempt declined or cancelled on the terminal moved no money and is not sent.
 *
 * Filed under the device's `business_date`: the day whose Z-report counts it (B7). Cash goes in the counter's open
 * drawer session, which counts its amount and rounding.
 *
 * On a split bill (B10) it names the part it pays (`part_id`; null for none, or the rest paid as one), and carries
 * its own e-receipt token (`receipt_token`, made by the device as OrderCompleted's is), so the part's receipt prints
 * with its QR offline. Both are null when unused.
 */
final readonly class PaymentTaken implements DatedCommand, OrderCommand
{
    public const MAX_REASON = 200;

    public function __construct(
        public string $orderId,
        public string $paymentId,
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
        public string $businessDate,
        public ?string $partId,
        public ?string $receiptToken,
    ) {}

    public static function type(): string
    {
        return 'PaymentTaken';
    }

    public static function fromPayload(array $payload): static
    {
        $reader = PayloadReader::of($payload, 'payload');
        $orderId = $reader->uuid7('order_id');
        $paymentId = $reader->uuid7('payment_id');
        $tender = Tender::from($reader->oneOf('tender', Tender::values()));
        $amount = $reader->int('amount', 1, 1_000_000_000);
        $rounding = $reader->int('rounding', -2, 2);
        $received = $reader->isNull('received') ? null : $reader->sen('received');
        $offline = $reader->bool('offline');
        $reason = $reader->isNull('reason') ? null : $reader->string('reason', self::MAX_REASON, 1);
        $provider = $reader->isNull('provider') ? null : $reader->string('provider', 50, 1);
        $providerName = ! $reader->has('provider_name') || $reader->isNull('provider_name') ? null : $reader->string('provider_name', CatalogTenderOption::MAX_NAME, 1);
        $approvalCode = $reader->isNull('approval_code') ? null : $reader->string('approval_code', 20, 1);
        $traceNumber = $reader->isNull('trace_number') ? null : $reader->string('trace_number', 20, 1);
        $reference = $reader->isNull('reference') ? null : $reader->string('reference', 64, 1);
        $businessDate = $reader->date('business_date');
        $partId = $reader->isNull('part_id') ? null : $reader->uuid7('part_id');
        $receiptToken = $reader->isNull('receipt_token') ? null : $reader->string('receipt_token', 32, 32);
        if ($receiptToken !== null && $receiptToken !== '' && preg_match(OrderCompleted::TOKEN, $receiptToken) !== 1) {
            $reader->problem('receipt_token', 'must be 32 lowercase hex characters (128 random bits)');
        }

        if ($tender->isCash()) {
            if ($received === null && $reader->has('received')) {
                $reader->problem('received', 'a cash payment says the cash received');
            } elseif ($received !== null && $received < $amount + $rounding) {
                $reader->problem('received', 'must cover the amount and its rounding');
            }
            foreach (['provider' => $provider, 'provider_name' => $providerName, 'approval_code' => $approvalCode, 'trace_number' => $traceNumber, 'reference' => $reference] as $field => $value) {
                if ($value !== null) {
                    $reader->problem($field, 'is for card, DuitNow QR and e-wallet payments: must be null for cash');
                }
            }
        } else {
            if ($rounding !== 0) {
                $reader->problem('rounding', 'only cash is rounded: must be 0');
            }
            if ($received !== null) {
                $reader->problem('received', 'is for cash: must be null');
            }
            if ($provider !== null && $providerName === null) {
                $reader->problem('provider_name', 'a provider gives its name, as the till showed it');
            } elseif ($provider === null && $providerName !== null) {
                $reader->problem('provider_name', 'is the name of a provider: must be null without one');
            }
        }

        if ($offline && ! $tender->canBeOffline()) {
            $reader->problem('offline', 'only a card or e-wallet payment is taken offline');
        } elseif ($offline && $reason === null && $reader->has('reason')) {
            $reader->problem('reason', 'an offline payment gives its reason');
        } elseif (! $offline && $reason !== null) {
            $reader->problem('reason', 'is for an offline payment: must be null');
        }
        $reader->finish();

        return new self(
            orderId: $orderId,
            paymentId: $paymentId,
            tender: $tender,
            amount: Money::sen($amount),
            rounding: Money::sen($rounding),
            received: $received === null ? null : Money::sen($received),
            offline: $offline,
            reason: $reason,
            provider: $provider,
            providerName: $providerName,
            approvalCode: $approvalCode,
            traceNumber: $traceNumber,
            reference: $reference,
            businessDate: $businessDate,
            partId: $partId,
            receiptToken: $receiptToken,
        );
    }

    public function orderId(): string
    {
        return $this->orderId;
    }

    public function businessDate(): string
    {
        return $this->businessDate;
    }
}
