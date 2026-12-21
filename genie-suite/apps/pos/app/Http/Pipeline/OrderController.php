<?php

namespace App\Http\Pipeline;

use App\Http\Api\RespondsWithProblem;
use App\Models\Outlet;
use App\Pipeline\PipelineReads;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class OrderController
{
    /**
     * An outlet's orders.
     *
     * The outlet's sold and voided orders written after the cursor, oldest write first: resources/contracts/pipeline/
     * order.schema.json. Without a cursor, from the outlet's first. An order comes again whenever it is written again
     * (a refund, a payment paid back, a member linked, a kitchen move), at a higher `order_version`: keep the highest.
     * Open, held, cancelled and merged-away orders are never served. Store the answer's `cursor` and send it next time,
     * even when the page is empty; read on while `has_more`.
     *
     * @response array{orders: list<array{pos_order_id: string, order_version: int, outlet_id: string, business_date: string, placed_at: string, completed_at: string|null, voided_at: string|null, captured_offline: bool, channel: string, order_type: string, lines: list<array{line_id: string, item_id: string, category_id: string, qty: int, unit_price: int, promotion_discount: int, net: int}>, totals: array{gross: int, promotion_discount: int, service_charge: int, tax: int, collected: int, currency: string}, payments: list<array{method: string, provider: string|null, amount: int}>}>, cursor: string, has_more: bool}
     */
    #[RespondsWithProblem(404, 'not_found', 'The Tenant has no outlet with the ID.')]
    #[RespondsWithProblem(409, 'cursor_ahead', 'The cursor is past the outlet\'s last change, as after a restore of the POS: read the outlet again without a cursor.')]
    #[RespondsWithProblem(422, 'invalid_cursor', 'The cursor is not one this read gave: another resource\'s, another outlet\'s, or malformed.')]
    public function index(Request $request, Outlet $outlet, PipelineReads $reads): JsonResponse
    {
        $data = $request->validate([
            /** The `cursor` of the outlet's last page; none to start from its first order. */
            'cursor' => ['sometimes', 'string', 'max:200'],
            /**
             * Orders per page.
             *
             * @default 100
             */
            'limit' => ['sometimes', 'integer', 'min:1', 'max:'.PipelineReads::MAX_LIMIT],
        ]);

        return new JsonResponse($reads->orders($outlet, $data['cursor'] ?? null, (int) ($data['limit'] ?? PipelineReads::DEFAULT_LIMIT))->toArray('orders'));
    }
}
