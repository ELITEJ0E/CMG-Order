<?php

namespace App\Cdp;

/**
 * A CDP answer the POS passes on: its status, its JSON body (null for a 304), and its ETag where it has one.
 */
final readonly class CdpAnswer
{
    /** @param  array<string, mixed>|null  $body */
    public function __construct(public int $status, public ?array $body, public ?string $etag = null) {}
}
