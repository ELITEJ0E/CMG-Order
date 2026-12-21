<?php

namespace App\Customer\Push;

use App\Messaging\Fill;
use App\Messaging\PushText;

/**
 * A send's push, what tapping it opens (slice 9c, D15), and what fills each blank its title and body hold, such as
 * {{first_name}} (K2c), with the Offer Issue whose Voucher the voucher blanks name.
 */
final readonly class OutgoingPush
{
    /**
     * @param  array<string, Fill>  $fills  by blank
     */
    public function __construct(public PushText $push, public PushLink $link, public array $fills = [], public ?int $offerIssueId = null) {}
}
