<?php

namespace App\Http\Admin;

use App\Domain\Einvoice\Buyer;
use App\Domain\Order\Commands\ReceiptRequested;
use App\Einvoice\Consolidations;
use App\Einvoice\InvoiceKind;
use App\Einvoice\InvoiceStatus;
use App\Einvoice\TaxInvoices;
use App\Http\Api\ApiProblem;
use App\Http\Api\RespondsWithProblem;
use App\Http\Api\Timestamp;
use App\Models\Outlet;
use App\Models\TaxInvoice;
use App\Orders\OrderHistory;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * The Tenant's e-invoices (B14a, B14c): to follow them to LHDN, retry the stuck, correct a buyer LHDN refused; and to
 * correct a valid one: cancel it within 72 hours of validation, or raise a credit note after, then re-issue the order's
 * invoice. A first invoice comes only from a till's request; general-public and consolidated e-invoices from the
 * POS's own monthly build.
 */
final class TaxInvoiceController
{
    public const DEFAULT_LIMIT = 50;

    public const MAX_LIMIT = 200;

    /** Dates in the filters are Malaysian (every supplier is). */
    private const ZONE = 'Asia/Kuala_Lumpur';

    /**
     * Tax invoices.
     *
     * Newest first (made, then ID); without the buyer. Page on with `cursor`: the answer's `next_cursor`, null on the
     * last page.
     *
     * @response array{tax_invoices: list<array<string, mixed>>, next_cursor: string|null}
     */
    #[RespondsWithProblem(422, 'invalid_cursor', 'The cursor is not one a tax invoices page gave.')]
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            /**
             * Only this outlet's.
             *
             * @format uuid
             */
            'outlet_id' => ['sometimes', 'uuid', Rule::exists('outlets', 'id')->where('tenant_id', app(CurrentTenant::class)->id())],
            /**
             * Only those in these statuses, a comma list.
             *
             * @example invalid,issued
             */
            'status' => ['sometimes', 'string', function (string $attribute, string $value, Closure $fail): void {
                if (array_diff(explode(',', $value), InvoiceStatus::values()) !== []) {
                    $fail('The status must be a comma list of: '.implode(', ', InvoiceStatus::values()).'.');
                }
            }],
            'kind' => ['sometimes', 'string', Rule::in(InvoiceKind::values())],
            /**
             * Only consolidated documents of this month.
             *
             * @example 2026-11
             */
            'period' => ['sometimes', 'date_format:Y-m'],
            /**
             * Only those made on or after this date (Malaysia).
             *
             * @example 2026-12-01
             */
            'from' => ['sometimes', 'date_format:Y-m-d'],
            /**
             * Only those made on or before this date (Malaysia).
             *
             * @example 2026-12-31
             */
            'to' => ['sometimes', 'date_format:Y-m-d'],
            /**
             * Per page.
             *
             * @default 50
             */
            'limit' => ['sometimes', 'integer', 'min:1', 'max:'.self::MAX_LIMIT],
            /** The `next_cursor` of the page before. */
            'cursor' => ['sometimes', 'string', 'max:200'],
        ]);

        $limit = (int) ($data['limit'] ?? self::DEFAULT_LIMIT);
        $after = isset($data['cursor']) ? self::decodeCursor($data['cursor']) : null;

        $invoices = TaxInvoice::query()
            ->when(isset($data['outlet_id']), fn (Builder $query) => $query->where('outlet_id', $data['outlet_id']))
            ->when(isset($data['status']), fn (Builder $query) => $query->whereIn('status', explode(',', $data['status'])))
            ->when(isset($data['kind']), fn (Builder $query) => $query->where('kind', $data['kind']))
            ->when(isset($data['period']), fn (Builder $query) => $query->where('period_start', Consolidations::period($data['period'])[0]))
            ->when(isset($data['from']), fn (Builder $query) => $query->where('created_at', '>=', CarbonImmutable::parse($data['from'], self::ZONE)->startOfDay()->utc()))
            ->when(isset($data['to']), fn (Builder $query) => $query->where('created_at', '<', CarbonImmutable::parse($data['to'], self::ZONE)->startOfDay()->addDay()->utc()))
            ->when($after !== null, fn (Builder $query) => $query->whereRaw('(created_at, id) < (?::timestamptz, ?::uuid)', $after))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit($limit + 1)
            ->get();

        $more = $invoices->count() > $limit;
        $invoices = $invoices->take($limit);
        $last = $invoices->last();

        return new JsonResponse([
            'tax_invoices' => $invoices->map(fn (TaxInvoice $invoice) => (new TaxInvoiceResource($invoice))->resolve($request))->values()->all(),
            'next_cursor' => $more && $last !== null ? self::encodeCursor($last) : null,
        ]);
    }

    /**
     * A tax invoice.
     *
     * With its buyer (personal data) and its steps to LHDN.
     */
    #[RespondsWithProblem(404, 'not_found', 'The Tenant has no tax invoice with the ID.')]
    public function show(string $invoice): TaxInvoiceResource
    {
        return new TaxInvoiceResource($this->find($invoice), detail: true);
    }

    /**
     * Retry a tax invoice.
     *
     * Puts its steps given up (`failed`) or parked back to be taken to LHDN, with a fresh time to give up: after LHDN's
     * outage, or once the supplier's data or credentials are fixed.
     */
    #[RespondsWithProblem(404, 'not_found', 'The Tenant has no tax invoice with the ID.')]
    public function retry(string $invoice, TaxInvoices $invoices): TaxInvoiceResource
    {
        $found = $this->find($invoice);
        $invoices->retry($found->id);

        return new TaxInvoiceResource($found->refresh(), detail: true);
    }

    /**
     * Correct a tax invoice's buyer.
     *
     * Only one `requested` (not yet issued) or `invalid` (LHDN refused it, as for an unknown TIN): the buyer is sent
     * whole. An invalid one is built again under the same number and issue time, back to `issued` and on its way to
     * LHDN; its refund notes not yet sent take the buyer too.
     */
    #[RespondsWithProblem(404, 'not_found', 'The Tenant has no tax invoice with the ID.')]
    #[RespondsWithProblem(409, 'buyer_not_correctable', 'The tax invoice is neither requested nor invalid.')]
    public function updateBuyer(Request $request, string $invoice, TaxInvoices $invoices): TaxInvoiceResource
    {
        $found = $this->find($invoice);

        $data = $request->validate($this->buyerRules());

        if (! in_array($found->status, [InvoiceStatus::Requested, InvoiceStatus::Invalid], true)) {
            throw new ApiProblem(409, 'buyer_not_correctable', 'Only a requested or invalid tax invoice\'s buyer can be corrected.');
        }

        $invoices->correctBuyer($found, Buyer::fromArray($data)->toArray());

        return new TaxInvoiceResource($found->refresh(), detail: true);
    }

    /**
     * Cancel a tax invoice.
     *
     * Asks LHDN to cancel a valid invoice (full, general-public or consolidated) within 72 hours of its validation,
     * with no note against it standing. It stays `valid` until LHDN answers, then `cancelled`: a full invoice's sale
     * goes back to the month's consolidated e-invoice (or to General Public) unless re-issued within 24 hours, and a
     * consolidated invoice's sales into the next build. LHDN refusing leaves it valid, its `problem` `cancel_refused`:
     * raise a credit note instead.
     */
    #[RespondsWithProblem(404, 'not_found', 'The Tenant has no tax invoice with the ID.')]
    #[RespondsWithProblem(409, 'not_cancellable', 'Only a valid invoice can be cancelled; a note cannot.')]
    #[RespondsWithProblem(409, 'cancel_window_passed', 'Validated more than 72 hours ago: raise a credit note instead.')]
    #[RespondsWithProblem(409, 'has_notes', 'A note against the invoice stands.')]
    #[RespondsWithProblem(409, 'cancel_pending', 'A cancellation is already on its way to LHDN.')]
    public function cancel(Request $request, string $invoice, TaxInvoices $invoices): JsonResponse
    {
        $found = $this->find($invoice);
        $data = $request->validate([
            /**
             * Why, as LHDN keeps it with the cancellation.
             *
             * @example Wrong buyer
             */
            'reason' => ['required', 'string', 'min:1', 'max:300'],
        ]);

        $invoices->requestCancel($found, $data['reason']);

        return (new TaxInvoiceResource($found->refresh(), detail: true))->response()->setStatusCode(202);
    }

    /**
     * Raise a credit note.
     *
     * For a valid full or general-public invoice past its 72 hours: a credit note (`CN` series, type 02) for what it
     * still stands for (its units not taken back by its refund notes), on its way to LHDN. The order is then back to
     * the month's consolidated e-invoice unless its invoice is re-issued within 24 hours
     * (`POST outlets/{outlet}/orders/{order}/tax-invoices`). No partial credit note: a price correction is a refund.
     */
    #[RespondsWithProblem(404, 'not_found', 'The Tenant has no tax invoice with the ID.')]
    #[RespondsWithProblem(409, 'not_creditable', 'Only a valid full or general-public invoice takes a credit note.')]
    #[RespondsWithProblem(409, 'has_notes', 'A note against the invoice is not yet valid.')]
    #[RespondsWithProblem(409, 'already_credited', 'A credit note against the invoice stands already.')]
    #[RespondsWithProblem(409, 'nothing_to_credit', 'Every unit of the invoice was refunded.')]
    public function creditNote(Request $request, string $invoice, TaxInvoices $invoices): JsonResponse
    {
        $found = $this->find($invoice);
        $data = $request->validate([
            /**
             * Why, as the Back Office gives it.
             *
             * @example Wrong buyer
             */
            'reason' => ['required', 'string', 'min:1', 'max:300'],
        ]);

        $note = $invoices->creditNote($found, $data['reason']);

        return (new TaxInvoiceResource($note->refresh(), detail: true))->response()->setStatusCode(201);
    }

    /**
     * Re-issue an order's tax invoice.
     *
     * Once the order's invoice was cancelled or credited and none stands: a new full invoice for the order as sold, to
     * this buyer, with a refund note for each of its refunds. Not for a sale in a consolidated e-invoice, and never a
     * first invoice: that comes from the till.
     */
    #[RespondsWithProblem(404, 'not_found', 'The outlet has no order with the ID.')]
    #[RespondsWithProblem(409, 'tax_invoices_not_offered', 'The outlet does not offer tax invoices.')]
    #[RespondsWithProblem(409, 'order_not_sold', 'The order is not sold.')]
    #[RespondsWithProblem(409, 'invoice_exists', 'The order has an invoice that stands.')]
    #[RespondsWithProblem(409, 'already_consolidated', 'The sale is in a consolidated e-invoice.')]
    #[RespondsWithProblem(409, 'nothing_to_reissue', 'The order has no cancelled or credited invoice: a first invoice comes from the till.')]
    public function reissue(Request $request, Outlet $outlet, string $order, OrderHistory $history, TaxInvoices $invoices): JsonResponse
    {
        $found = $history->find($outlet, $order)
            ?? throw new ApiProblem(404, 'not_found', 'There is no such endpoint or resource.');
        $data = $request->validate($this->buyerRules());

        $invoice = $invoices->reissue($found, Buyer::fromArray($data));

        return (new TaxInvoiceResource($invoice->refresh(), detail: true))->response()->setStatusCode(201);
    }

    /**
     * A consolidated document's orders.
     *
     * The sales a consolidated invoice covers, or the refunds a consolidated refund note covers, by order: each with
     * its receipt's number and day, and its total (sen, tax included); `released_at` once its invoice was cancelled.
     * Page on with `cursor`: the answer's `next_cursor`, null on the last page.
     *
     * @response array{orders: list<array{order_id: string, refund_id: string|null, display_number: string, business_date: string|null, total: int, released_at: string|null}>, next_cursor: string|null}
     */
    #[RespondsWithProblem(404, 'not_found', 'The Tenant has no tax invoice with the ID.')]
    #[RespondsWithProblem(409, 'not_consolidated', 'The tax invoice is not a consolidated one.')]
    #[RespondsWithProblem(422, 'invalid_cursor', 'The cursor is not one an orders page gave.')]
    public function orders(Request $request, string $invoice): JsonResponse
    {
        $found = $this->find($invoice);
        if (! $found->kind->isConsolidated()) {
            throw new ApiProblem(409, 'not_consolidated', 'Only a consolidated invoice or refund note covers orders.');
        }
        $data = $request->validate([
            /**
             * Per page.
             *
             * @default 50
             */
            'limit' => ['sometimes', 'integer', 'min:1', 'max:'.self::MAX_LIMIT],
            /** The `next_cursor` of the page before. */
            'cursor' => ['sometimes', 'string', 'max:200'],
        ]);
        $limit = (int) ($data['limit'] ?? self::DEFAULT_LIMIT);
        $after = isset($data['cursor']) ? self::decodeOrdersCursor($data['cursor']) : null;
        $refunds = $found->kind === InvoiceKind::ConsolidatedRefundNote;

        $rows = DB::table($refunds ? 'consolidated_refunds as covered' : 'consolidated_orders as covered')
            ->join('orders', fn ($join) => $join->on('orders.tenant_id', '=', 'covered.tenant_id')->on('orders.id', '=', 'covered.order_id'))
            ->when($refunds, fn ($query) => $query->join('refunds', fn ($join) => $join->on('refunds.order_id', '=', 'covered.order_id')->on('refunds.id', '=', 'covered.refund_id')))
            ->where('covered.tax_invoice_id', $found->id)
            ->when($after !== null, fn ($query) => $refunds
                ? $query->whereRaw('(covered.order_id, covered.refund_id) > (?::uuid, ?::uuid)', $after)
                : $query->where('covered.order_id', '>', $after[0]))
            ->orderBy('covered.order_id')
            ->when($refunds, fn ($query) => $query->orderBy('covered.refund_id'))
            ->limit($limit + 1)
            ->get([
                'covered.order_id',
                $refunds ? 'covered.refund_id' : DB::raw('null as refund_id'),
                'orders.display_number',
                'orders.business_date',
                $refunds ? 'refunds.total' : 'orders.total',
                'covered.released_at',
            ]);

        $more = $rows->count() > $limit;
        $rows = $rows->take($limit);
        $last = $rows->last();

        return new JsonResponse([
            'orders' => $rows->map(fn (object $row) => [
                'order_id' => $row->order_id,
                'refund_id' => $row->refund_id,
                'display_number' => $row->display_number,
                'business_date' => $row->business_date,
                'total' => (int) $row->total,
                'released_at' => $row->released_at === null ? null : Timestamp::format(CarbonImmutable::parse($row->released_at)),
            ])->values()->all(),
            'next_cursor' => $more && $last !== null ? rtrim(strtr(base64_encode(json_encode([$last->order_id, $last->refund_id ?? $last->order_id], JSON_THROW_ON_ERROR)), '+/', '-_'), '=') : null,
        ]);
    }

    /** @return array<string, mixed> a buyer's rules, as the till's TaxInvoiceRequested takes it */
    private function buyerRules(): array
    {
        return [
            /** @example Syarikat Maju Jaya Sdn. Bhd. */
            'name' => ['required', 'string', 'max:300'],
            /** @example C2584563200 */
            'tin' => EinvoiceRules::tin(),
            'id_type' => EinvoiceRules::idType(),
            /** @example 201801012345 */
            'id_value' => ['required', 'string', 'max:30'],
            'sst_no' => ['present', 'nullable', 'string', 'max:35'],
            'email' => ['present', 'nullable', 'string', 'max:254', 'regex:'.ReceiptRequested::EMAIL],
            /** @example +60123456789 */
            'phone' => EinvoiceRules::phone(),
            ...EinvoiceRules::address('address'),
        ];
    }

    private function find(string $id): TaxInvoice
    {
        return (Str::isUuid($id) ? TaxInvoice::query()->find($id) : null)
            ?? throw new ApiProblem(404, 'not_found', 'There is no such endpoint or resource.');
    }

    private static function encodeCursor(TaxInvoice $invoice): string
    {
        $key = json_encode([$invoice->created_at->utc()->format('Y-m-d\TH:i:s.u\Z'), $invoice->id], JSON_THROW_ON_ERROR);

        return rtrim(strtr(base64_encode($key), '+/', '-_'), '=');
    }

    /**
     * @return array{0: string, 1: string}
     *
     * @throws ApiProblem 422 `invalid_cursor`
     */
    private static function decodeCursor(string $cursor): array
    {
        $key = json_decode((string) base64_decode(strtr($cursor, '-_', '+/'), true), true);

        if (! is_array($key) || count($key) !== 2 || ! is_string($key[0] ?? null) || ! is_string($key[1] ?? null)
            || preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{6}Z$/', $key[0]) !== 1
            || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $key[1]) !== 1) {
            throw new ApiProblem(422, 'invalid_cursor', 'The cursor is not one a tax invoices page gave.');
        }

        return [$key[0], $key[1]];
    }

    /**
     * @return array{0: string, 1: string} the last order's ID and refund's (or the order's again)
     *
     * @throws ApiProblem 422 `invalid_cursor`
     */
    private static function decodeOrdersCursor(string $cursor): array
    {
        $key = json_decode((string) base64_decode(strtr($cursor, '-_', '+/'), true), true);

        if (! is_array($key) || count($key) !== 2 || ! is_string($key[0] ?? null) || ! is_string($key[1] ?? null) || ! Str::isUuid($key[0]) || ! Str::isUuid($key[1])) {
            throw new ApiProblem(422, 'invalid_cursor', 'The cursor is not one an orders page gave.');
        }

        return [$key[0], $key[1]];
    }
}
