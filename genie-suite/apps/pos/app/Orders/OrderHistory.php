<?php

namespace App\Orders;

use App\Domain\Order\LineStatus;
use App\Domain\Order\OrderStatus;
use App\Domain\Payment\Tender;
use App\Einvoice\TaxInvoices;
use App\Http\Api\ApiProblem;
use App\Http\Api\Timestamp;
use App\Models\DeviceCommand;
use App\Models\Order;
use App\Models\OrderFlag;
use App\Models\OrderLine;
use App\Models\Outlet;
use App\Models\Payment;
use App\Models\Table;
use App\Models\TaxInvoice;
use App\Sync\CommandStatus;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * An outlet's orders as a manager looks them up (B8): the terminal's order history and the Back Office's read the
 * same pages and the same order with its ledger.
 *
 * - A page lists the orders newest first (opened, then ID), by a keyset cursor, so orders synced meanwhile neither
 *   repeat nor go missing on the pages after.
 * - An order's ledger is every command applied to it, in the order applied (the revision each made), with the flags
 *   each raised beside it.
 */
final class OrderHistory
{
    public const DEFAULT_LIMIT = 50;

    public const MAX_LIMIT = 100;

    /**
     * A page of the outlet's orders.
     *
     * @param  array{business_date?: string, date?: string, status?: string, tender?: string, counter?: string, q?: string, limit?: int|string, cursor?: string}  $filters
     * @return array{orders: list<array<string, mixed>>, next_cursor: string|null}
     *
     * @throws ApiProblem 422 `invalid_cursor`
     */
    public function page(Outlet $outlet, array $filters): array
    {
        $limit = (int) ($filters['limit'] ?? self::DEFAULT_LIMIT);
        $after = isset($filters['cursor']) ? self::decodeCursor($filters['cursor']) : null;

        $orders = Order::query()
            ->where('orders.outlet_id', $outlet->id)
            ->when(isset($filters['business_date']), fn (Builder $query) => $query->where('business_date', $filters['business_date']))
            ->when(isset($filters['date']), function (Builder $query) use ($filters, $outlet): void {
                $start = CarbonImmutable::parse($filters['date'], $outlet->timezone)->startOfDay();
                $query->where('opened_at', '>=', $start->utc())->where('opened_at', '<', $start->addDay()->utc());
            })
            ->when(isset($filters['status']), fn (Builder $query) => $query->whereIn('status', self::statuses($filters['status'])))
            ->when(isset($filters['tender']), fn (Builder $query) => $query->whereExists(fn ($payments) => $payments
                ->from('payments')
                ->whereColumn('payments.order_id', 'orders.id')
                ->where('payments.tender', $filters['tender'])))
            ->when(isset($filters['counter']), fn (Builder $query) => $query->where('counter_id', $filters['counter']))
            ->when(isset($filters['q']), function (Builder $query) use ($filters): void {
                $like = '%'.addcslashes($filters['q'], '\\%_').'%';
                $query->where(fn (Builder $search) => $search
                    ->where('display_number', 'ilike', $like)
                    ->orWhereExists(fn ($lines) => $lines
                        ->from('order_lines')
                        ->whereColumn('order_lines.order_id', 'orders.id')
                        ->where('order_lines.name', 'ilike', $like)));
            })
            ->when($after !== null, fn (Builder $query) => $query->whereRaw('(opened_at, id) < (?::timestamptz, ?::uuid)', $after))
            ->orderByDesc('opened_at')
            ->orderByDesc('id')
            ->limit($limit + 1)
            ->get(['id', 'number', 'display_number', 'type', 'status', 'business_date', 'counter_id', 'table_id', 'opened_at', 'closed_at', 'total', 'paid', 'refunded']);

        $more = $orders->count() > $limit;
        $orders = $orders->take($limit);
        $last = $orders->last();

        return [
            'orders' => $this->items($orders),
            'next_cursor' => $more && $last !== null ? self::encodeCursor($last) : null,
        ];
    }

    /**
     * The outlet's order with the ID, or null: another outlet's or Tenant's answers the same.
     */
    public function find(Outlet $outlet, string $id): ?Order
    {
        return Order::query()->where('outlet_id', $outlet->id)->find($id);
    }

