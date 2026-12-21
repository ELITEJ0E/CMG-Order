<?php

declare(strict_types=1);

namespace Genie\TenantGenerator\Core\Registry;

use Genie\TenantGenerator\Core\Archetype\Archetype;
use Genie\TenantGenerator\Core\Format\InvalidDemoTenant;
use Genie\TenantGenerator\Core\Format\Manifest;
use Genie\TenantGenerator\Core\Format\Reader;

/**
 * One Demo Tenant the Registry names: what generates it (Archetype, random_seed, anchor, days), the Tenant ID the apps
 * seed it as, and the directory it is generated into.
 */
final readonly class RegistryEntry
{
    /**
     * @param  string  $anchor  as written: "today", "yesterday" or a date YYYY-MM-DD. Resolving a word is the CLI's job.
     * @param  string  $directory  absolute: <repo root>/.demo-tenants/<name>
     */
    public function __construct(
        public string $name,
        public string $archetype,
        public int $randomSeed,
        public string $anchor,
        public int $days,
        public int $tenantId,
        public string $directory,
    ) {}

    /** Whether the anchor is a date, rather than "today" or "yesterday", which the CLI resolves when it generates. */
    public function hasFixedAnchor(): bool
    {
        return ! in_array($this->anchor, Registry::RELATIVE_ANCHORS, true);
    }

    /** The directory relative to the repo root: .demo-tenants/<name>. */
    public function relativeDirectory(): string
    {
        return Registry::DIRECTORY.'/'.$this->name;
    }

    /**
     * The data pipeline's slug for this Demo Tenant: its name with underscores for hyphens, as in
     * data-pipeline/tenants/<slug>.toml and the raw schema raw_<slug>_genie.
     */
    public function slug(): string
    {
        return str_replace('-', '_', $this->name);
    }

    /** The Demo Tenant's login, in the dev realm and in the dev Dashboard: demo-<name>@genie.test. */
    public function email(): string
    {
        return "demo-{$this->name}@genie.test";
    }

    /** The command, run from the repo root, that generates this Demo Tenant into its directory. */
    public function generateCommand(): string
    {
        return sprintf(
            'php tools/tenant-generator/tenant-generator generate --archetype=%s --seed=%d --anchor=%s --days=%d --out=%s --force',
            $this->archetype, $this->randomSeed, $this->anchor, $this->days, $this->relativeDirectory(),
        );
    }

    /**
     * How a generated Demo Tenant's manifest differs from this entry: its Archetype, random_seed and days, its anchor
     * date when the entry gives a date, and, for the same Archetype, whether the bundled Archetype file changed since
     * (archetype.sha256). Empty when it matches. `bin/demo-tenant up` asks this (the CLI's `registry --differences`)
     * before it extends loaded files: new days from a changed Archetype would not continue the old ones.
     *
     * @return list<string>
     */
    public function differencesFrom(Manifest $manifest): array
    {
        $differences = $this->parameterDifferences($manifest);
        if ($manifest->archetypeName() === $this->archetype) {
            $bundled = Archetype::named($this->archetype)->sha256();
            if ($manifest->archetypeSha256() !== $bundled) {
                $differences[] = sprintf(
                    'archetype %s changed since the files were generated (sha256 %s in the files, %s bundled)',
                    $this->archetype, substr($manifest->archetypeSha256(), 0, 12), substr($bundled, 0, 12),
                );
            }
        }

        return $differences;
    }

    /**
     * Refuses a manifest generated for other parameters than this entry's (differencesFrom()).
     *
     * @throws InvalidDemoTenant naming each difference
     */
    public function assertMatches(Manifest $manifest): void
    {
        $differences = $this->differencesFrom($manifest);
        if ($differences !== []) {
            throw InvalidDemoTenant::because($this->mismatch($differences));
        }
    }

    /**
     * This Demo Tenant's directory, read: it exists, its manifest matches this entry, and it verifies. Every app's
     * seeder and check reads a Demo Tenant this way.
     *
     * @throws InvalidDemoTenant otherwise, with the command that generates it
     */
    public function open(): Reader
    {
        $generate = "Generate it from the repo root:\n    {$this->generateCommand()}";
        if (! is_dir($this->directory)) {
            throw InvalidDemoTenant::because("No Demo Tenant '{$this->name}' at {$this->directory}. {$generate}");
        }
        try {
            $reader = Reader::open($this->directory);
        } catch (InvalidDemoTenant $e) {
            throw InvalidDemoTenant::because($e->summary($this->directory)."\n{$generate}");
        }
        // The manifest first: a directory generated for other parameters needs generating, whatever else is wrong.
        // Not the Archetype's hash: seeders and checks read files that agree with themselves, whatever the bundled
        // Archetype is now (a test may generate from an edited copy). Only extending them needs the same Archetype,
        // and `up` checks that through differencesFrom().
        $differences = $this->parameterDifferences($reader->manifest());
        if ($differences !== []) {
            throw InvalidDemoTenant::because($this->mismatch($differences)."\n{$generate}");
        }
        try {
            $reader->verify();
        } catch (InvalidDemoTenant $e) {
            throw InvalidDemoTenant::because($e->summary($this->directory)."\n{$generate}");
        }

        return $reader;
    }

    /**
     * How the manifest's generation parameters differ from this entry's: Archetype name, random_seed, days, and the
     * anchor date when the entry gives a date.
     *
     * @return list<string>
     */
    private function parameterDifferences(Manifest $manifest): array
    {
        $differences = [];
        if ($manifest->archetypeName() !== $this->archetype) {
            $differences[] = "archetype is {$manifest->archetypeName()}, not {$this->archetype}";
        }
        if ($manifest->randomSeed() !== $this->randomSeed) {
            $differences[] = "random_seed is {$manifest->randomSeed()}, not {$this->randomSeed}";
        }
        if ($manifest->days() !== $this->days) {
            $differences[] = "days is {$manifest->days()}, not {$this->days}";
        }
        if ($this->hasFixedAnchor() && $manifest->anchorDate() !== $this->anchor) {
            $differences[] = "anchor_date is {$manifest->anchorDate()}, not {$this->anchor}";
        }

        return $differences;
    }

    /** @param non-empty-list<string> $differences */
    private function mismatch(array $differences): string
    {
        return "{$this->directory} is not the Demo Tenant the Registry names '{$this->name}': ".implode('; ', $differences).'.';
    }
}
