<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A Voucher's limits on its use (CDP HITL 31, group D4): how many times one Member may use it in total or a day, week
 * or month, how many times it may be used at one outlet in a day, and whether it may be used with other Vouchers on
 * the same order. Existing Vouchers keep how they worked: no limit on uses but one per copy, no daily cap, and one
 * discount per order.
 *
 * A stackable discount is held beside the others on its order, so one discount per order is no longer the database's
 * rule but the holds': the holds of one order are one Member's, and a hold locks the Member's points first, so two
 * holds on one order take turns.
 */
return new class extends Migration
{
    protected $connection = 'customer';

    public function up(): void
    {
        Schema::connection($this->connection)->table('vouchers', function (Blueprint $table) {
            // The most times one Member uses it in a period; null for no limit but the copies they hold.
            $table->unsignedSmallInteger('uses_per_member')->nullable();
            // total, day, week (Monday to Sunday) or month, in Malaysian time.
            $table->string('uses_period', 5)->default('total');
            // The most times it is used at one outlet in a day, by every Member; null for no cap. Not a term.
            $table->unsignedInteger('daily_cap_per_outlet')->nullable();
            // Whether it can be used with other Vouchers on the same order.
            $table->boolean('stackable')->default(false);
        });

        DB::connection($this->connection)->statement("alter table vouchers add constraint vouchers_uses check ((uses_per_member is null or uses_per_member > 0) and uses_period in ('total', 'day', 'week', 'month') and (daily_cap_per_outlet is null or daily_cap_per_outlet > 0))");
        DB::connection($this->connection)->statement('drop index reservations_one_voucher_held_per_order');
    }

    public function down(): void
    {
        DB::connection($this->connection)->statement("create unique index reservations_one_voucher_held_per_order on reservations (tenant_id, pos_order_id) where kind = 'voucher' and status = 'held'");
        DB::connection($this->connection)->statement('alter table vouchers drop constraint vouchers_uses');

        Schema::connection($this->connection)->table('vouchers', function (Blueprint $table) {
            $table->dropColumn(['uses_per_member', 'uses_period', 'daily_cap_per_outlet', 'stackable']);
        });
    }
};
