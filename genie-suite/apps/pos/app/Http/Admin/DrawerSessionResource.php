<?php

namespace App\Http\Admin;

use App\Models\DrawerSession;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A drawer session with its movements, as the change feed carries it
 * (resources/contracts/sync/drawer-session.schema.json). Amounts are sen.
 *
 * @mixin DrawerSession
 */
final class DrawerSessionResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @return array{id: string, outlet_id: string, counter_id: string, device_id: string, business_date: string, status: 'open'|'counted', opening_float: int, floats_added: int, cash_sales: int, cash_refunds: int, pickups: int, expected: int, counted: int|null, variance: int|null, variance_reason: string|null, movements: list<array{command_id: string, kind: 'opening_float'|'float_added'|'cash_pickup'|'no_sale'|'count', amount: int, reason: string|null, staff_id: string, approved_by: string|null, occurred_at: string}>, flags: list<array{code: string, detail: array<string, mixed>, command_id: string}>, opened_by: string, opened_at: string, counted_by: string|null, counted_at: string|null, changed_at: string, revision: int}
     */
    public function toArray(Request $request): array
    {
        return $this->document;
    }
}
