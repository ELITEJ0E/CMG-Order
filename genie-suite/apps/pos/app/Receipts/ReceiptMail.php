<?php

namespace App\Receipts;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** An email receipt: the receipt document laid out as a plain HTML page, its CSS inline. */
final class ReceiptMail extends Mailable
{
    /** @param  array<string, mixed>  $receipt  a receipt document (App\Domain\Receipt\ReceiptDocument) */
    public function __construct(public readonly array $receipt) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Your receipt from {$this->receipt['merchant']['outlet_name']}: {$this->receipt['order_number']}");
    }

    public function content(): Content
    {
        return new Content(html: 'receipts.email', with: ['receipt' => $this->receipt]);
    }
}