    /**
     * The order's document and its ledger, and its tax invoices: the feed's (a till's requests and their notes), or, for
     * the Back Office (`$books`), every document of the order and the consolidated invoice that covers it (B14c).
     *
     * @return array{order: array<string, mixed>, ledger: list<array<string, mixed>>, tax_invoices: list<array<string, mixed>>, consolidated_in?: array{id: string, number: string|null, status: string}|null}
     */
    public function detail(Order $order, bool $books = false): array
    {
        $flags = OrderFlag::query()
            ->where('order_id', $order->id)
            ->orderBy('id')
            ->get(['command_id', 'code', 'detail'])
            ->groupBy('command_id');

        // A merged-away order's ledger ends with the merge, which is its target's command.
        $ledger = DeviceCommand::query()
            ->where('status', CommandStatus::Accepted)
            ->where(fn (Builder $query) => $query->where('order_id', $order->id)->orWhere('source_order_id', $order->id))
            ->get()
            ->map(fn (DeviceCommand $command) => [$command, $command->order_id === $order->id ? $command->order_revision : $command->source_order_revision])
            ->sortBy([fn (array $a, array $b) => $a[1] <=> $b[1], fn (array $a, array $b) => $a[0]->received_at <=> $b[0]->received_at])
            ->map(function (array $entry) use ($flags): array {
                [$command, $revision] = $entry;
                $envelope = $command->envelope;
                $payload = is_array($envelope['payload'] ?? null) ? $envelope['payload'] : [];

                return [
                    'command_id' => $command->id,
                    'type' => $command->type,
                    'revision' => $revision,
                    'occurred_at' => Timestamp::nullable($command->occurred_at),
                    'received_at' => Timestamp::format($command->received_at),
                    'device_id' => $command->device_id,
                    'staff_id' => $command->staff_id,
                    'approval' => $envelope['approval'] ?? null,
                    'reason' => is_string($payload['reason'] ?? null) ? $payload['reason'] : null,
                    'payload' => $payload,
                    'flags' => ($flags[$command->id] ?? collect())->map(fn (OrderFlag $flag) => [
                        'code' => $flag->code->value,
                        'detail' => $flag->detail,
                    ])->values()->all(),
                ];
            })
            ->values()
            ->all();

        // Its tax invoices and notes (B14a), as the feed has them: never the buyer, and on the terminal never the
        // supplier's general-public or consolidated books (B14c).
        $taxInvoices = TaxInvoice::query()
            ->when(! $books, fn ($query) => $query->onFeed())
            ->where('order_id', $order->id)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get()
            ->map(fn (TaxInvoice $invoice) => TaxInvoices::record($invoice))
            ->all();

        if (! $books) {
            return ['order' => $order->document, 'ledger' => $ledger, 'tax_invoices' => $taxInvoices];
        }
        $consolidated = TaxInvoices::consolidatedIn($order->id);

        return [
            'order' => $order->document,
            'ledger' => $ledger,
            'tax_invoices' => $taxInvoices,
            'consolidated_in' => $consolidated === null ? null : ['id' => $consolidated->id, 'number' => $consolidated->number, 'status' => $consolidated->status->value],
        ];
    }

    /**
     * @param  Collection<int, Order>  $orders
     * @return list<array<string, mixed>>
     */
    private function items(Collection $orders): array
    {
        $ids = $orders->pluck('id');
        $lines = OrderLine::query()->whereIn('order_id', $ids)->orderBy('position')->get(['order_id', 'name', 'quantity', 'status'])->groupBy('order_id');
        $tenders = Payment::query()->whereIn('order_id', $ids)->orderBy('taken_at')->get(['order_id', 'tender'])->groupBy('order_id');
        $tables = Table::query()->whereIn('id', $orders->pluck('table_id')->filter()->unique())->pluck('name', 'id');
        $flags = OrderFlag::query()->whereIn('order_id', $ids)->toBase()->groupBy('order_id')->selectRaw('order_id, count(*) as count')->pluck('count', 'order_id');

        return $orders->map(fn (Order $order) => [
            'id' => $order->id,
            'number' => $order->number,
            'display_number' => $order->display_number,
            'type' => $order->type->value,
            'status' => $order->status->value,
            'business_date' => $order->business_date->toDateString(),
            'counter_id' => $order->counter_id,
            'table_name' => $order->table_id === null ? null : $tables[$order->table_id] ?? null,
            'opened_at' => Timestamp::format($order->opened_at),
            'closed_at' => Timestamp::nullable($order->closed_at),
            'total' => $order->total,
            'paid' => $order->paid,
            'refunded' => $order->refunded,
            'tenders' => ($tenders[$order->id] ?? collect())->map(fn (Payment $payment) => $payment->tender->value)->unique()->values()->all(),
            'items' => ($lines[$order->id] ?? collect())
                ->reject(fn (OrderLine $line) => $line->status === LineStatus::Voided)
                ->map(fn (OrderLine $line) => ['name' => $line->name, 'quantity' => $line->quantity])
                ->values()
                ->all(),
            'flags' => (int) ($flags[$order->id] ?? 0),
        ])->values()->all();
    }

    /**
     * The statuses a comma list names.
     *
     * @return list<OrderStatus>
     */
    public static function statuses(string $list): array
    {
        return array_map(fn (string $status) => OrderStatus::from(trim($status)), explode(',', $list));
    }

    /** Whether each of the comma list's names is an order status. */
    public static function isStatusList(string $list): bool
    {
        foreach (explode(',', $list) as $status) {
            if (OrderStatus::tryFrom(trim($status)) === null) {
                return false;
            }
        }

        return true;
    }

    /**
     * A validation rule: the value is a comma list of order statuses.
     *
     * @param  Closure(string): void  $fail
     */
    public static function statusRule(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! self::isStatusList($value)) {
            $fail('The :attribute must be a comma list of order statuses.');
        }
    }

    /** @return list<string> the tenders a filter may name */
    public static function tenders(): array
    {
        return array_map(fn (Tender $tender) => $tender->value, Tender::cases());
    }

    private static function encodeCursor(Order $order): string
    {
        $key = json_encode([$order->opened_at->utc()->format('Y-m-d\TH:i:s.u\Z'), $order->id], JSON_THROW_ON_ERROR);

        return rtrim(strtr(base64_encode($key), '+/', '-_'), '=');
    }

    /**
     * @return array{0: string, 1: string} the last order's opened_at and ID
     *
     * @throws ApiProblem 422 `invalid_cursor`
     */
    private static function decodeCursor(string $cursor): array
    {
        $key = json_decode((string) base64_decode(strtr($cursor, '-_', '+/'), true), true);

        if (! is_array($key) || count($key) !== 2 || ! is_string($key[0] ?? null) || ! is_string($key[1] ?? null)
            || preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{6}Z$/', $key[0]) !== 1
            || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $key[1]) !== 1) {
            throw new ApiProblem(422, 'invalid_cursor', 'The cursor is not one an order history page gave.');
        }

        return [$key[0], $key[1]];
    }
}
