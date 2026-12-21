<?php

namespace App\DemoTenants;

use App\Customer\BusinessDay;
use App\Customer\CustomerDatabase;
use App\Warehouse\FactsAsOf;
use App\Warehouse\OrderHabits;
use App\Warehouse\WarehouseDatabase;
use Database\Seeders\DemoTenantSeeder;
use Genie\TenantGenerator\Core\Check\Comparison;
use Genie\TenantGenerator\Core\Check\HourlyOrderCounts;
use Genie\TenantGenerator\Core\Format\InvalidDemoTenant;
use Genie\TenantGenerator\Core\Registry\InvalidRegistry;
use Genie\TenantGenerator\Core\Registry\Registry;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use RuntimeException;

/**
 * Checks that the CDP holds a Demo Tenant's orders as its generated files have them, per outlet, business date and
 * hour of completion in Malaysian time: its POS Orders (not voided), and the Members' orders Ordering Habits reads from
 * the warehouse, through the as-of date the last CDP build used. Read-only. Fails on any mismatch, or when either holds
 * nothing for the Tenant. The expected counts come from the core (HourlyOrderCounts), the same for every app.
 *
 * Only the files' period counts: a day that slid out of the files when they were regenerated ending
 * today stays in the databases, older than the period, and is no mismatch.
 */
#[Signature('demo-tenant:check
    {name : A Demo Tenant the Registry names}
    {--registry= : The Registry file (default: demo-tenants.yaml in the repo root)}')]
#[Description('Compare a Demo Tenant\'s orders by hour in the CDP with its generated files')]
final class CheckDemoTenant extends Command
{
    /** The mismatches listed per comparison, at most. */
    public const int SHOWN = 20;

    public function handle(): int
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

        $tenantId = $entry->tenantId;
        $manifest = $reader->manifest();
        $period = [$manifest->periodFrom(), $manifest->periodTo()];
        $this->components->info("Demo Tenant '{$entry->name}' (Tenant {$tenantId}) in the CDP, by the hour each order completed, {$period[0]} to {$period[1]}.");

        $passed = $this->report('POS Orders', HourlyOrderCounts::compare(
            HourlyOrderCounts::byCompletedHour($reader, false, null),
            self::counts(CustomerDatabase::connection()->table('pos_orders')
                ->where('tenant_id', $tenantId)
                ->whereBetween('business_date', $period)
                ->whereNull('voided_at')
                ->selectRaw("outlet_id, business_date, extract(hour from completed_at at time zone '".BusinessDay::TIMEZONE."')::int as hour, count(*) as orders")
                ->groupBy('outlet_id', 'business_date', 'hour')),
        ));

        $asOf = FactsAsOf::latest()?->date->toDateString();
        if ($asOf === null) {
            $this->components->error('Ordering Habits: the CDP warehouse has never been built. Build it, from data-pipeline/: uv run python -m runner request cdp build --wait');

            return self::FAILURE;
        }
        $passed = $this->report("Ordering Habits (Members' orders, as of {$asOf})", HourlyOrderCounts::compare(
            HourlyOrderCounts::byCompletedHour($reader, true, $asOf),
            self::counts(WarehouseDatabase::forTenant(OrderHabits::HOURLY, $tenantId)
                ->whereBetween('business_date', $period)
                ->selectRaw('outlet_id, business_date, hour, sum(member_orders) as orders')
                ->groupBy('outlet_id', 'business_date', 'hour')),
        )) && $passed;

        return $passed ? self::SUCCESS : self::FAILURE;
    }

    /**
     * @return array<string, int> by HourlyOrderCounts::key()
     */
    private static function counts(Builder $query): array
    {
        $counts = [];
        foreach ($query->get() as $row) {
            $counts[HourlyOrderCounts::key($row->outlet_id, (string) $row->business_date, (int) $row->hour)] = (int) $row->orders;
        }

        return $counts;
    }

    private function report(string $what, Comparison $comparison): bool
    {
        $this->newLine();
        foreach ($comparison->report($what, self::SHOWN) as $line) {
            $this->line($line);
        }

        if ($comparison->passed()) {
            $this->components->info("{$what}: pass.");
        } else {
            $this->components->error($comparison->expectedTotal === 0
                ? "{$what}: fail: the files have no such orders to compare."
                : "{$what}: fail.");
        }

        return $comparison->passed();
    }
}
