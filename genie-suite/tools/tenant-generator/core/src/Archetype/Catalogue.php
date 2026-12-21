<?php

declare(strict_types=1);

namespace Genie\TenantGenerator\Core\Archetype;

use Genie\TenantGenerator\Core\Resources;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * The menu items an Archetype's menu is drawn from, per category: core/resources/catalogues/{name}.yaml.
 * Prices are major units in the file and sen here, each a multiple of 10 sen.
 */
final class Catalogue
{
    /** @param array<string, list<CatalogueItem>> $categories in the file's order */
    private function __construct(
        private readonly string $name,
        private readonly string $currency,
        private readonly array $categories,
    ) {}

    public static function named(string $name): self
    {
        $path = Resources::path('catalogues', $name);
        if (! is_file($path)) {
            throw new InvalidArchetype("Unknown catalogue '{$name}' (known: ".implode(', ', Resources::names('catalogues')).')');
        }

        return self::fromFile($path);
    }

    public static function fromFile(string $path): self
    {
        $source = basename($path);
        $root = Node::root(self::parse($path, $source), $source)->only(['catalogue', 'currency', 'categories']);
        $name = $root->string('catalogue');
        $currency = $root->string('currency', '/^[A-Z]{3}$/', 'an ISO 4217 code');

        $categories = [];
        $refs = [];
        $node = $root->map('categories');
        foreach ($node->keys() as $category) {
            foreach ($node->listOfMaps($category) as $index => $entry) {
                $entry->only(['name', 'price_min', 'price_max']);
                $item = new CatalogueItem(
                    ref: 'itm-'.self::slug($entry->string('name')),
                    name: $entry->string('name'),
                    priceMin: $entry->money('price_min'),
                    priceMax: $entry->money('price_max'),
                );
                if ($item->priceMin % 10 !== 0 || $item->priceMax % 10 !== 0) {
                    $entry->fail('prices must be multiples of 10 sen');
                }
                if ($item->priceMin > $item->priceMax) {
                    $entry->fail('price_min must not exceed price_max');
                }
                if (isset($refs[$item->ref])) {
                    $entry->fail("'{$item->name}' gives the item_ref {$item->ref}, which another item already has");
                }
                $refs[$item->ref] = true;
                $categories[$category][] = $item;
            }
            if (! isset($categories[$category])) {
                $node->fail('has no items', $category);
            }
        }

        return new self($name, $currency, $categories);
    }

    /** "Kopi O" → "kopi-o": the stable part of an item_ref or category_ref. */
    public static function slug(string $name): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($name)), '-');
    }

    public function name(): string
    {
        return $this->name;
    }

    public function currency(): string
    {
        return $this->currency;
    }

    public function has(string $category): bool
    {
        return isset($this->categories[$category]);
    }

    /** @return list<CatalogueItem> in the file's order */
    public function items(string $category): array
    {
        return $this->categories[$category] ?? throw new InvalidArchetype("Catalogue {$this->name} has no category '{$category}'");
    }

    /** @return list<string> */
    public function categories(): array
    {
        return array_keys($this->categories);
    }

    private static function parse(string $path, string $source): mixed
    {
        try {
            return Yaml::parseFile($path);
        } catch (ParseException $e) {
            throw new InvalidArchetype("{$source}: not valid YAML: {$e->getMessage()}", previous: $e);
        }
    }
}
