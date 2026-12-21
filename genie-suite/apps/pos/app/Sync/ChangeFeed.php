<?php

namespace App\Sync;

use App\Domain\BusinessDay\BusinessDayStatus;
use App\Domain\Drawer\DrawerStatus;
use App\Einvoice\TaxInvoices;
use App\Models\BusinessDay;
use App\Models\Change;
use App\Models\ClockEntry;
use App\Models\DrawerSession;
use App\Models\Order;
use App\Models\Outlet;
use App\Models\TaxInvoice;
use App\Models\TrainingSession;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Each outlet's change feed (ADR-050): every change to its records, in the order made, numbered from 1 with no gaps.
 * A change takes its number from the outlet's row in `change_counters`, locked by the transaction that makes the
 * change, so numbers commit in order: a reader that has seen n never later finds a change below n it missed.
 *
 * A device reads it from a cursor; with none, it starts from a snapshot of the outlet's live records and the head
 * cursor. Entries are pruned after Change::KEEP_DAYS: a cursor older than that is expired, and the device takes a
 * snapshot again (after sending its outbox).
 */
final class ChangeFeed
{
    public const DEFAULT_LIMIT = 100;

    public const MAX_LIMIT = 500;

    /** The record types of the feed (each change's `record_type`), each with its document's JSON Schema. */
    public const ORDER = 'order';

    public const BUSINESS_DAY = 'business_day';

    public const DRAWER_SESSION = 'drawer_session';

    public const CLOCK_ENTRY = 'clock_entry';

    public const TRAINING_SESSION = 'training_session';

    /** A tax invoice or refund note (B14a): the server's record, no reducer's. */
    public const TAX_INVOICE = 'tax_invoice';

    public function __construct(private readonly FeedNotifier $notifier) {}

    /**
     * Adds a record's document to the outlet's feed, inside the caller's transaction; its devices are nudged once the
     * request is done (FeedNotifier).
     *
     * @param  array<string, mixed>  $document
     */
    public function append(int $tenantId, string $outletId, string $recordType, string $recordId, array $document, ?string $commandId): int
    {
        DB::table('change_counters')->insertOrIgnore(['outlet_id' => $outletId, 'tenant_id' => $tenantId, 'last_number' => 0]);
        $number = (int) DB::selectOne(
            'UPDATE change_counters SET last_number = last_number + 1 WHERE outlet_id = ? RETURNING last_number',
            [$outletId],
        )->last_number;

        (new Change)->forceFill([
            'tenant_id' => $tenantId,
            'outlet_id' => $outletId,
            'number' => $number,
            'record_type' => $recordType,
            'record_id' => $recordId,
            'document' => $document,
            'command_id' => $commandId,
        ])->save();
        $this->notifier->mark($outletId);

        return $number;
    }

    /** The number of the outlet's last change; 0 before its first. */
    public function head(string $outletId): int
    {
        return (int) DB::table('change_counters')->where('outlet_id', $outletId)->value('last_number');
    }

