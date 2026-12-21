<?php

declare(strict_types=1);

namespace App\Domain\Menu;

/**
 * A modifier group as an item offers it: how many choices it takes (min and max, counting quantities) and whether
 * the item requires it. The item's link can make an optional group required, so a required group with min 0 still
 * needs one choice.
 */
final readonly class ModifierGroup
{
    /** @var array<string, ModifierOption> */
    public array $options;

    /** @param  list<ModifierOption>  $options */
    public function __construct(
        public string $id,
        public int $min,
        public int $max,
        public bool $required,
        array $options,
    ) {
        if ($min < 0 || $max < 1 || $min > $max) {
            throw InvalidModifierGroup::limits($id, $min, $max);
        }

        $byId = [];
        foreach ($options as $option) {
            $byId[$option->id] = $option;
        }
        $this->options = $byId;
    }

    /** The fewest choices the group takes: its min, or one when the item requires it. */
    public function minimum(): int
    {
        return max($this->min, $this->required ? 1 : 0);
    }

    public function option(string $id): ?ModifierOption
    {
        return $this->options[$id] ?? null;
    }
}
