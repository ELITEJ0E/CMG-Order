<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Business;
use App\Models\CdpEvent;
use App\Models\Order;
use App\Orders\CancelOrder;
use App\Orders\OrderChanged;
use App\Orders\RefundNotConfirmed;
use App\Orders\RefundOrder;
use App\Orders\RefundRecorded;
use App\Orders\RefundShares;
use App\Orders\VoidOrder;
use App\Support\Sen;
use Carbon\CarbonImmutable;
use Genie\Shared\Enums\CdpEventStatus;
use Genie\Shared\Enums\OrderStatus;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Orders: the CURRENT business's mini program orders, and one order with where
 * its CDP events stand, and staff's actions on it: cancel an unpaid one, void a
 * paid one, refund a paid one in full or in part (App\Orders). The API stores
 * orders and sends their events; the portal reads them here, and records what
 * staff do in the same tables.
 */
class OrderController extends Controller
{
    private const PER_PAGE = 25;

    /** The list's dates by default: the last 7 days, today included. */
    private const DEFAULT_DAYS = 7;

    /** Why staff cancel or void an order: required, kept with it (`close_reason`). */
    private const REASON = ['required', 'string', 'min:3', 'max:255'];

    private function current(Request $request): Business
    {
        /** @var Business|null $business */
        $business = $request->attributes->get('current_business');
        abort_if($business === null, 404, 'No business selected. Create one first.');

        return $business;
    }

    /**
     * The business's orders, newest first, 25 a page. Filters (a GET form):
     * `from`/`to` (Malaysia dates, inclusive), `status` (a state of
     * Order::states()), `store` and `number` (the one order; the dates are then
     * ignored).
     */
    public function index(Request $request): View
    {
        $business = $this->current($request);
        $filters = $this->filters($request, $business);

        $orders = $business->orders()
            ->with('store')
            ->when($filters['number'] !== null,
                fn ($q) => $q->where('number', $filters['number']),
                fn ($q) => $q->where('placed_at', '>=', $this->startOf($filters['from']))
                    ->where('placed_at', '<', $this->startOf($filters['to'])->addDay()))
            ->when($filters['status'] !== '', fn ($q) => $q->inState($filters['status']))
            ->when($filters['store'] !== null, fn ($q) => $q->where('store_id', $filters['store']))
            ->orderByDesc('placed_at')
            ->orderByDesc('id')
            ->simplePaginate(self::PER_PAGE)
            ->appends($this->query($filters));

        return view('orders.index', [
            'business' => $business,
            'orders' => $orders,
            'filters' => $filters,
            'query' => $this->query($filters),
            'states' => Order::states(),
            'stores' => $business->stores()->withTrashed()->orderBy('name')->get(['id', 'name', 'code', 'deleted_at']),
        ]);
    }

    /** One of the business's orders, by its number; another business's is a 404. */
    public function show(Request $request, int $number): View
    {
        $business = $this->current($request);
        $order = $business->orders()->where('number', $number)
            ->with(['store', 'lines.refundLines', 'cdpEvents', 'closedBy', 'refunds.lines', 'refunds.refundedBy'])
            ->firstOrFail();

        return view('orders.show', [
            'business' => $business,
            'order' => $order,
            'cdp' => $this->cdp($order, $business->currency),
            // Units left of each line, for the Refund card.
            'left' => RefundShares::left($order),
            // The Refund form's ID: new each time the page is drawn, so a form posted twice records one refund.
            'refundId' => (string) Str::uuid(),
            // Back to the list as it was: the filters came along in the row's link.
            'back' => route('portal.orders.index', $this->query($this->filters($request, $business))),
        ]);
    }

    /** Cancels a placed order the customer never paid; no CDP event. */
    public function cancel(Request $request, int $number, CancelOrder $cancel): RedirectResponse
    {
        $order = $this->current($request)->orders()->where('number', $number)->firstOrFail();
        $data = $request->validateWithBag('cancel', ['reason' => self::REASON]);

        try {
            $cancel->handle($order, $request->user(), $data['reason']);
        } catch (OrderChanged $changed) {
            return $this->backToOrder($request, $order)->withErrors(['order' => $changed->getMessage()]);
        }

        return $this->backToOrder($request, $order)->with('status', "Order #{$order->number} cancelled.");
    }

