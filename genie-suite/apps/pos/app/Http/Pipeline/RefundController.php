<?php

namespace App\Http\Pipeline;

use App\Http\Api\RespondsWithProblem;
use App\Models\Outlet;
use App\Pipeline\PipelineReads;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class RefundController
{
    /**
     * An outlet's refunds.
     *
     * The outlet's refunds of order lines made after the cursor, oldest first: resources/contracts/pipeline/
     * refund.schema.json. Each is filed under the business day it was made on, not the sale's, and never changes. A
     * payment paid back (an overpayment, a split part) is not a refund here: it shows in its order's `payments` and
     * `collected`. Store the answer's `cursor` and send it next time, even when the page is empty; read on while
     * `has_more`.
     *
     * @response array{refunds: list<array{pos_order_id: string, refund_id: string, outlet_id: string, business_date: string, refunded_at: string, lines: list<array{line_id: string, qty: int, amount: int}>, refund_total: int, net: int, payments: list<array{method: string, amount: int}>}>, cursor: string, has_more: bool}
     */
    #[RespondsWithProblem(404, 'not_found', 'The Tenant has no outlet with the ID.')]
    #[RespondsWithProblem(409, 'cursor_ahead', 'The cursor is past the outlet\'s last change, as after a restore of the POS: read the outlet again without a cursor.')]
    #[RespondsWithProblem(422, 'invalid_cursor', 'The cursor is not one this read gave: another resource\'s, another outlet\'s, or malformed.')]
    public function index(Request $request, Outlet $outlet, PipelineReads $reads): JsonResponse
    {
        $data = $request->validate([
            /** The `cursor` of the outlet's last page; none to start from its first refund. */
            'cursor' => ['sometimes', 'string', 'max:200'],
            /**
             * Refunds per page.
             *
             * @default 100
             */
            'limit' => ['sometimes', 'integer', 'min:1', 'max:'.PipelineReads::MAX_LIMIT],
        ]);

        return new JsonResponse($reads->refunds($outlet, $data['cursor'] ?? null, (int) ($data['limit'] ?? PipelineReads::DEFAULT_LIMIT))->toArray('refunds'));
    }
}
