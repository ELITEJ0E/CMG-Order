<?php

declare(strict_types=1);

namespace App\Domain\Einvoice;

use App\Domain\Money\Money;

/**
 * How a consolidated e-invoice or consolidated refund note lays out its receipts (B14c) [LHDN: check 15, 16]: one line
 * per counter per day (the day the counter's numbering ran, `orders.business_date`), in number order, its receipts as
 * runs of consecutive numbers: "Receipts 2026-11-03: T1-0001–T1-0041, T1-0043–T1-0312" (a gap where a sale is not in
 * the document: a full invoice, a cancelled order). A description passing 300 characters is cut into further lines on
 * a run's boundary. The same receipt twice (two refunds of one order) is one number with both amounts. Each line's
 * figures are its receipts' sums to the sen.
 */
final class Consolidation
{
    public const int MAX_DESCRIPTION = 300;

    public const string SALES = 'Receipts';

    public const string REFUNDS = 'Refunds of receipts';

    /**
     * @param  list<ConsolidatedEntry>  $entries
     * @return list<ConsolidatedLine>
     */
    public static function lines(array $entries, string $label): array
    {
        /** @var array<string, array<string, array<int, list<ConsolidatedEntry>>>> $byDay date → counter → number → entries */
        $byDay = [];
        foreach ($entries as $entry) {
            $byDay[$entry->businessDate][$entry->counterId][$entry->number][] = $entry;
        }
        ksort($byDay, SORT_STRING);

        $lines = [];
        foreach ($byDay as $date => $counters) {
            // Counters by their first receipt's number as shown (T1 before T2), then by ID.
            uksort($counters, function (string $a, string $b) use ($counters): int {
                $first = fn (string $counter) => self::firstDisplay($counters[$counter]);

                return [$first($a), $a] <=> [$first($b), $b];
            });
            foreach ($counters as $numbers) {
                ksort($numbers, SORT_NUMERIC);
                $prefix = "{$label} {$date}: ";
                $chunk = [];
                $text = '';
                foreach (self::runs($numbers) as $run) {
                    $runText = self::runText($numbers, $run);
                    $candidate = $text === '' ? $runText : "{$text}, {$runText}";
                    if ($chunk !== [] && mb_strlen($prefix.$candidate) > self::MAX_DESCRIPTION) {
                        $lines[] = self::line((string) $date, $prefix.$text, $numbers, $chunk);
                        $chunk = [];
                        $candidate = $runText;
                    }
                    $chunk[] = $run;
                    $text = $candidate;
                }
                if ($chunk !== []) {
                    $lines[] = self::line((string) $date, $prefix.$text, $numbers, $chunk);
                }
            }
        }

        return $lines;
    }

    /**
     * The runs of consecutive numbers, each its first and last.
     *
     * @param  array<int, list<ConsolidatedEntry>>  $numbers  sorted by number
     * @return list<array{0: int, 1: int}>
     */
    private static function runs(array $numbers): array
    {
        $runs = [];
        foreach (array_keys($numbers) as $number) {
            $last = array_key_last($runs);
            if ($last !== null && $runs[$last][1] === $number - 1) {
                $runs[$last][1] = $number;
            } else {
                $runs[] = [$number, $number];
            }
        }

        return $runs;
    }

    /**
     * @param  array<int, list<ConsolidatedEntry>>  $numbers
     * @param  array{0: int, 1: int}  $run
     */
    private static function runText(array $numbers, array $run): string
    {
        $first = $numbers[$run[0]][0]->displayNumber;

        return $run[0] === $run[1] ? $first : $first.'–'.$numbers[$run[1]][0]->displayNumber;
    }

    /**
     * @param  array<int, list<ConsolidatedEntry>>  $numbers
     * @param  list<array{0: int, 1: int}>  $runs
     */
    private static function line(string $date, string $description, array $numbers, array $runs): ConsolidatedLine
    {
        $entries = [];
        foreach ($runs as [$from, $to]) {
            for ($number = $from; $number <= $to; $number++) {
                array_push($entries, ...$numbers[$number]);
            }
        }
        $sum = fn (string $field) => Money::sum(array_map(fn (ConsolidatedEntry $entry) => $entry->{$field}, $entries));
        $base = fn (bool $taxed) => Money::sum(array_map(
            fn (ConsolidatedEntry $entry) => $entry->net->add($entry->serviceCharge),
            array_values(array_filter($entries, fn (ConsolidatedEntry $entry) => ! $entry->tax->isZero() === $taxed)),
        ));

        return new ConsolidatedLine(
            businessDate: $date,
            description: $description,
            gross: $sum('gross'),
            discount: $sum('discount'),
            net: $sum('net'),
            serviceCharge: $sum('serviceCharge'),
            tax: $sum('tax'),
            taxable: $base(true),
            untaxed: $base(false),
        );
    }

    /** @param  array<int, list<ConsolidatedEntry>>  $numbers */
    private static function firstDisplay(array $numbers): string
    {
        return $numbers[min(array_keys($numbers))][0]->displayNumber;
    }
}
