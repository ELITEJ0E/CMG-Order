<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Bonus points Vouchers (CDP HITL 27, group D4): a third kind, which takes nothing off the bill but earns the Member
 * extra points on the order it is used on, or on some menu items of it. Its multiplier is in percent, 200 for ×2 points:
 * the extra is the base rate's (the multiplier less one), whatever the Member's tier. It has no discount type, amount or
 * cap on the discount; a cash voucher's check now names its own kind, so it leaves the bonus ones alone.
 */
return new class extends Migration
{
    protected $connection = 'customer';

    public function up(): void
    {
        Schema::connection($this->connection)->table('vouchers', function (Blueprint $table) {
            // A bonus points Voucher's multiplier in percent, from 150 (×1.5) to 1000 (×10) in steps of 50; null for
            // the other kinds.
            $table->unsignedSmallInteger('points_multiplier')->nullable();
            // discount, cash or bonus_points.
            $table->string('kind', 15)->default('discount')->change();
        });

        $db = DB::connection($this->connection);
        $db->statement('alter table vouchers drop constraint vouchers_kind');
        $db->statement("alter table vouchers add constraint vouchers_kind check (kind in ('discount', 'cash', 'bonus_points'))");
        $db->statement('alter table vouchers drop constraint vouchers_cash_is_an_amount');
        $db->statement("alter table vouchers add constraint vouchers_cash_is_an_amount check (kind <> 'cash' or (discount_type is null and amount > 0 and percent is null and max_discount is null and menu_item_ids is null))");
        $db->statement("alter table vouchers add constraint vouchers_bonus_points check ((kind = 'bonus_points') = (points_multiplier is not null) and (kind <> 'bonus_points' or (discount_type is null and amount is null and percent is null and max_discount is null and points_multiplier between 150 and 1000 and points_multiplier % 50 = 0)))");
    }

    public function down(): void
    {
        $db = DB::connection($this->connection);
        $db->statement('alter table vouchers drop constraint vouchers_bonus_points');
        $db->statement("delete from vouchers where kind = 'bonus_points' and first_issued_at is null");
        $db->statement('alter table vouchers drop constraint vouchers_cash_is_an_amount');
        $db->statement("alter table vouchers add constraint vouchers_cash_is_an_amount check (kind = 'discount' or (discount_type is null and amount > 0 and percent is null and max_discount is null and menu_item_ids is null))");
        $db->statement('alter table vouchers drop constraint vouchers_kind');
        $db->statement("alter table vouchers add constraint vouchers_kind check (kind in ('discount', 'cash'))");

        Schema::connection($this->connection)->table('vouchers', function (Blueprint $table) {
            $table->dropColumn('points_multiplier');
            $table->string('kind', 10)->default('discount')->change();
        });
    }
};
