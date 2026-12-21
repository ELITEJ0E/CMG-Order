<?php

declare(strict_types=1);

namespace Genie\TenantGenerator\Core\Check;

/**
 * Expected order counts per hourly cell against what an app holds (HourlyOrderCounts::compare). A cell missing on
 * either side counts as 0. It passes only with no mismatch and at least one expected order, so an empty mart against an
 * empty expectation never passes.
 */
final readonly class Comparison
{
    /**
     * @param  int  $cells  the cells compared: every key expected or found
     * @param  list<array{0: string, 1: int, 2: int}>  $mismatches  [key, expected, actual], in natural key order
     */
    public function __construct(
        public int $cells,
        public int $expectedTotal,
        public int $actualTotal,
        public array $mismatches,
    ) {}

    public function passed(): bool
    {
        return $this->mismatches === [] && $this->expectedTotal > 0;
    }

    /** One line: the cells, both totals and the mismatches. */
    public function summary(): string
    {
        $mismatches = count($this->mismatches);

        return sprintf(
            '%d cells, %d orders expected, %d found, %d %s',
            $this->cells, $this->expectedTotal, $this->actualTotal, $mismatches, $mismatches === 1 ? 'mismatch' : 'mismatches',
        );
    }

    /**
     * What a check prints for this comparison: "$what: summary()", then the first $limit mismatches indented, then how
     * many more there are.
     *
     * @return list<string>
     */
    public function report(string $what, int $limit = 20): array
    {
        $more = count($this->mismatches) - $limit;

        return [
            "{$what}: {$this->summary()}",
            ...array_map(static fn (string $line): string => "  {$line}", $this->mismatchLines($limit)),
            ...($more > 0 ? ["  (and {$more} more)"] : []),
        ];
    }

    /**
     * The first $limit mismatches, one line each: `date hour outlet expected actual`.
     *
     * @return list<string>
     */
    public function mismatchLines(int $limit = 20): array
    {
        return array_map(static function (array $mismatch): string {
            [$key, $expected, $actual] = $mismatch;
            $cell = HourlyOrderCounts::parts($key);

            return sprintf('%s %02d %s expected %d actual %d', $cell['business_date'], $cell['hour'], $cell['outlet_id'], $expected, $actual);
        }, array_slice($this->mismatches, 0, $limit));
    }
}
