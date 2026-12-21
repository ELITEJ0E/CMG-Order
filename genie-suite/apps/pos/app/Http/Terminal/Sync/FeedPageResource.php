<?php

namespace App\Http\Terminal\Sync;

use App\Sync\FeedChange;
use App\Sync\FeedPage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin FeedPage
 */
final class FeedPageResource extends JsonResource
{
    public static $wrap = null;

    public function __construct(FeedPage $page, private readonly string $catalogVersion)
    {
        parent::__construct($page);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            /**
             * Records changed, oldest change first, each with its whole document after the change; a record may come
             * more than once. `type` says which: an `order`, a `business_day`, a `drawer_session`, a `clock_entry`, a
             * `training_session` or a `tax_invoice` (resources/contracts/sync: order, business-day, drawer-session,
             * clock-entry, training-session and tax-invoice .schema.json; a tax invoice is the server's record, with
             * its number and LHDN status, never the buyer). In a snapshot: the outlet's open business days and its
             * latest one, its open drawer sessions, clock entries and training sessions, its open and held orders and
             * those still in the kitchen (a round not collected, as a paid takeaway being made), and the tax invoices
             * of those orders and any changed in the last 24 hours.
             *
             * @var list<array{type: 'order'|'business_day'|'drawer_session'|'clock_entry'|'training_session'|'tax_invoice', id: string, document: array<string, mixed>}>
             */
            'changes' => array_map(fn (FeedChange $change) => [
                'type' => $change->type,
                'id' => $change->id,
                'document' => $change->document,
            ], $this->changes),
            /**
             * Send it as `cursor` for the changes after these.
             *
             * @example djE6MDE5M2EwMDAtMDAwMC03MDAwLTgwMDAtMDAwMDAwMDAwMDAxOjQy
             */
            'next_cursor' => $this->cursor->encode(),
            /** Whether more changes wait after `next_cursor`: read again at once. */
            'has_more' => $this->hasMore,
            /** Whether this is a snapshot (no cursor was sent): the device replaces its records with these. */
            'snapshot' => $this->snapshot,
            /**
             * The outlet's catalogue version now (`GET /catalog`'s `ETag`): fetch the catalogue when it differs.
             *
             * @example 9f86d081884c7d659a2feaa0c55ad015a3bf4f1b2b0b822cd15d6c15b0f00a08
             */
            'catalog_version' => $this->catalogVersion,
        ];
    }
}