    /**
     * What a device starts from, and the cursor it is current to: the outlet's business days that are open and its
     * latest (so a device knows the day is closed), its open drawer sessions, clock entries and training sessions (B15,
     * B15r: a device in training reads its own mode from them), and its live orders: open, held, or still in the
     * kitchen (B12a: a round not collected, as a paid takeaway being made). And the tax invoices (B14a) of the orders
     * it carries, and those changed in the last 24 hours. Read under a share lock on the outlet's counter, so no change
     * commits between them and the cursor.
     */
    public function snapshot(Outlet $outlet): FeedPage
    {
        return DB::transaction(function () use ($outlet): FeedPage {
            $head = (int) DB::table('change_counters')->where('outlet_id', $outlet->id)->sharedLock()->value('last_number');
            $latest = BusinessDay::query()->where('outlet_id', $outlet->id)->max('business_date');
            $days = BusinessDay::query()
                ->where('outlet_id', $outlet->id)
                ->where(fn (Builder $query) => $query->where('status', BusinessDayStatus::Open)->orWhere('business_date', $latest))
                ->orderBy('business_date')
                ->get(['id', 'document']);
            $drawers = DrawerSession::query()
                ->where(['outlet_id' => $outlet->id, 'status' => DrawerStatus::Open])
                ->orderBy('opened_at')
                ->orderBy('id')
                ->get(['id', 'document']);
            $clockEntries = ClockEntry::query()
                ->where('outlet_id', $outlet->id)
                ->whereNull('clocked_out_at')
                ->orderBy('clocked_in_at')
                ->orderBy('id')
                ->get(['id', 'document']);
            $sessions = TrainingSession::query()
                ->where('outlet_id', $outlet->id)
                ->whereNull('ended_at')
                ->orderBy('started_at')
                ->orderBy('id')
                ->get(['id', 'document']);
            $orders = Order::query()
                ->where('outlet_id', $outlet->id)
                ->where(fn (Builder $query) => $query->whereIn('status', ['open', 'held'])->orWhere('in_kitchen', true))
                ->orderBy('opened_at')
                ->orderBy('id')
                ->get(['id', 'document']);
            // The tax invoices of the orders it carries, and any changed in the last day (a number or a status the
            // device shows on a paid order): a till's requests and their notes only, never the supplier's books (B14c).
            $taxInvoices = TaxInvoice::query()
                ->onFeed()
                ->where('outlet_id', $outlet->id)
                ->where(fn (Builder $query) => $query->whereIn('order_id', $orders->pluck('id'))->orWhere('updated_at', '>=', now()->subDay()))
                ->orderBy('created_at')
                ->orderBy('id')
                ->get();

            return new FeedPage(
                changes: [
                    ...$days->map(fn (BusinessDay $day) => new FeedChange(self::BUSINESS_DAY, $day->id, $day->document)),
                    ...$drawers->map(fn (DrawerSession $drawer) => new FeedChange(self::DRAWER_SESSION, $drawer->id, $drawer->document)),
                    ...$clockEntries->map(fn (ClockEntry $entry) => new FeedChange(self::CLOCK_ENTRY, $entry->id, $entry->document)),
                    ...$sessions->map(fn (TrainingSession $session) => new FeedChange(self::TRAINING_SESSION, $session->id, $session->document)),
                    ...$orders->map(fn (Order $order) => new FeedChange(self::ORDER, $order->id, $order->document)),
                    ...$taxInvoices->map(fn (TaxInvoice $invoice) => new FeedChange(self::TAX_INVOICE, $invoice->id, TaxInvoices::record($invoice))),
                ],
                cursor: new Cursor($outlet->id, $head),
                hasMore: false,
                snapshot: true,
            );
        });
    }

    /**
     * The outlet's changes after the cursor, at most `$limit`; null when the cursor is expired (the changes right
     * after it were pruned) or past the head.
     */
    public function after(Cursor $cursor, int $limit): ?FeedPage
    {
        $changes = Change::query()
            ->where('outlet_id', $cursor->outletId)
            ->where('number', '>', $cursor->number)
            ->orderBy('number')
            ->limit($limit + 1)
            ->get(['number', 'record_type', 'record_id', 'document']);

        // Numbers have no gaps, so a first change past n + 1 means the ones between were pruned; and with none after
        // the cursor, it must be the head (a cursor past it is not one this feed gave).
        $first = $changes->first();
        if ($first === null ? $this->head($cursor->outletId) !== $cursor->number : $first->number !== $cursor->number + 1) {
            return null;
        }

        $page = $changes->take($limit);

        return new FeedPage(
            changes: $page->map(fn (Change $change) => new FeedChange($change->record_type, $change->record_id, $change->document))->all(),
            cursor: new Cursor($cursor->outletId, $page->last()->number ?? $cursor->number),
            hasMore: $changes->count() > $limit,
            snapshot: false,
        );
    }
}
