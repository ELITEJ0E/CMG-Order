<?php

namespace App\Console\Commands;

use App\Models\Core\FctOrder;
use App\Models\Marts\HourlySalesByOutlet;
use App\Services\Warehouse\Placements;
use App\Services\Warehouse\UnknownWarehouse;
use App\Services\Warehouse\Warehouses;
use Database\Seeders\DemoTenantSeeder;
use Genie\TenantGenerator\Core\Check\HourlyOrderCounts;
use Genie\TenantGenerator\Core\Format\InvalidDemoTenant;
use Genie\TenantGenerator\Core\Registry\InvalidRegistry;
use Genie\TenantGenerator\Core\Registry\Registry;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Checks that the Dashboard's hourly sales hold a Demo Tenant's completed orders as its generated files have them, per
 * outlet, business date and the hour each order was placed (else completed): the genie source's rule. Reads the
 * Tenant's warehouse through its placement, on the Dashboard's read-only login. Fails on any mismatch, or when the
 * Tenant has no rows. The expected counts come from the core (HourlyOrderCounts), the same for every app.
 *
 * A load takes only the orders completed by the time it runs, so the files' orders count only up to the latest
 * completed_at the Tenant has in core (core.fct_orders for Closed Days, core.fct_speed_orders for Open Days): the cutoff
 * of its last load. Only the files' period counts: a day that slid out of the files when they were regenerated ending
 * today stays in the warehouse, older than the period, and is no mismatch.
 */
#[Signature('demo-tenant:check
    {name : A Demo Tenant the Registry names}
    {--registry= : The Registry file (default: demo-tenants.yaml in the repo root)}')]
#[Description('Compare a Demo Tenant\'s orders by hour in the Dashboard with its generated files')]
class CheckDemoTenant extends Command
{
    /** The mismatches listed, at most. */
    public const int SHOWN = 20;

    /** The speed layer's orders: fct_orders' columns for each Tenant's Open Days, rebuilt by every Sync. */
    private const SPEED_ORDERS = 'core.fct_speed_orders';

    public function handle(Placements $placements, Warehouses $warehouses): int
    {
        try {
            DemoTenantSeeder::refuseUnlessAvailable();
            $registry = $this->option('registry') ? Registry::fromFile((string) $this->option('registry')) : Registry::find(base_path());
            $entry = $registry->entry((string) $this->argument('name'));
            $reader = $entry->open();
        } catch (RuntimeException|InvalidRegistry|InvalidDemoTenant $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $problem = DemoTenantSeeder::placementProblem($placements, $entry);
        if ($problem !== null) {
            $this->components->error($problem);

            return self::FAILURE;
        }
        try {
            $warehouses->connectionFor($entry->tenantId);
        } catch (UnknownWarehouse $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $manifest = $reader->manifest();
        $period = [$manifest->periodFrom(), $manifest->periodTo()];
        $loadedThrough = $this->latestCompletedAt($warehouses->connectionFor($entry->tenantId), $entry->tenantId);
        $this->components->info("Demo Tenant '{$entry->name}' (Tenant {$entry->tenantId}) in the Dashboard, by the hour each order was placed, {$period[0]} to {$period[1]}"
            .($loadedThrough === null ? '.' : ', up to the latest loaded, completed at '.$loadedThrough->format('Y-m-d H:i:s').'.'));

        $actual = [];
        $rows = HourlySalesByOutlet::forTenant($entry->tenantId)
            ->whereBetween('business_date', $period)
            ->selectRaw('outlet_id, business_date, hour, sum(total_orders) as orders')
            ->groupBy('outlet_id', 'business_date', 'hour')
            ->toBase()
            ->get();
        foreach ($rows as $row) {
            $actual[HourlyOrderCounts::key($row->outlet_id, (string) $row->business_date, (int) $row->hour)] = (int) $row->orders;
        }

        $what = 'Hourly sales';
        $comparison = HourlyOrderCounts::compare(HourlyOrderCounts::byPlacedHour($reader, $loadedThrough), $actual);
        $this->newLine();
        foreach ($comparison->report($what, self::SHOWN) as $line) {
            $this->line($line);
        }

        if ($loadedThrough === null) {
            $this->components->error("{$what}: fail: core holds no orders for Tenant {$entry->tenantId}. Sync it (bin/demo-tenant up {$entry->name}).");

            return self::FAILURE;
        }
        if (! $comparison->passed()) {
            $this->components->error("{$what}: fail.");

            return self::FAILURE;
        }
        $this->components->info("{$what}: pass.");

        return self::SUCCESS;
    }

    /**
     * The latest completed_at of the Tenant's orders in core, Closed Days' and Open Days' (naive local time in the
     * business time zone), as an instant: null when it has none.
     */
    private function latestCompletedAt(string $connection, int $tenantId): ?\DateTimeImmutable
    {
        $latest = max(array_map(
            fn (string $table): ?string => DB::connection($connection)->table($table)->where('tenant_id', $tenantId)->max('completed_at'),
            [(new FctOrder)->getTable(), self::SPEED_ORDERS],
        ));

        return $latest === null ? null : new \DateTimeImmutable($latest, new \DateTimeZone(config('dashboard.business_timezone')));
    }
}