    /** Voids a paid order, recording its OrderVoided for the CDP when it was reported. */
    public function void(Request $request, int $number, VoidOrder $void): RedirectResponse
    {
        $order = $this->current($request)->orders()->where('number', $number)->firstOrFail();
        $data = $request->validateWithBag('void', ['reason' => self::REASON, 'confirm' => ['accepted']], [
            'confirm.accepted' => 'Tick the box to confirm.',
        ]);

        try {
            $void->handle($order, $request->user(), $data['reason']);
        } catch (OrderChanged $changed) {
            return $this->backToOrder($request, $order)->withErrors(['order' => $changed->getMessage()]);
        }

        return $this->backToOrder($request, $order)->with('status', "Order #{$order->number} voided.");
    }

    /**
     * Records a refund staff gave back by hand: by items (`lines`, order line ID
     * => units; `items_amount`, the sum in sen the page worked out, which staff
     * confirmed) or by an amount (`amount`, in RM). The server works the amount
     * out again (App\Orders\RefundShares) and records it only as confirmed.
     */
    public function refund(Request $request, int $number, RefundOrder $refund): RedirectResponse
    {
        $business = $this->current($request);
        $order = $business->orders()->where('number', $number)->with('lines')->firstOrFail();
        if (! $order->canRefund()) {
            return $this->backToOrder($request, $order)->withErrors(['order' => $order->status === OrderStatus::Paid
                ? "This order can't be refunded." : OrderChanged::now($order)->getMessage()]);
        }

        $data = $request->validateWithBag('refund', [
            'refund_id' => ['required', 'uuid'],
            'mode' => ['required', 'in:items,amount'],
            'lines' => ['exclude_unless:mode,items', 'array:'.$order->lines->pluck('id')->implode(',')],
            'lines.*' => ['exclude_unless:mode,items', 'integer', 'min:0'],
            'items_amount' => ['exclude_unless:mode,items', 'nullable', 'integer', 'min:0'],
            'amount' => ['exclude_unless:mode,amount', 'required', 'regex:/^\d{1,7}(\.\d{1,2})?$/'],
            'reason' => self::REASON,
            'confirm' => ['accepted'],
        ], [
            'lines.array' => "Choose from this order's items.",
            'lines.*.integer' => 'Enter a number of units.',
            'lines.*.min' => 'Enter a number of units.',
            'amount.required' => 'Enter the amount you gave back.',
            'amount.regex' => 'Enter an amount in RM, such as 12.50.',
            'confirm.accepted' => 'Tick the box to confirm.',
        ]);

        if ($data['mode'] === 'items') {
            $lines = array_filter(array_map('intval', $data['lines'] ?? []), fn (int $qty) => $qty > 0);
            if ($lines === []) {
                return $this->backToOrder($request, $order)->withInput()
                    ->withErrors(['lines' => 'Choose at least one item to refund.'], 'refund');
            }
            $amount = isset($data['items_amount']) ? (int) $data['items_amount'] : null;
        } else {
            $lines = [];
            [$whole, $cents] = explode('.', $data['amount'].'.');
            $amount = (int) $whole * 100 + (int) str_pad($cents, 2, '0');
        }

        try {
            $recorded = $refund->handle($order, $request->user(), $data['refund_id'], $lines, $amount, $data['reason']);
        } catch (RefundRecorded $again) {
            abort_if($again->otherOrder, 422, 'This refund ID belongs to another order.');

            return $this->backToOrder($request, $order)->with('status', $again->getMessage());
        } catch (OrderChanged $changed) {
            return $this->backToOrder($request, $order)->withErrors(['order' => $changed->getMessage()]);
        } catch (RefundNotConfirmed $figure) {
            // Staff confirm the server's figure: it is filled in, and the box is to tick again.
            return $this->backToOrder($request, $order)
                ->withInput(['items_amount' => $figure->amount] + $request->except(['items_amount', 'confirm']))
                ->withErrors(['items_amount' => 'This refund comes to '.Sen::format($figure->amount, $business->currency)
                    .'. Check it, and confirm again.'], 'refund');
        } catch (ValidationException $invalid) {
            return $this->backToOrder($request, $order)->withInput()->withErrors($invalid->errors(), 'refund');
        }

        return $this->backToOrder($request, $order)
            ->with('status', 'Refund of '.Sen::format($recorded->amount, $business->currency)." recorded on order #{$order->number}.");
    }

    /** The order's page, with the list's filters it came with (the back link keeps them). */
    private function backToOrder(Request $request, Order $order): RedirectResponse
    {
        return redirect()->route('portal.orders.show', ['number' => $order->number] + $request->query());
    }

