<?php

declare(strict_types=1);

namespace App\Commands;

use Genie\TenantGenerator\Core\Archetype\Archetype;
use Genie\TenantGenerator\Core\Format\InvalidDemoTenant;
use Genie\TenantGenerator\Core\Format\Reader;
use Genie\TenantGenerator\Core\Registry\InvalidRegistry;
use Genie\TenantGenerator\Core\Registry\Registry;
use Genie\TenantGenerator\Core\Registry\RegistryEntry;
use Illuminate\Support\Carbon;
use LaravelZero\Framework\Commands\Command;

/**
 * One Demo Tenant the Registry (demo-tenants.yaml) names, as KEY=value lines for bash (bin/demo-tenant):
 *
 *     eval "$(php tools/tenant-generator/tenant-generator registry kopitiam)"
 *
 * Values are shell-quoted. With --generate-command, only the command that generates it, as the seeders print it.
 * With --differences=<directory>, how the Demo Tenant generated there differs from the entry, one line each
 * (RegistryEntry::differencesFrom, the changed Archetype included), nothing when it matches: bin/demo-tenant asks
 * before it extends files, so it compares no field itself. With --names and no name, every name, one a line, in the
 * file's order: bin/demo-tenant up --all runs them in it.
 */
class RegistryCommand extends Command
{
    protected $signature = 'registry
        {name? : A Demo Tenant the Registry names}
        {--names : Print only the names the Registry has, one a line}
        {--generate-command : Print only the command, run from the repo root, that generates it}
        {--differences= : A generated Demo Tenant\'s directory: print how it differs from the entry, one line each}
        {--registry= : The Registry file (default: demo-tenants.yaml in the repo root)}';

    protected $description = 'Print a Demo Tenant the Registry names, as KEY=value lines for bash';

    public function handle(): int
    {
        if (($this->argument('name') !== null) === (bool) $this->option('names')) {
            $this->getOutput()->getErrorStyle()->writeln("<error>Give a Demo Tenant's name, or --names for every one.</error>");

            return self::FAILURE;
        }

        try {
            $registry = $this->option('registry')
                ? Registry::fromFile((string) $this->option('registry'))
                : Registry::find(dirname($this->laravel->basePath(), 2));
            if ($this->option('names')) {
                foreach ($registry->entries() as $entry) {
                    $this->line($entry->name);
                }

                return self::SUCCESS;
            }
            $entry = $registry->entry((string) $this->argument('name'));
        } catch (InvalidRegistry $e) {
            // On stderr, so a caller's eval gets nothing.
            $this->getOutput()->getErrorStyle()->writeln("<error>{$e->getMessage()}</error>");

            return self::FAILURE;
        }

        if ($this->option('differences') !== null) {
            return $this->differences($entry, (string) $this->option('differences'));
        }

        if ($this->option('generate-command')) {
            $this->line($entry->generateCommand());

            return self::SUCCESS;
        }

        // "today" or "yesterday" as generate resolves it, in the Archetype's time zone; and yesterday there, the last day
        // a batch build closes.
        $now = Carbon::now()->toDateTimeImmutable();
        $archetype = Archetype::named($entry->archetype);
        $timezone = $archetype->timezone();
        $resolved = Registry::resolveAnchor($entry->anchor, $now, $timezone);

        $values = [
            'NAME' => $entry->name,
            'TENANT_ID' => (string) $entry->tenantId,
            'ARCHETYPE' => $entry->archetype,
            'SEED' => (string) $entry->randomSeed,
            'DAYS' => (string) $entry->days,
            'ANCHOR' => $entry->anchor,
            'RESOLVED_ANCHOR' => $resolved,
            'YESTERDAY' => Registry::resolveAnchor(Registry::YESTERDAY, $now, $timezone),
            'DIRECTORY' => $entry->relativeDirectory(),
            'SLUG' => $entry->slug(),
            'EMAIL' => $entry->email(),
            'BRAND' => $archetype->brandName(),
        ];
        foreach ($values as $key => $value) {
            $this->line("{$key}=".self::quoted($value));
        }

        return self::SUCCESS;
    }

    /** Prints each way the manifest in $directory differs from $entry; fails, on stderr, when it can't be read. */
    private function differences(RegistryEntry $entry, string $directory): int
    {
        try {
            $manifest = Reader::open($directory)->manifest();
        } catch (InvalidDemoTenant $e) {
            $this->getOutput()->getErrorStyle()->writeln("<error>{$e->summary($directory)}</error>");

            return self::FAILURE;
        }
        foreach ($entry->differencesFrom($manifest) as $difference) {
            $this->line($difference);
        }

        return self::SUCCESS;
    }

    /** $value as bash reads it back: bare when it is only safe characters, otherwise single-quoted. */
    private static function quoted(string $value): string
    {
        return preg_match('/^[A-Za-z0-9_.@\/:-]+$/', $value) === 1
            ? $value
            : "'".str_replace("'", "'\\''", $value)."'";
    }
}
