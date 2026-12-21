<?php

namespace App\Catalog;

use App\Domain\Menu\ModifierGroup;
use App\Domain\Menu\ModifierOption;
use App\Domain\Money\Money;

/**
 * A modifier group as it will be after a CatalogImport, to check the document's item defaults against: its limits,
 * and its options by code.
 *
 * @internal
 */
final readonly class ImportedGroup
{
    /** @param  array<string, array{price: int, takes_quantity: bool, active: bool}>  $options  by code */
    public function __construct(public int $min, public int $max, public array $options) {}

    /** The group as B2 checks a selection with, its active options identified by code. */
    public function domain(bool $required): ModifierGroup
    {
        $options = [];

        foreach ($this->options as $code => $option) {
            if ($option['active']) {
                $options[] = new ModifierOption((string) $code, Money::sen($option['price']), $option['takes_quantity']);
            }
        }

        return new ModifierGroup('group', $this->min, $this->max, $required, $options);
    }
}
