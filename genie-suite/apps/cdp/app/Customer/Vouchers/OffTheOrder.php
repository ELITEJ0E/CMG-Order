<?php

namespace App\Customer\Vouchers;

/**
 * What a Voucher takes off an order (Terms::off): in total, and for a discount on menu items or a line-level Voucher,
 * off each line. The lines' amounts always add up to the total, each never more than the line's net. A line-level
 * Voucher also says which units its use took, paid and free, so its next use on the order takes the next set (V14).
 */
final readonly class OffTheOrder
{
    /**
     * @param  int  $total  in sen
     * @param  array<array-key, int>|null  $lines  line ID ⇒ sen, in the order's line order, only the lines something
     *                                             comes off; null when it is off the bill as a whole (or cash, or
     *                                             bonus points), or the lines are not given
     * @param  array<array-key, array{units: int, worth: int}>|null  $took  a line-level Voucher's: line ID ⇒ the units
     *                                                                      its use took of the line, and what they were
     *                                                                      worth in sen (never less than what comes off
     *                                                                      the line), in the order's line order; null for
     *                                                                      any other
     */
    public function __construct(
        public int $total,
        public ?array $lines = null,
        public ?array $took = null,
    ) {}

    public static function nothing(): self
    {
        return new self(0);
    }

    /**
     * `$total` spread over the weights (line ID ⇒ sen) in proportion, by the largest remainder: each gets its share
     * rounded down, then the sen left over go one each to the largest fractions, ties in the weights' order. So the
     * shares add up to `$total` exactly, and none is above its weight while `$total` is at most their sum.
     *
     * @param  array<array-key, int>  $weights
     */
    public static function spread(int $total, array $weights): self
    {
        $sum = array_sum($weights);

        if ($total <= 0 || $sum <= 0) {
            return new self(0, []);
        }

        $shares = [];
        $fractions = [];

        foreach ($weights as $key => $weight) {
            $shares[$key] = intdiv($total * $weight, $sum);
            $fractions[$key] = ($total * $weight) % $sum;
        }

        // The largest fractions first, ties in the weights' order (a stable sort).
        $order = array_keys($fractions);
        $position = array_flip($order);
        usort($order, fn (int|string $a, int|string $b): int => [$fractions[$b], $position[$a]] <=> [$fractions[$a], $position[$b]]);

        foreach (array_slice($order, 0, $total - array_sum($shares)) as $key) {
            $shares[$key]++;
        }

        return new self($total, array_filter($shares, fn (int $share): bool => $share > 0));
    }

    /**
     * The same, at most `$most` sen in total: a smaller total spread again over what each line had.
     */
    public function atMost(?int $most): self
    {
        if ($most === null || $this->total <= max(0, $most)) {
            return $this;
        }

        return $this->lines === null ? new self(max(0, $most)) : new self(max(0, $most), self::spread(max(0, $most), $this->lines)->lines, $this->took);
    }

    /**
     * The lines as the API answers them and a hold keeps them: `[{line_id, discount}]`, or null.
     *
     * @return list<array{line_id: string, discount: int}>|null
     */
    public function linesList(): ?array
    {
        if ($this->lines === null) {
            return null;
        }

        $list = [];

        foreach ($this->lines as $lineId => $discount) {
            // A numeric line ID is an integer key in PHP: it is a string on the wire.
            $list[] = ['line_id' => (string) $lineId, 'discount' => $discount];
        }

        return $list;
    }

    /**
     * The lines as a hold keeps them: `linesList`'s, and for a line-level Voucher every line its use took units of,
     * with the units and their worth (V14), the next use's starting point; or null.
     *
     * @return list<array{line_id: string, discount: int, units?: int, worth?: int}>|null
     */
    public function heldLines(): ?array
    {
        if ($this->took === null) {
            return $this->linesList();
        }

        $list = [];

        foreach (array_keys($this->took + ($this->lines ?? [])) as $lineId) {
            $list[] = [
                'line_id' => (string) $lineId,
                'discount' => $this->lines[$lineId] ?? 0,
                'units' => $this->took[$lineId]['units'] ?? 0,
                'worth' => $this->took[$lineId]['worth'] ?? 0,
            ];
        }

        return $list;
    }
}
