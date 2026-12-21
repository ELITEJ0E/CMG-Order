<?php

declare(strict_types=1);

namespace App\Domain\Report;

/**
 * A business day's Z-report (B7): issued once and never changed. The close issues `Z-YYYYMMDD-01`; records that reach
 * the server after it (flagged `after_day_close`) go in a supplementary one, `-02`, `-03`, …, which the server issues
 * itself and which names the first in `supplementary_of`. Each Z counts the records that became final within its range
 * of the outlet's change feed, so every record is in exactly one of the day's Z-reports and they add up.
 * (resources/contracts/reports/z-report.schema.json)
 */
final class ZReport
{
    /** `Z-20261130-01`: the business date and the report's sequence within it. */
    public static function number(string $businessDate, int $sequence): string
    {
        return sprintf('Z-%s-%02d', str_replace('-', '', $businessDate), $sequence);
    }

    /**
     * The document as issued.
     *
     * @param  array{id: string, name: string}  $outlet
     * @param  array{staff_id: string, permission: string}|null  $approval  the manager's approval of the close
     * @param  list<array<string, mixed>>  $checks  the end-of-day checks at the close (EndOfDay); none on a supplementary one
     * @param  array<string, mixed>  $summary  DaySummary of the report's records
     * @return array<string, mixed>
     */
    public static function document(
        string $id,
        string $businessDate,
        int $sequence,
        array $outlet,
        string $issuedAt,
        ?string $closedBy,
        ?array $approval,
        ?string $reason,
        array $checks,
        array $summary,
    ): array {
        return [
            'id' => $id,
            'number' => self::number($businessDate, $sequence),
            'sequence' => $sequence,
            'supplementary_of' => $sequence === 1 ? null : self::number($businessDate, 1),
            'outlet' => $outlet,
            'business_date' => $businessDate,
            'issued_at' => $issuedAt,
            'closed_by' => $closedBy,
            'approval' => $approval,
            'reason' => $reason,
            'checks' => $checks,
            'summary' => $summary,
        ];
    }
}
