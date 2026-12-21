<?php

declare(strict_types=1);

namespace Genie\TenantGenerator\Core\Archetype;

use Genie\TenantGenerator\Core\Resources;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/** The trading areas Outlets are placed in: core/resources/areas/{name}.yaml. Each Outlet takes a different one. */
final class Areas
{
    /** @param list<Area> $areas */
    private function __construct(
        private readonly string $name,
        private readonly array $areas,
    ) {}

    public static function named(string $name): self
    {
        $path = Resources::path('areas', $name);
        if (! is_file($path)) {
            throw new InvalidArchetype("Unknown areas '{$name}' (known: ".implode(', ', Resources::names('areas')).')');
        }

        $source = basename($path);
        try {
            $data = Yaml::parseFile($path);
        } catch (ParseException $e) {
            throw new InvalidArchetype("{$source}: not valid YAML: {$e->getMessage()}", previous: $e);
        }

        $root = Node::root($data, $source)->only(['areas', 'country', 'list']);
        $country = $root->string('country', '/^[A-Z]{2}$/', 'an ISO 3166 alpha-2 code');
        $areas = [];
        $codes = [];
        foreach ($root->listOfMaps('list') as $entry) {
            $entry->only(['name', 'code', 'city', 'state', 'postcode']);
            $area = new Area(
                name: $entry->string('name'),
                code: $entry->string('code', '/^[A-Z]{3}$/', 'three capital letters'),
                city: $entry->string('city'),
                state: $entry->string('state'),
                postcode: $entry->string('postcode', '/^\d{5}$/', 'five digits, quoted'),
                country: $country,
            );
            if (isset($codes[$area->code])) {
                $entry->fail("code {$area->code} is used twice");
            }
            $codes[$area->code] = true;
            $areas[] = $area;
        }

        return new self($root->string('areas'), $areas);
    }

    public function name(): string
    {
        return $this->name;
    }

    /** @return list<Area> in the file's order */
    public function all(): array
    {
        return $this->areas;
    }

    public function count(): int
    {
        return count($this->areas);
    }
}
