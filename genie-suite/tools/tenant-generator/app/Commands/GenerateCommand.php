<?php

declare(strict_types=1);

namespace App\Commands;

use Genie\TenantGenerator\Core\Archetype\Archetype;
use Genie\TenantGenerator\Core\Archetype\InvalidArchetype;
use Genie\TenantGenerator\Core\Format\Manifest;
use Genie\TenantGenerator\Core\Format\Reader;
use Genie\TenantGenerator\Core\Generation\GenerationFailed;
use Genie\TenantGenerator\Core\Generation\GenerationRequest;
use Genie\TenantGenerator\Core\Generation\Generator;
use Genie\TenantGenerator\Core\Registry\Registry;
use Illuminate\Support\Carbon;
use LaravelZero\Framework\Commands\Command;

class GenerateCommand extends Command
{
    protected $signature = 'generate
        {--archetype=kopitiam : An Archetype\'s name (core/resources/archetypes) or the path of its YAML file}
        {--seed=42 : The random_seed: the same seed gives the same Demo Tenant}
        {--anchor=yesterday : The period\'s last business day: YYYY-MM-DD, or "today" or "yesterday" in the Archetype\'s time zone}
        {--days=7 : How many business days the period has, ending on the anchor}
        {--out= : The directory to write (default: <repo root>/.demo-tenants/<archetype>)}
        {--force : Overwrite a directory that is not empty}';

    protected $description = 'Generate a Demo Tenant from an Archetype';

    public function handle(Generator $generator): int
    {
        try {
            $archetype = $this->archetype((string) $this->option('archetype'));
            $request = new GenerationRequest($archetype, $this->integer('seed'), $this->anchor($archetype), $this->integer('days'));
        } catch (InvalidArchetype|\InvalidArgumentException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $out = (string) ($this->option('out') ?: $this->repoRoot().'/.demo-tenants/'.$archetype->name());
        if ($this->isNonEmptyDirectory($out) && ! $this->option('force')) {
            $this->components->error("{$out} is not empty. Pass --force to overwrite it.");

            return self::FAILURE;
        }
        if (file_exists($out) && ! is_dir($out)) {
            $this->components->error("{$out} is a file, not a directory.");

            return self::FAILURE;
        }

        try {
            $manifest = $generator->generate($request, $out);
        } catch (GenerationFailed $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $this->summary($out, $manifest, Reader::open($out)->expected()['days']);

        return self::SUCCESS;
    }

    private function archetype(string $option): Archetype
    {
        $isPath = is_file($option) || str_contains($option, '/') || str_ends_with($option, '.yaml') || str_ends_with($option, '.yml');

        return $isPath ? Archetype::fromFile($option) : Archetype::named($option);
    }

    /**
     * "today" is today in the Archetype's time zone, "yesterday" the day before; a date is taken as written. The core
     * never reads the clock, so the CLI passes it now.
     */
    private function anchor(Archetype $archetype): string
    {
        return Registry::resolveAnchor((string) $this->option('anchor'), Carbon::now()->toDateTimeImmutable(), $archetype->timezone());
    }

    private function integer(string $option): int
    {
        $value = (string) $this->option($option);
        if (preg_match('/^-?\d+$/', $value) !== 1 || (string) (int) $value !== ltrim($value, '+')) {
            throw new \InvalidArgumentException("--{$option} must be a whole number (got '{$value}')");
        }

        return (int) $value;
    }

    private function isNonEmptyDirectory(string $path): bool
    {
        return is_dir($path) && array_diff(scandir($path) ?: [], ['.', '..']) !== [];
    }

    private function repoRoot(): string
    {
        return dirname($this->laravel->basePath(), 2);
    }

    /** @param list<array<string, mixed>> $days expected.json's rows */
    private function summary(string $out, Manifest $manifest, array $days): void
    {
        $completed = array_sum(array_column($days, 'orders'));
        $voided = array_sum(array_column($days, 'voided'));
        $customerOrders = array_sum(array_column($days, 'customer_orders'));
        $collected = array_sum(array_column($days, 'collected'));
        $net = array_sum(array_column($days, 'net'));
        $money = static fn (int|float $minor): string => $manifest->currency().' '.number_format($minor / 100, 2);

        $this->components->info("Demo Tenant written to {$out}");
        $this->components->twoColumnDetail('Archetype', "{$manifest->archetypeName()} (sha256 ".substr($manifest->archetypeSha256(), 0, 12).')');
        $this->components->twoColumnDetail('Tenant', "{$manifest->brandName()} ({$manifest->tenantRef()}, {$manifest->timezone()})");
        $this->components->twoColumnDetail('Restaurant type', $manifest->restaurantType());
        $this->components->twoColumnDetail('Random seed', (string) $manifest->randomSeed());
        $this->components->twoColumnDetail('Period', "{$manifest->periodFrom()} – {$manifest->periodTo()} ({$manifest->days()} days)");
        $this->components->twoColumnDetail('Outlets', (string) $manifest->rows('outlets'));
        $this->components->twoColumnDetail('Menu items', (string) $manifest->rows('menu_items'));
        $this->components->twoColumnDetail('Customers', (string) $manifest->rows('customers'));
        $this->components->twoColumnDetail('Orders', "{$manifest->rows('orders')} ({$completed} completed, {$voided} voided)");
        $this->components->twoColumnDetail('Customer orders', sprintf('%d (%.1f%% of completed)', $customerOrders, $completed === 0 ? 0 : $customerOrders / $completed * 100));
        $this->components->twoColumnDetail('Net sales', $money($net));
        $this->components->twoColumnDetail('Collected', $money($collected));
        $this->components->twoColumnDetail('Collected per outlet-day', $money($days === [] ? 0 : $collected / count($days)));
        $this->components->twoColumnDetail('Mean ticket', $money($completed === 0 ? 0 : $collected / $completed));
    }
}
