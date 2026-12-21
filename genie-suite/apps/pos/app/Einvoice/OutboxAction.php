<?php

namespace App\Einvoice;

/**
 * What a row of `einvoice_outbox` asks of MyInvois: submit the invoice's document, or poll its submission for LHDN's
 * validation (B14a); cancel a valid document, or watch a valid full invoice for its buyer's rejection request (B14c).
 */
enum OutboxAction: string
{
    case Submit = 'submit';
    case Poll = 'poll';
    case Cancel = 'cancel';
    case Watch = 'watch';

    /**
     * How long the row is tried before it is given up: a submission within LHDN's 72 hours [LHDN: check], a poll a day;
     * a cancel until the end of the 72 hours after validation (set per row when queued), a watch until they are over.
     */
    public function giveUpHours(): int
    {
        return match ($this) {
            self::Submit => 72,
            self::Poll => 24,
            self::Cancel => 72,
            self::Watch => 73,
        };
    }
}
