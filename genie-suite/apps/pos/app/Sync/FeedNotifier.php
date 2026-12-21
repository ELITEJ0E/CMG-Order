<?php

namespace App\Sync;

use App\Catalog\TerminalCatalog;
use App\Events\FeedAdvanced;
use App\Models\Outlet;
use App\Tenancy\CurrentTenant;
use Throwable;

/**
 * Nudges an outlet's devices through Reverb when its change feed or catalogue moved in this request (FeedAdvanced).
 * Scoped to the request: ChangeFeed::append and CatalogRevision::touchOutlet mark the outlet, and flush() runs once the
 * response is sent (AppServiceProvider's terminating callback), after every transaction has committed, so a device
 * that reads at once finds the change. A batch of commands is one nudge per outlet. A failed broadcast (Reverb down)
 * is reported, never failing the request: devices still poll.
 */
final class FeedNotifier
{
    /** @var array<string, true> */
    private array $outlets = [];

    public function mark(string $outletId): void
    {
        $this->outlets[$outletId] = true;
    }

    /** Broadcasts a FeedAdvanced to each outlet marked, as its Tenant, and forgets them. */
    public function flush(ChangeFeed $feed, TerminalCatalog $catalog): void
    {
        $outletIds = array_keys($this->outlets);
        $this->outlets = [];

        foreach ($outletIds as $outletId) {
            try {
                $outlet = Outlet::query()->withoutGlobalScope('tenant')->find($outletId);
                if ($outlet !== null) {
                    CurrentTenant::run($outlet->tenant_id, fn () => event(new FeedAdvanced($outletId, $feed->head($outletId), $catalog->of($outlet)['version'])));
                }
            } catch (Throwable $exception) {
                report($exception);
            }
        }
    }
}
