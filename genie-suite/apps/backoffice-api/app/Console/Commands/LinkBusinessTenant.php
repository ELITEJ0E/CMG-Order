<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Business;
use Illuminate\Console\Command;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Names a business's Tenant in Genie's CDP (`businesses.tenant_id`): its customers
 * then sign in as Members of that Tenant and its paid orders earn there. Run by
 * Genie staff on the server; there is no HTTP route for it.
 *
 * A Tenant is one business's. One already linked to another business is refused,
 * unless `--force`, which moves it: the other business is unlinked in the same
 * transaction. `--unlink` takes the business off the CDP. Events already queued in
 * `cdp_events` keep the Tenant they were recorded for.
 *
 * The business is named by its slug, or by its numeric id when no slug matches.
 */
class LinkBusinessTenant extends Command
{
    protected $signature = 'business:link-tenant
        {business : The business\'s slug (or numeric id)}
        {tenant-id? : The CDP Tenant ID}
        {--unlink : Take the business off the CDP}
        {--force : Move the Tenant from the business that has it}';

    protected $description = 'Link a business to its Tenant in Genie\'s CDP, or unlink it';

    public function handle(): int
    {
        $business = $this->business((string) $this->argument('business'));
        if ($business === null) {
            $this->error(sprintf('No business with slug or id "%s".', $this->argument('business')));

            return self::FAILURE;
        }

        $tenant = $this->argument('tenant-id');

        if ($this->option('unlink')) {
            if ($tenant !== null) {
                $this->error('Give a Tenant ID or --unlink, not both.');

                return self::FAILURE;
            }

            return $this->unlink($business);
        }

        if ($tenant === null || preg_match('/^[1-9][0-9]{0,17}$/', (string) $tenant) !== 1) {
            $this->error('Give the CDP Tenant ID (a positive whole number), or --unlink.');

            return self::FAILURE;
        }

        if ($business->trashed()) {
            $this->error(sprintf('%s is deleted: restore it before linking it.', $this->name($business)));

            return self::FAILURE;
        }

        return $this->link($business, (string) $tenant);
    }

    private function link(Business $business, string $tenant): int
    {
        $was = $business->tenant_id;
        if ((string) $was === $tenant) {
            $this->info(sprintf('%s is already linked to Tenant %s.', $this->name($business), $tenant));

            return self::SUCCESS;
        }

        try {
            // The business that has the Tenant now, if another; moved only with --force.
            $holder = DB::transaction(function () use ($business, $tenant): ?Business {
                $holder = Business::withTrashed()
                    ->where('tenant_id', $tenant)
                    ->whereKeyNot($business->getKey())
                    ->lockForUpdate()
                    ->first();

                if ($holder !== null) {
                    if (! $this->option('force')) {
                        return $holder; // refused: nothing written
                    }
                    $holder->tenant_id = null;
                    $holder->save();
                }

                $business->tenant_id = $tenant;
                $business->save();

                return $holder;
            });
        } catch (UniqueConstraintViolationException) {
            // Another business took the Tenant between our check and our write.
            $this->error(sprintf('Tenant %s was just linked to another business. Run the command again.', $tenant));

            return self::FAILURE;
        }

        if ($holder !== null && ! $this->option('force')) {
            $this->error(sprintf(
                'Tenant %s is linked to %s. Nothing changed. Use --force to move it to %s.',
                $tenant,
                $this->name($holder),
                $this->name($business),
            ));

            return self::FAILURE;
        }

        if ($holder !== null) {
            $this->warn(sprintf('Moved Tenant %s from %s, which is no longer on the CDP.', $tenant, $this->name($holder)));
        }
        $this->info(sprintf(
            'Linked %s to Tenant %s%s.',
            $this->name($business),
            $tenant,
            $was !== null ? sprintf(' (was Tenant %s)', $was) : '',
        ));

        return self::SUCCESS;
    }

    private function unlink(Business $business): int
    {
        $was = $business->tenant_id;
        if ($was === null) {
            $this->info(sprintf('%s is not linked to a Tenant.', $this->name($business)));

            return self::SUCCESS;
        }

        $business->tenant_id = null;
        $business->save();
        $this->info(sprintf('Unlinked %s from Tenant %s: it is no longer on the CDP.', $this->name($business), $was));

        return self::SUCCESS;
    }

    /** The business by slug, else by id; a deleted one too, so it can be unlinked. */
    private function business(string $ref): ?Business
    {
        $query = Business::withTrashed();

        return (clone $query)->where('slug', $ref)->first()
            ?? (ctype_digit($ref) ? $query->find((int) $ref) : null);
    }

    private function name(Business $business): string
    {
        return sprintf('"%s" (%s)%s', $business->name, $business->slug, $business->trashed() ? ' [deleted]' : '');
    }
}
