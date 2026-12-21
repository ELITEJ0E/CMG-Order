<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'customer';

    /**
     * Loyalty (slice 6): each Tenant's programme and its versions, the Points Ledger with its lots and each Member's
     * standing, tier changes, and the reservations Genie POS makes at the till. As with Members, every row carries
     * `tenant_id` and references its Member through `(tenant_id, …)`.
     */
    public function up(): void
    {
        // The ledger and the programme's versions are never changed once written (L5): a correction is a new row.
        DB::statement(<<<'SQL'
            create or replace function refuse_change() returns trigger language plpgsql as $$
            begin
                raise exception '% rows are never updated or deleted', tg_table_name;
            end
            $$
            SQL);

        Schema::create('loyalty_programme_versions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            // 1, 2, … per Tenant. The latest is the programme now; an order earns under the one in force at its
            // completed_at (R1).
            $table->unsignedInteger('version');
            $table->boolean('enabled');
            // Points per RM1 of totals.collected, before the tier multiplier.
            $table->decimal('points_per_ringgit', 5, 2);
            // [{code, name, from_collected (sen, trailing 12 months), multiplier_bp}], ascending; the first from 0.
            $table->jsonb('tiers');
            // Null when points never expire.
            $table->unsignedSmallInteger('expiry_months')->nullable();
            // Spending at the till: redemption_points buy one unit worth redemption_unit sen, minimum_units at least.
            $table->unsignedInteger('redemption_points');
            $table->unsignedInteger('redemption_unit');
            $table->unsignedInteger('minimum_units');
            // The staff user's copy in the CDP's database (ADR-025), so no foreign key.
            $table->unsignedBigInteger('user_id');
            $table->timestampTz('created_at');

            $table->unique(['tenant_id', 'version']);
            $table->index(['tenant_id', 'created_at']);
        });

        Schema::create('member_points', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->uuid('member_id');
            // The sum of the Member's ledger entries. Negative after a reversal of points already spent (D7).
            $table->bigInteger('balance')->default(0);
            // A tier code of the programme. Null until the Member first earns or is reviewed.
            $table->string('tier', 30)->nullable();
            $table->date('tier_reached_on')->nullable();
            $table->date('tier_review_on')->nullable();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'member_id']);
            $table->foreign(['tenant_id', 'member_id'])->references(['tenant_id', 'id'])->on('members');
            $table->index(['tenant_id', 'tier_review_on']);
        });

        Schema::create('reservations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedBigInteger('tenant_id');
            // points; slice 7 adds voucher.
            $table->string('kind', 20);
            $table->uuid('member_id');
            $table->string('pos_order_id', 100);
            $table->string('outlet_id', 100);
            $table->unsignedBigInteger('points')->nullable();
            // In sen.
            $table->unsignedBigInteger('discount');
            $table->char('currency', 3);
            // held, confirmed, released or expired.
            $table->string('status', 20);
            $table->timestampTz('expires_at');
            $table->timestampTz('confirmed_at')->nullable();
            // Confirmed after it had expired or been released (P3, R10).
            $table->boolean('confirmed_late')->default(false);
            $table->timestampTz('released_at')->nullable();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'id']);
            $table->foreign(['tenant_id', 'member_id'])->references(['tenant_id', 'id'])->on('members');
            $table->index(['tenant_id', 'member_id', 'status']);
            $table->index(['status', 'expires_at']);
        });

        // One points reservation in use per order (R5): POS releases it before reserving another amount.
        DB::statement("create unique index reservations_one_points_per_order on reservations (tenant_id, pos_order_id) where kind = 'points' and status in ('held', 'confirmed')");

        Schema::create('point_entries', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->uuid('member_id');
            // earn, redeem, order_change, expire or adjust.
            $table->string('kind', 20);
            $table->bigInteger('points');
            $table->bigInteger('balance_after');
            $table->string('pos_order_id', 100)->nullable();
            $table->uuid('reservation_id')->nullable();
            // On an order's first earning: points per RM1 in millionths, base rate × tier multiplier (P2, R3).
            $table->unsignedBigInteger('earn_rate')->nullable();
            // On an adjustment: the staff user (a copy in the CDP's database, so no foreign key) and why.
            $table->unsignedBigInteger('user_id')->nullable();
            $table->text('note')->nullable();
            $table->timestampTz('recorded_at');

            $table->foreign(['tenant_id', 'member_id'])->references(['tenant_id', 'id'])->on('members');
            $table->foreign(['tenant_id', 'reservation_id'])->references(['tenant_id', 'id'])->on('reservations');
            $table->index(['tenant_id', 'member_id', 'id']);
            $table->index(['tenant_id', 'pos_order_id']);
        });

        Schema::create('point_lots', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->uuid('member_id');
            // The earning or adjustment that credited it.
            $table->foreignId('point_entry_id')->constrained('point_entries');
            $table->string('pos_order_id', 100)->nullable();
            $table->unsignedBigInteger('points');
            $table->unsignedBigInteger('remaining');
            // Gone from this day (MYT); null when it never expires.
            $table->date('expires_on')->nullable();
            $table->timestampTz('created_at');

            $table->foreign(['tenant_id', 'member_id'])->references(['tenant_id', 'id'])->on('members');
        });

        DB::statement('create index point_lots_open on point_lots (tenant_id, member_id, expires_on, id) where remaining > 0');
        DB::statement('create index point_lots_expiring on point_lots (expires_on) where remaining > 0');

        Schema::create('member_tier_changes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->uuid('member_id');
            $table->string('from_tier', 30)->nullable();
            $table->string('to_tier', 30);
            // reached (an order crossed a threshold), review (the 12-month re-check) or programme (its tier went).
            $table->string('reason', 20);
            $table->timestampTz('recorded_at');

            $table->foreign(['tenant_id', 'member_id'])->references(['tenant_id', 'id'])->on('members');
            $table->index(['tenant_id', 'member_id', 'recorded_at']);
        });

        foreach (['point_entries', 'loyalty_programme_versions'] as $table) {
            DB::statement("create trigger {$table}_never_change before update or delete on {$table} for each row execute function refuse_change()");
        }

        Schema::table('pos_orders', function (Blueprint $table) {
            // The sum of the order's refunds (OrderRefunded refund_total), in sen; at most collected.
            $table->unsignedBigInteger('refunded')->default(0)->after('collected');
        });
    }

    public function down(): void
    {
        Schema::table('pos_orders', fn (Blueprint $table) => $table->dropColumn('refunded'));
        Schema::dropIfExists('member_tier_changes');
        Schema::dropIfExists('point_lots');
        Schema::dropIfExists('point_entries');
        Schema::dropIfExists('reservations');
        Schema::dropIfExists('member_points');
        Schema::dropIfExists('loyalty_programme_versions');
        DB::statement('drop function if exists refuse_change()');
    }
};
