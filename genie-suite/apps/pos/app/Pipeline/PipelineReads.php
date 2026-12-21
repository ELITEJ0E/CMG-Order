<?php

namespace App\Pipeline;

use App\Domain\Order\OrderDocument;
use App\Domain\Order\OrderStatus;
use App\Domain\Pipeline\PipelineDocuments;
use App\Domain\Refund\RefundKind;
use App\Http\Api\ApiProblem;
use App\Models\Category;
use App\Models\Item;
use App\Models\Order;
use App\Models\Outlet;
use App\Models\OutletSettings;
use App\Models\Refund;
use App\Sync\ChangeFeed;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * What the data pipeline reads of the current Tenant (B13): its outlets, categories and items, whole lists paged by ID,
 * and each outlet's orders and refunds after a cursor, as resources/contracts/pipeline documents them.
 *
 * - **Orders** are served once closed as a sale or a void (servedOrders()), in the order of `last_change`, the outlet's
 *   change that last wrote them. Every write of an order is one change on the outlet's feed, numbered in commit order
 *   (ADR-050), so a cursor over them is exact: no order is missed or read twice, and an order written again after the
 *   cursor (a refund, a payment paid back, a member linked, a kitchen move) is served again, at its new revision.
 * - **Refunds** of lines (`sale`) in the order of their change (one refund per change: a command makes at most one).
 *   A `payment` refund shows in its order's payments and `collected` instead.
 * - Nothing is ever deleted: outlets, categories and items are deactivated (`active`), and a served order stays served.
 */
final class PipelineReads
{
    public const DEFAULT_LIMIT = 100;

    public const MAX_LIMIT = ChangeFeed::MAX_LIMIT;

    /** The statuses of the orders served: sold (refunded since or not), or voided. */
    public const SERVED = [OrderStatus::Completed, OrderStatus::PartiallyRefunded, OrderStatus::Refunded, OrderStatus::Voided];

    /** The start of a list: before every UUID. */
    private const FIRST_ID = '00000000-0000-0000-0000-000000000000';

    public function __construct(private readonly ChangeFeed $feed) {}

    /**
     * The orders the pipeline is served, of every outlet: the one place that says which. Open and held orders are not
     * facts yet; cancelled ones are no sale; merged-away ones went to their target, which is served with their lines.
     * Practice orders never reach the server (B15r), so none is here.
     *
     * @return Builder<Order>
     */
    public function servedOrders(): Builder
    {
        return Order::query()->whereIn('status', self::SERVED);
    }

    /**
     * Every outlet of the Tenant, active or not, by ID. `opened_on` is its first business day.
     *
     * @throws ApiProblem 422 `invalid_cursor`
     */
    public function outlets(?string $cursor, int $limit): PipelinePage
    {
        $openedOn = DB::table('business_days')->selectRaw('min(business_date)::text')->whereColumn('business_days.outlet_id', 'outlets.id');

        return $this->list('outlets', Outlet::query()->select('outlets.*')->selectSub($openedOn, 'opened_on'), $cursor, $limit, fn (Outlet $outlet) => [
            'outlet_id' => $outlet->id,
            'code' => $outlet->code,
            'name' => $outlet->name,
            'address' => null,
            'city' => null,
            'state' => null,
            'postcode' => null,
            'country' => null,
            'phone' => null,
            'timezone' => $outlet->timezone,
            'opened_on' => $outlet->getAttribute('opened_on'),
            'closed_on' => null,
            'active' => $outlet->active,
        ]);
    }

    /**
     * Every menu category of the Tenant, active or not, by ID.
     *
     * @throws ApiProblem 422 `invalid_cursor`
     */
    public function categories(?string $cursor, int $limit): PipelinePage
    {
        return $this->list('categories', Category::query(), $cursor, $limit, fn (Category $category) => [
            'category_id' => $category->id,
            'code' => $category->code,
            'name' => $category->name,
            'group' => $category->group,
            'sort' => $category->sort,
            'active' => $category->active,
        ]);
    }

    /**
     * Every menu item of the Tenant, active or not, by ID.
     *
     * @throws ApiProblem 422 `invalid_cursor`
     */
    public function items(?string $cursor, int $limit): PipelinePage
    {
        return $this->list('items', Item::query(), $cursor, $limit, fn (Item $item) => [
            'item_id' => $item->id,
            'code' => $item->code,
            'name' => $item->name,
            'category_id' => $item->category_id,
            'subcategory' => $item->subcategory,
            'price' => $item->price,
            'size' => $item->size,
            'station' => $item->station,
            'combo' => $item->combo_contents !== null && $item->combo_contents !== [],
            'active' => $item->active,
        ]);
    }

