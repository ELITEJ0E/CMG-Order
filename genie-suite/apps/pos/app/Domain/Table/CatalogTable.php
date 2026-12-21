<?php

declare(strict_types=1);

namespace App\Domain\Table;

/** A table of the outlet's floor as the catalogue has it now, active or not: what the order reducer checks a seat against. */
final readonly class CatalogTable
{
    public function __construct(
        public string $id,
        public string $name,
        public int $seats,
        public bool $active,
    ) {}
}
