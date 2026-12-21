<?php

declare(strict_types=1);

namespace Genie\TenantGenerator\Core\Archetype;

/** One dish or drink a menu can offer, with the band its price is drawn from (in sen). */
final readonly class CatalogueItem
{
    public function __construct(
        public string $ref,
        public string $name,
        public int $priceMin,
        public int $priceMax,
    ) {}
}
