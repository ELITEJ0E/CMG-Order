<?php

namespace App\Http\Reports;

use App\Models\ZReport;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A Z-report as issued (resources/contracts/reports/z-report.schema.json): never changed after. Both APIs answer it.
 *
 * @mixin ZReport
 */
final class ZReportResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @return array{id: string, number: string, sequence: int, supplementary_of: string|null, outlet: array{id: string, name: string}, business_date: string, issued_at: string, closed_by: string|null, approval: array{staff_id: string, permission: string}|null, reason: string|null, checks: list<array<string, mixed>>, summary: array<string, mixed>}
     */
    public function toArray(Request $request): array
    {
        return $this->document;
    }
}
