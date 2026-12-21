<?php

namespace App\Einvoice;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** A validated tax invoice for its buyer (B14a): the buyer's copy as a plain HTML page, its CSS inline. */
final class TaxInvoiceMail extends Mailable
{
    /** @param  array<string, mixed>  $invoice  the buyer's copy (TaxInvoicePage) */
    public function __construct(public readonly array $invoice) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Your tax invoice from {$this->invoice['supplier']['name']}: {$this->invoice['number']}");
    }

    public function content(): Content
    {
        return new Content(html: 'receipts.tax-invoice-email', with: ['invoice' => $this->invoice]);
    }
}