    /**
     * The outlet's served orders written after the cursor, by `last_change`, each as PipelineDocuments::order() builds
     * it with the outlet's charges (only a line's own figures use them, and those do not depend on the rates).
     *
     * @throws ApiProblem 422 `invalid_cursor`, 409 `cursor_ahead`
     */
    public function orders(Outlet $outlet, ?string $cursor, int $limit): PipelinePage
    {
        $after = $this->changeCursor('orders', $outlet, $cursor);
        $rows = $this->servedOrders()
            ->where('outlet_id', $outlet->id)
            ->where('last_change', '>', $after->number())
            ->orderBy('last_change')
            ->limit($limit + 1)
            ->get(['id', 'last_change', 'document']);
        $page = $rows->take($limit);
        $charges = OutletSettings::of($outlet)->charges();

        return new PipelinePage(
            $page->map(fn (Order $row) => PipelineDocuments::order(OrderDocument::fromArray($row->document), $charges))->values()->all(),
            $page->isEmpty() ? $after : PipelineCursor::afterChange('orders', $outlet->id, $page->last()->last_change),
            $rows->count() > $limit,
        );
    }

    /**
     * The outlet's refunds of lines made after the cursor, by their change.
     *
     * @throws ApiProblem 422 `invalid_cursor`, 409 `cursor_ahead`
     */
    public function refunds(Outlet $outlet, ?string $cursor, int $limit): PipelinePage
    {
        $after = $this->changeCursor('refunds', $outlet, $cursor);
        $rows = Refund::query()
            ->where('outlet_id', $outlet->id)
            ->where('kind', RefundKind::Sale)
            ->where('change_number', '>', $after->number())
            ->orderBy('change_number')
            ->orderBy('order_id')
            ->orderBy('id')
            ->limit($limit + 1)
            ->get(['order_id', 'id', 'change_number']);
        $page = $rows->take($limit);
        $orders = Order::query()->whereKey($page->pluck('order_id')->unique()->all())->get(['id', 'document'])
            ->mapWithKeys(fn (Order $order) => [$order->id => OrderDocument::fromArray($order->document)]);

        return new PipelinePage(
            $page->map(function (Refund $row) use ($orders): array {
                $order = $orders[$row->order_id];

                return PipelineDocuments::refund($order, $order->refund($row->id) ?? throw new LogicException("Order {$row->order_id} has no refund {$row->id}."));
            })->values()->all(),
            $page->isEmpty() ? $after : PipelineCursor::afterChange('refunds', $outlet->id, $page->last()->change_number),
            $rows->count() > $limit,
        );
    }

    /**
     * A page of a whole list by ID.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  callable(TModel): array<string, mixed>  $document
     *
     * @throws ApiProblem 422 `invalid_cursor`
     */
    private function list(string $resource, Builder $query, ?string $cursor, int $limit, callable $document): PipelinePage
    {
        $after = $cursor === null ? PipelineCursor::afterId($resource, self::FIRST_ID) : $this->decode($cursor, $resource, PipelineCursor::LIST);
        $table = $query->getModel()->getTable();

        /** @var Collection<int, TModel> $rows */
        $rows = $query->where("{$table}.id", '>', $after->position)->orderBy("{$table}.id")->limit($limit + 1)->get();
        $page = $rows->take($limit);

        return new PipelinePage(
            $page->map(fn (Model $row) => $document($row))->values()->all(),
            $page->isEmpty() ? $after : PipelineCursor::afterId($resource, (string) $page->last()->getKey()),
            $rows->count() > $limit,
        );
    }

    /**
     * The cursor sent for an outlet's read, or its start; refused when it is past the outlet's last change, as after
     * the POS's database was restored from a backup: the pipeline then reads the outlet again from the start.
     *
     * @throws ApiProblem 422 `invalid_cursor`, 409 `cursor_ahead`
     */
    private function changeCursor(string $resource, Outlet $outlet, ?string $cursor): PipelineCursor
    {
        if ($cursor === null) {
            return PipelineCursor::afterChange($resource, $outlet->id, 0);
        }

        $after = $this->decode($cursor, $resource, $outlet->id);
        if ($after->number() > $this->feed->head($outlet->id)) {
            throw new ApiProblem(409, 'cursor_ahead', 'The cursor is past the outlet\'s last change, as after a restore of the POS: read the outlet again without a cursor.');
        }

        return $after;
    }

    /** @throws ApiProblem 422 `invalid_cursor` */
    private function decode(string $cursor, string $resource, string $scope): PipelineCursor
    {
        return PipelineCursor::decode($cursor, $resource, $scope)
            ?? throw new ApiProblem(422, 'invalid_cursor', 'The cursor is not one this read gave: another resource\'s, another outlet\'s, or malformed.');
    }
}
