<?php

namespace App\Http\Terminal;

use App\Devices\CurrentDevice;
use App\Http\Api\ApiProblem;
use App\Http\Api\RespondsWithProblem;
use App\Models\Outlet;
use App\Orders\OrderHistory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The outlet's order history (B8), online: the device keeps the current day's orders from the change feed; these
 * reads are for everything older, and for an order's ledger.
 */
final class OrderController
{
    /**
     * Order history.
     *
     * The device's outlet's orders, newest first (opened, then ID). Page on with `cursor`: the answer's `next_cursor`,
     * null on the last page. Each order lists its unvoided items, its tenders (in payment order) and how many flags it
     * has.
     *
     * @response array{orders: list<array{id: string, number: int, display_number: string, type: string, status: string, business_date: string, counter_id: string, table_name: string|null, opened_at: string, closed_at: string|null, total: int, paid: int, refunded: int, tenders: list<string>, items: list<array{name: string, quantity: int}>, flags: int}>, next_cursor: string|null}
     */
    #[RespondsWithProblem(422, 'invalid_cursor', 'The cursor is not one an order history page gave.')]
    public function index(Request $request, CurrentDevice $device, OrderHistory $history): JsonResponse
    {
        $data = $request->validate([
            /**
             * Only orders opened on this business day.
             *
             * @example 2026-12-10
             */
            'business_date' => ['sometimes', 'date_format:Y-m-d'],
            /**
             * Only orders opened on this calendar date, in the outlet's time zone.
             *
             * @example 2026-12-10
             */
            'date' => ['sometimes', 'date_format:Y-m-d'],
            /**
             * Only orders of these statuses, a comma list (`completed`, `partially_refunded`, `refunded`, `voided`,
             * `cancelled`, `merged`, `open`, `held`).
             *
             * @example partially_refunded,refunded
             */
            'status' => ['sometimes', 'string', OrderHistory::statusRule(...)],
            /** Only orders with a payment of this tender. */
            'tender' => ['sometimes', 'string', Rule::in(OrderHistory::tenders())],
            /**
             * Only orders of this counter of the outlet.
             *
             * @format uuid
             */
            'counter' => ['sometimes', 'uuid', Rule::exists('counters', 'id')->where('outlet_id', $device->get()->outlet_id)],
            /** A search: the display number or an item's name contains it, case ignored. */
            'q' => ['sometimes', 'string', 'max:50'],
            /**
             * Orders per page.
             *
             * @default 50
             */
            'limit' => ['sometimes', 'integer', 'min:1', 'max:'.OrderHistory::MAX_LIMIT],
            /** The `next_cursor` of the page before. */
            'cursor' => ['sometimes', 'string', 'max:200'],
        ]);

        return new JsonResponse($history->page($this->outlet($device), $data));
    }

    /**
     * An order and its ledger.
     *
     * The order's document (resources/contracts/sync/order.schema.json) and its ledger: every command applied to it,
     * in the order applied, with who sent it, the approver, the reason, and the flags it raised. A merged-away order's
     * ledger ends with the merge (`OrdersMerged`, its target's command). And its tax invoices and refund notes (B14a;
     * resources/contracts/sync/tax-invoice.schema.json), never the buyer.
     *
     * @response array{order: array<string, mixed>, ledger: list<array{command_id: string, type: string, revision: int|null, occurred_at: string|null, received_at: string, device_id: string, staff_id: string|null, approval: array{staff_id: string, permission: string}|null, reason: string|null, payload: array<string, mixed>, flags: list<array{code: string, detail: array<string, mixed>}>}>, tax_invoices: list<array{id: string, order_id: string, kind: 'invoice'|'refund_note'|'credit_note', refund_id: string|null, number: string|null, status: string, total: int, issued_at: string|null, validated_at: string|null, validation_url: string|null, view_url: string|null, problem: array{code: string, errors: list<array{code: string|null, target: string|null}>}|null}>}
     */
    #[RespondsWithProblem(404, 'not_found', 'The outlet has no order with the ID.')]
    public function show(CurrentDevice $device, string $order, OrderHistory $history): JsonResponse
    {
        $found = $history->find($this->outlet($device), $order)
            ?? throw new ApiProblem(404, 'not_found', 'There is no such endpoint or resource.');

        return new JsonResponse($history->detail($found));
    }

    private function outlet(CurrentDevice $device): Outlet
    {
        return Outlet::query()->findOrFail($device->get()->outlet_id);
    }
}
