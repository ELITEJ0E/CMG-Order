<?php

namespace App\Broadcasting\Http;

use App\Broadcasting\BroadcastText;
use App\Messaging\OptOutLink;
use App\Messaging\SmsText;

/**
 * What the pages need to show a template as it will be sent (D12), counted the way the server counts it.
 */
final class Composer
{
    /**
     * @return array{brand: string, head: string, optOut: string, perPart: int, maxParts: int}
     */
    public static function props(): array
    {
        $brand = BroadcastText::brand();

        return [
            'brand' => $brand,
            'head' => BroadcastText::head($brand),
            // The opt-out link each Member's SMS ends with, its code a sample: as long as every Member's (slice 9d).
            'optOut' => OptOutLink::sample(),
            // English only (D15), so one part is always the ASCII limit.
            'perPart' => SmsText::ASCII_PER_PART,
            'maxParts' => BroadcastText::MAX_PARTS,
        ];
    }
}
