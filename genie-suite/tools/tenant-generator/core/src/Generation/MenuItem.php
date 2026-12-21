<?php

declare(strict_types=1);

namespace Genie\TenantGenerator\Core\Generation;

/** An item on the generated menu: its price in sen, and its Zipf weight (from its popularity rank). */
final readonly class MenuItem
{
    public function __construct(
        public string $ref,
        public string $name,
        public string $categoryRef,
        public string $categoryName,
        public int $price,
        public int $rank,
        public float $weight,
    ) {}

    /** @return array<string, mixed> as a menu_items.jsonl line */
    public function toArray(string $currency): array
    {
        return [
            'item_ref' => $this->ref,
            'name' => $this->name,
            'category' => ['category_ref' => $this->categoryRef, 'name' => $this->categoryName],
            'price' => ['amount' => $this->price, 'currency' => $currency],
            'available_at' => 'all',
        ];
    }
}
