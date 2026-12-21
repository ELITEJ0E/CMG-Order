<?php

namespace App\Catalog;

use App\Sync\FeedNotifier;
use Closure;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Each outlet's catalogue revision (`outlets.catalog_revision`), raised by every write to what its devices get, in
 * the write's own transaction: a Tenant-wide record (an item, a staff member) raises every outlet of the Tenant, an
 * outlet's own (a table, its settings) raises that outlet. TerminalCatalog keeps the built document while its revision
 * is the outlet's, so a reader never gets a document older than the data it could read.
 *
 * Models raise it through ChangesCatalog; a write that goes around the model events (a pivot sync, a bulk update)
 * calls touchTenant() or touchOutlet() itself. A long write (the import) runs in batch(), which raises each revision
 * once at its end instead of once a row. An outlet's own change nudges its devices (FeedNotifier); a Tenant-wide one
 * waits for their next poll.
 */
final class CatalogRevision
{
    private int $batches = 0;

    /** @var array<int, true> */
    private array $pendingTenants = [];

    /** @var array<string, true> */
    private array $pendingOutlets = [];

    public function __construct(private readonly FeedNotifier $notifier) {}

    public function touchTenant(int $tenantId): void
    {
        if ($this->batches > 0) {
            $this->pendingTenants[$tenantId] = true;

            return;
        }

        DB::table('outlets')->where('tenant_id', $tenantId)->increment('catalog_revision');
    }

    public function touchOutlet(string $outletId): void
    {
        if ($this->batches > 0) {
            $this->pendingOutlets[$outletId] = true;

            return;
        }

        DB::table('outlets')->where('id', $outletId)->increment('catalog_revision');
        $this->notifier->mark($outletId);
    }

    /**
     * Run `$callback` with the revisions raised once, after it. Run it inside the write's transaction, so the
     * revisions commit with the data.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function batch(Closure $callback): mixed
    {
        $this->batches++;

        try {
            $result = $callback();
        } catch (Throwable $exception) {
            // The write is rolled back: nothing to raise.
            if (--$this->batches === 0) {
                [$this->pendingTenants, $this->pendingOutlets] = [[], []];
            }

            throw $exception;
        }

        if (--$this->batches === 0) {
            [$tenants, $outlets] = [array_keys($this->pendingTenants), array_keys($this->pendingOutlets)];
            [$this->pendingTenants, $this->pendingOutlets] = [[], []];

            foreach ($tenants as $tenantId) {
                $this->touchTenant($tenantId);
            }

            foreach ($outlets as $outletId) {
                $this->touchOutlet($outletId);
            }
        }

        return $result;
    }

    /** The outlet's revision now. */
    public function of(string $outletId): int
    {
        return (int) DB::table('outlets')->where('id', $outletId)->value('catalog_revision');
    }
}
