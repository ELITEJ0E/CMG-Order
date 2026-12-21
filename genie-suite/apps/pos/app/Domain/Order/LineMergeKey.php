<?php

declare(strict_types=1);

namespace App\Domain\Order;

use App\Domain\Menu\ModifierSelection;

/**
 * What makes two lines the same line: the item, its unit price, its options and their quantities (in any order),
 * the note (trimmed, any case), the takeaway flag and the discount pinned to it. Only unsent lines have a key: a sent
 * line belongs to its kitchen round and a voided one is history. An order stops merging altogether once a split or a
 * payment has started, since checks and payments point at lines; that is the order's rule, not the line's.
 */
final readonly class LineMergeKey
{
    private function __construct(public string $value) {}

    public static function of(Line $line): ?self
    {
        if ($line->status !== LineStatus::Unsent) {
            return null;
        }

        $options = [];
        foreach ((new ModifierSelection($line->options))->quantities() as $groupId => $chosen) {
            foreach ($chosen as $optionId => $quantity) {
                $options[] = [(string) $groupId, (string) $optionId, $quantity];
            }
        }
        // A total order by byte (strcmp), not PHP's loose comparison: "10", "9" and "1a" would sort differently by
        // their arrival order, so the same options could give two keys. pos_rules sorts its own way; only equality matters.
        usort($options, fn (array $a, array $b): int => strcmp($a[0], $b[0]) ?: strcmp($a[1], $b[1]) ?: $a[2] <=> $b[2]);

        return new self(json_encode([
            $line->itemId,
            $line->unitPrice->sen,
            $options,
            // ASCII letters only (strtolower is locale-independent from PHP 8.2), as pos_rules: Unicode case tables
            // differ between PHP and Dart, and two lines must merge on the tablet exactly when they do here.
            strtolower(trim($line->note)),
            $line->takeaway,
            $line->discountId,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }
}
