<?php

namespace App\Http\Admin;

use App\Models\BusinessDay;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A business day as the change feed carries it (resources/contracts/sync/business-day.schema.json).
 *
 * @mixin BusinessDay
 */
final class BusinessDayResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @return array{id: string, outlet_id: string, business_date: string, status: 'open'|'closed', opened_by: string, opened_at: string, closed_by: string|null, closed_at: string|null, flags: list<array{code: string, detail: array<string, mixed>, command_id: string}>, changed_at: string, revision: int}
     */
    public function toArray(Request $request): array
    {
        return $this->document;
    }
}
