<?php

namespace App\Customer\Vouchers;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * The alert staff get when an Automation left Members out because a Voucher reached its cap (ADR-041).
 */
final class VoucherCapReached extends Mailable
{
    use Queueable;

    public function __construct(
        public readonly string $voucherName,
        public readonly int $voucherId,
        public readonly string $automationName,
        public readonly int $skipped,
        public readonly ?int $capTotal,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('Voucher :name has reached its cap', ['name' => $this->voucherName]));
    }

    public function content(): Content
    {
        return new Content(text: 'mail.voucher-cap-reached', with: ['url' => url("/vouchers/{$this->voucherId}")]);
    }
}
