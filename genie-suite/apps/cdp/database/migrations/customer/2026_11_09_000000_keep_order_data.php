<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'customer';

    /**
     * All Transactions (slice 12d): the CDP throws away no order data (the user, 2026-11-02). An order keeps its lines,
     * service charge and tax, and each refund with its lines (D11). It also keeps what its points and tier came to,
     * refreshed with the Points Ledger in the same transaction, so the list filters, sorts and totals one table (D12).
     * Every POS event stays, with an offline capture's phone, name and email stripped once processed (D15).
     *
     * Filled from the stored events, none of which were deleted: the 30-day prune never ran on dev, and was stopped
     * (dfb66cd) before it would first have run on staging.
     */
    public function up(): void
    {
        Schema::table('pos_orders', function (Blueprint $table) {
            // totals.service_charge and totals.tax, in sen; null when the producer did not send them.
            $table->unsignedBigInteger('service_charge')->nullable()->after('voucher_discount');
            $table->unsignedBigInteger('tax')->nullable()->after('service_charge');
            // The sum of its lines' qty; null when its lines were not kept (the dev seeder's orders).
            $table->unsignedInteger('items')->nullable()->after('order_type');
            // What the Points Ledger holds for it: the points it earned, less what refunds and voids took back, and
            // the points spent on it, less what they gave back. Kept by PointsLedger, never set by hand.
            $table->bigInteger('points_earned')->default(0);
            $table->bigInteger('points_spent')->default(0);
            // The tier its Member earned at, kept though a void takes the points back; null when it never earned.
            $table->string('tier', 30)->nullable();
            // When the points it earned expire; null when they never do, or it earned none.
            $table->date('points_expire_on')->nullable();

            // All Transactions (slice 12d, D12): the period, newest first, read from the index alone, IDs included,
            // so a page deep in the list is quick to reach.
            $table->index(['tenant_id', 'business_date', 'completed_at', 'id']);
            // All Transactions' tick-lists (slice 12d, D8, D12): the values in the period, read a value at a time
            // (OrderLedger::choices), and the orders with the values ticked.
            $table->index(['tenant_id', 'outlet_id', 'business_date']);
            $table->index(['tenant_id', 'channel', 'business_date']);
            $table->index(['tenant_id', 'order_type', 'business_date']);
            $table->index(['tenant_id', 'tier', 'business_date']);
        });

        // Order No and Member ID contains (D8): a trigram index finds part of either among millions of orders.
        DB::connection($this->connection)->statement('create index pos_orders_pos_order_id_trgm on pos_orders using gin (pos_order_id gin_trgm_ops)');
        DB::connection($this->connection)->statement('create index pos_orders_member_id_trgm on pos_orders using gin ((member_id::text) gin_trgm_ops)');

        Schema::create('pos_order_lines', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('pos_order_id', 100);
            // Its place in the order's `lines`, from 1: the contract does not make line_id unique.
            $table->unsignedSmallInteger('position');
            $table->string('line_id', 100);
            $table->string('item_id', 100);
            $table->string('category_id', 100)->nullable();
            $table->string('combo_id', 100)->nullable();
            $table->unsignedInteger('qty');
            // In sen.
            $table->unsignedBigInteger('unit_price');
            $table->unsignedBigInteger('promotion_discount')->default(0);
            $table->unsignedBigInteger('voucher_discount')->default(0);
            $table->unsignedBigInteger('net');

            $table->unique(['tenant_id', 'pos_order_id', 'position']);
            $table->foreign(['tenant_id', 'pos_order_id'])->references(['tenant_id', 'pos_order_id'])->on('pos_orders');
        });

        Schema::create('pos_order_refunds', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('pos_order_id', 100);
            // The OrderRefunded event it came from: each refund counts once.
            $table->uuid('event_id');
            $table->unsignedInteger('order_version');
            // refund_total as sent, and what counted: the order's refunds never count for more than it collected.
            $table->unsignedBigInteger('refund_total');
            $table->unsignedBigInteger('counted');
            // The event's occurred_at.
            $table->timestampTz('refunded_at');
            $table->timestampTz('created_at');

            $table->unique(['tenant_id', 'event_id']);
            $table->index(['tenant_id', 'pos_order_id']);
            $table->foreign(['tenant_id', 'pos_order_id'])->references(['tenant_id', 'pos_order_id'])->on('pos_orders');
        });

        Schema::create('pos_order_refund_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pos_order_refund_id')->constrained('pos_order_refunds');
            $table->unsignedSmallInteger('position');
            $table->string('line_id', 100);
            $table->unsignedInteger('qty');
            // In sen.
            $table->unsignedBigInteger('amount');

            $table->unique(['pos_order_refund_id', 'position']);
        });

        // An order's lots, for when its points expire.
        Schema::table('point_lots', fn (Blueprint $table) => $table->index(['tenant_id', 'pos_order_id']));

        $this->fillFromEvents();
        $this->fillPoints();
        $this->stripPersonalData();
    }

    public function down(): void
    {
        Schema::table('point_lots', fn (Blueprint $table) => $table->dropIndex(['tenant_id', 'pos_order_id']));
        Schema::dropIfExists('pos_order_refund_lines');
        Schema::dropIfExists('pos_order_refunds');
        Schema::dropIfExists('pos_order_lines');
        DB::connection($this->connection)->statement('drop index pos_orders_member_id_trgm');
        DB::connection($this->connection)->statement('drop index pos_orders_pos_order_id_trgm');
        Schema::table('pos_orders', function (Blueprint $table) {
            $table->dropIndex(['tenant_id', 'business_date', 'completed_at', 'id']);
            $table->dropIndex(['tenant_id', 'outlet_id', 'business_date']);
            $table->dropIndex(['tenant_id', 'channel', 'business_date']);
            $table->dropIndex(['tenant_id', 'order_type', 'business_date']);
            $table->dropIndex(['tenant_id', 'tier', 'business_date']);
            $table->dropColumn(['service_charge', 'tax', 'items', 'points_earned', 'points_spent', 'tier', 'points_expire_on']);
        });
    }

    /**
     * Lines, service charge and tax from each order's latest processed completion, and every processed refund.
     */
    private function fillFromEvents(): void
    {
        $db = DB::connection($this->connection);

        $db->statement(<<<'SQL'
            create temporary table latest_completions as
            select distinct on (tenant_id, payload->'data'->>'pos_order_id')
                tenant_id, payload->'data'->>'pos_order_id' as pos_order_id, payload->'data' as data
            from pos_events
            where event_type = 'OrderCompleted' and status = 'processed'
            order by tenant_id, payload->'data'->>'pos_order_id', (payload->'data'->>'order_version')::int desc
            SQL);

        $db->statement(<<<'SQL'
            insert into pos_order_lines (tenant_id, pos_order_id, position, line_id, item_id, category_id, combo_id, qty,
                unit_price, promotion_discount, voucher_discount, net)
            select latest.tenant_id, latest.pos_order_id, line.position, line.value->>'line_id', line.value->>'item_id',
                line.value->>'category_id', line.value->>'combo_id', (line.value->>'qty')::int,
                (line.value->>'unit_price')::bigint, coalesce((line.value->>'promotion_discount')::bigint, 0),
                coalesce((line.value->>'voucher_discount')::bigint, 0), (line.value->>'net')::bigint
            from latest_completions as latest
            join pos_orders on pos_orders.tenant_id = latest.tenant_id and pos_orders.pos_order_id = latest.pos_order_id
            cross join lateral jsonb_array_elements(latest.data->'lines') with ordinality as line(value, position)
            SQL);

        $db->statement(<<<'SQL'
            update pos_orders
            set service_charge = (latest.data->'totals'->>'service_charge')::bigint,
                tax = (latest.data->'totals'->>'tax')::bigint,
                items = (select coalesce(sum((line->>'qty')::int), 0) from jsonb_array_elements(latest.data->'lines') as line)
            from latest_completions as latest
            where pos_orders.tenant_id = latest.tenant_id and pos_orders.pos_order_id = latest.pos_order_id
            SQL);

        // Each refund counted up to what was left of what the order collected, in the order they were processed.
        $db->statement(<<<'SQL'
            insert into pos_order_refunds (tenant_id, pos_order_id, event_id, order_version, refund_total, counted, refunded_at, created_at)
            select refunds.tenant_id, refunds.pos_order_id, refunds.event_id, refunds.order_version, refunds.refund_total,
                greatest(0, least(refunds.refund_total, pos_orders.collected - coalesce(refunds.before, 0))),
                refunds.occurred_at, refunds.processed_at
            from (
                select tenant_id, event_id, occurred_at, processed_at, payload->'data'->>'pos_order_id' as pos_order_id,
                    (payload->'data'->>'order_version')::int as order_version,
                    (payload->'data'->>'refund_total')::bigint as refund_total,
                    sum((payload->'data'->>'refund_total')::bigint) over (
                        partition by tenant_id, payload->'data'->>'pos_order_id' order by processed_at, id
                        rows between unbounded preceding and 1 preceding
                    ) as before
                from pos_events
                where event_type = 'OrderRefunded' and status = 'processed'
            ) as refunds
            join pos_orders on pos_orders.tenant_id = refunds.tenant_id and pos_orders.pos_order_id = refunds.pos_order_id
            SQL);

        $db->statement(<<<'SQL'
            insert into pos_order_refund_lines (pos_order_refund_id, position, line_id, qty, amount)
            select pos_order_refunds.id, line.position, line.value->>'line_id', (line.value->>'qty')::int, (line.value->>'amount')::bigint
            from pos_order_refunds
            join pos_events on pos_events.tenant_id = pos_order_refunds.tenant_id and pos_events.event_id = pos_order_refunds.event_id
            cross join lateral jsonb_array_elements(pos_events.payload->'data'->'lines') with ordinality as line(value, position)
            SQL);

        $db->statement('drop table latest_completions');
    }

    /**
     * Each order's points from the Points Ledger, and the tier its Member held when it first earned.
     */
    private function fillPoints(): void
    {
        $db = DB::connection($this->connection);

        $db->statement(<<<'SQL'
            update pos_orders
            set points_earned = totals.earned, points_spent = totals.spent
            from (
                select tenant_id, pos_order_id,
                    coalesce(sum(points) filter (where kind in ('earn', 'order_change')), 0) as earned,
                    -coalesce(sum(points) filter (where kind in ('redeem', 'given_back')), 0) as spent
                from point_entries
                where pos_order_id is not null
                group by tenant_id, pos_order_id
            ) as totals
            where pos_orders.tenant_id = totals.tenant_id and pos_orders.pos_order_id = totals.pos_order_id
            SQL);

        $db->statement(<<<'SQL'
            update pos_orders
            set points_expire_on = lots.expires_on
            from (
                select tenant_id, pos_order_id, min(expires_on) as expires_on
                from point_lots
                where pos_order_id is not null
                group by tenant_id, pos_order_id
            ) as lots
            where pos_orders.tenant_id = lots.tenant_id and pos_orders.pos_order_id = lots.pos_order_id
                and pos_orders.points_earned > 0
            SQL);

        // The ledger earned at the Member's tier when it first earned on the order. A Member without a tier yet was
        // given one just after, so a change within the same second counts. A voided order keeps it, as processing
        // does: the tier it was placed at, though the void took its points back.
        $db->statement(<<<'SQL'
            update pos_orders
            set tier = (
                select changes.to_tier
                from point_entries as earn
                join member_tier_changes as changes
                    on changes.tenant_id = earn.tenant_id and changes.member_id = earn.member_id
                    and changes.recorded_at <= earn.recorded_at + interval '1 second'
                where earn.tenant_id = pos_orders.tenant_id and earn.pos_order_id = pos_orders.pos_order_id
                    and earn.member_id = pos_orders.member_id and earn.kind = 'earn'
                order by earn.id desc, changes.recorded_at desc, changes.id desc
                limit 1
            )
            where pos_orders.member_id is not null
            SQL);
    }

    /**
     * An offline capture's phone, name and email leave each processed completion: the Member it reached takes their
     * place, or null when it reached none (a Walk-in, or a version superseded by a newer completion).
     */
    private function stripPersonalData(): void
    {
        DB::connection($this->connection)->statement(<<<'SQL'
            update pos_events
            set payload = jsonb_set(payload, '{data,member}', coalesce(
                (
                    select jsonb_build_object('member_id', pos_orders.member_id)
                    from pos_orders
                    where pos_orders.tenant_id = pos_events.tenant_id
                        and pos_orders.pos_order_id = pos_events.payload->'data'->>'pos_order_id'
                        and pos_orders.member_id is not null
                        and not exists (
                            select 1 from pos_events as newer
                            where newer.tenant_id = pos_events.tenant_id and newer.event_type = 'OrderCompleted'
                                and newer.status = 'processed'
                                and newer.payload->'data'->>'pos_order_id' = pos_events.payload->'data'->>'pos_order_id'
                                and (newer.payload->'data'->>'order_version')::int > (pos_events.payload->'data'->>'order_version')::int
                        )
                ),
                'null'::jsonb
            ))
            where event_type = 'OrderCompleted' and status = 'processed' and payload->'data'->'member'->>'phone' is not null
            SQL);
    }
};
