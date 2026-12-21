<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'customer';

    /**
     * Campaign ROI (slice 11) measures an order's sales before service charge and tax, and estimates its food cost
     * from its sales before discounts (D5, D6), so a POS Order keeps its gross and discounts as well as `collected`.
     * Deliveries keep an `updated_at`, so the warehouse can load each one's cost once a gateway takes it.
     */
    public function up(): void
    {
        Schema::table('pos_orders', function (Blueprint $table) {
            // totals.gross: the items before any discount, service charge or tax, in sen.
            $table->unsignedBigInteger('gross')->nullable()->after('order_type');
            $table->unsignedBigInteger('promotion_discount')->default(0)->after('gross');
            $table->unsignedBigInteger('voucher_discount')->default(0)->after('promotion_discount');
        });

        // From each order's latest completion still stored (events are deleted 30 days after they are processed).
        DB::connection($this->connection)->statement(<<<'SQL'
            update pos_orders
            set gross = (latest.totals->>'gross')::bigint,
                promotion_discount = coalesce((latest.totals->>'promotion_discount')::bigint, 0),
                voucher_discount = coalesce((latest.totals->>'voucher_discount')::bigint, 0)
            from (
                select distinct on (tenant_id, payload->'data'->>'pos_order_id')
                    tenant_id, payload->'data'->>'pos_order_id' as pos_order_id, payload->'data'->'totals' as totals
                from pos_events
                where event_type = 'OrderCompleted' and status = 'processed'
                order by tenant_id, payload->'data'->>'pos_order_id', (payload->'data'->>'order_version')::int desc
            ) as latest
            where pos_orders.tenant_id = latest.tenant_id and pos_orders.pos_order_id = latest.pos_order_id
            SQL);

        // Older orders: the Voucher discount the CDP confirmed on them, and no promotions, service charge or tax.
        DB::connection($this->connection)->statement(<<<'SQL'
            update pos_orders
            set voucher_discount = coalesce(used.discount, 0),
                gross = pos_orders.collected + coalesce(used.discount, 0)
            from pos_orders as orders
            left join (
                select tenant_id, pos_order_id, sum(discount) as discount
                from reservations
                where kind = 'voucher' and status = 'confirmed'
                group by tenant_id, pos_order_id
            ) as used on used.tenant_id = orders.tenant_id and used.pos_order_id = orders.pos_order_id
            where orders.id = pos_orders.id and pos_orders.gross is null
            SQL);

        // Every order changed, so the warehouse loads them again (it merges on updated_at).
        DB::connection($this->connection)->statement('update pos_orders set updated_at = now()');

        Schema::table('pos_orders', function (Blueprint $table) {
            $table->unsignedBigInteger('gross')->nullable(false)->change();
        });

        Schema::table('sms_deliveries', function (Blueprint $table) {
            $table->timestampTz('updated_at')->useCurrent();
        });

        // Deliveries change in bulk, through the query builder, so the database keeps updated_at, not Eloquent.
        // `or replace`: migrate:fresh drops tables, and their triggers, but not functions.
        DB::connection($this->connection)->statement(<<<'SQL'
            create or replace function touch_updated_at() returns trigger language plpgsql as $$
            begin
                new.updated_at := now();
                return new;
            end
            $$
            SQL);
        DB::connection($this->connection)->statement(
            'create trigger sms_deliveries_touch before update on sms_deliveries for each row execute function touch_updated_at()'
        );
    }

    public function down(): void
    {
        DB::connection($this->connection)->statement('drop trigger sms_deliveries_touch on sms_deliveries');
        DB::connection($this->connection)->statement('drop function touch_updated_at()');

        Schema::table('sms_deliveries', fn (Blueprint $table) => $table->dropColumn('updated_at'));
        Schema::table('pos_orders', fn (Blueprint $table) => $table->dropColumn(['gross', 'promotion_discount', 'voucher_discount']));
    }
};