    /**
     * The list's filters from the query string. A malformed one is ignored and its
     * default used instead (it is a GET).
     *
     * @return array{from: string, to: string, status: string, store: int|null, number: int|null}
     */
    private function filters(Request $request, Business $business): array
    {
        $today = CarbonImmutable::now(Order::TIMEZONE)->startOfDay();
        $to = $this->date($request->query('to')) ?? $today;
        $from = $this->date($request->query('from')) ?? $to->subDays(self::DEFAULT_DAYS - 1);
        if ($from->greaterThan($to)) {
            [$from, $to] = [$to, $from];
        }

        $status = $request->query('status');
        $store = $request->query('store');
        $number = $request->query('number');
        $number = is_string($number) ? ltrim(trim($number), '#') : null;

        return [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'status' => is_string($status) && array_key_exists($status, Order::states()) ? $status : '',
            'store' => is_string($store) && ctype_digit($store) && $business->stores()->withTrashed()->whereKey((int) $store)->exists()
                ? (int) $store : null,
            'number' => $number !== null && ctype_digit($number) && (int) $number > 0 ? (int) $number : null,
        ];
    }

    /** A `Y-m-d` date in Malaysia time, or null when it isn't one. */
    private function date(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }
        $date = CarbonImmutable::createFromFormat('!Y-m-d', $value, Order::TIMEZONE);

        return $date !== false && $date->toDateString() === $value ? $date : null;
    }

    /** The start of a Malaysia date, in UTC (as `placed_at` is stored). */
    private function startOf(string $date): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', $date, Order::TIMEZONE)->utc();
    }

    /**
     * The filters as the list's links carry them: what was chosen, nothing else.
     *
     * @param  array{from: string, to: string, status: string, store: int|null, number: int|null}  $filters
     * @return array<string, string|int>
     */
    private function query(array $filters): array
    {
        return array_filter($filters, fn ($value) => $value !== null && $value !== '');
    }

    /**
     * Where each of the order's CDP events stands, oldest first, for the CDP card;
     * or, with none, why there is none.
     *
     * @return array{rows: list<array{label: string, status: CdpEventStatus, text: string}>, none: string|null}
     */
    private function cdp(Order $order, ?string $currency): array
    {
        $events = $order->cdpEvents;
        if ($events->isEmpty()) {
            return [
                'rows' => [],
                'none' => match ($order->status) {
                    OrderStatus::Placed => 'Reported to the CDP once paid.',
                    OrderStatus::Cancelled => 'Not reported: it was cancelled unpaid.',
                    default => 'Not reported: this business was not on the CDP when it was paid.',
                },
            ];
        }

        $completion = $events->firstWhere('event_type', CdpEvent::COMPLETED);
        $completionSent = $completion?->status === CdpEventStatus::Sent;
        $time = fn (?CarbonImmutable $at) => $at?->setTimezone(Order::TIMEZONE)->format('j M, H:i') ?? '—';

        $rows = $events->map(function (CdpEvent $event) use ($completionSent, $time, $currency): array {
            $text = match ($event->status) {
                CdpEventStatus::Sent => 'The CDP has it ('.$time($event->sent_at).').',
                CdpEventStatus::Rejected => 'The CDP refused it: '.($event->last_error['code'] ?? 'no reason given').'. Genie support must fix it.',
                CdpEventStatus::Pending => match (true) {
                    $event->event_type !== CdpEvent::COMPLETED && ! $completionSent => "Waits for the order's completion to reach the CDP.",
                    $event->attempts === 0 => 'Goes to the CDP within a minute.',
                    default => 'Waiting to reach the CDP (tried '.$event->attempts.' '.($event->attempts === 1 ? 'time' : 'times')
                        .', next at '.$time($event->next_attempt_at).').',
                },
            };

            return [
                'label' => match ($event->event_type) {
                    'OrderCompleted' => 'Completed',
                    'OrderVoided' => 'Voided',
                    'OrderRefunded' => isset($event->payload['data']['refund_total'])
                        ? 'Refunded '.Sen::format((int) $event->payload['data']['refund_total'], $currency) : 'Refunded',
                    default => $event->event_type,
                },
                'status' => $event->status,
                'text' => $text,
            ];
        })->values()->all();

        return ['rows' => $rows, 'none' => null];
    }
}
