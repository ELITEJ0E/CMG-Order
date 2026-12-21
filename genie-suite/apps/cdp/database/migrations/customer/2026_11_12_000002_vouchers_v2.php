<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'customer';

    /**
     * Vouchers v2 (ADR-041): a Voucher is a discount voucher, off the bill before tax, or a cash voucher, a payment
     * method used after tax. It has a status (draft, active, paused, ended), caps on its copies in total and per
     * Member, a validity counted from fixed dates or from each copy's issue, and, for a discount, the menu items it
     * applies to. Each copy keeps its own last day. Orders record what cash vouchers paid, and each Tenant has its
     * Voucher settings.
     */
    public function up(): void
    {
        Schema::table('vouchers', function (Blueprint $table) {
            // discount or cash. Existing Vouchers are discounts.
            $table->string('kind', 10)->default('discount')->after('description');
            // draft, active, paused or ended. Existing Vouchers are active, or ended when they were.
            $table->string('status', 10)->default('active')->after('kind');
            // The most copies ever issued, and the most one Member is given; null for no cap.
            $table->unsignedInteger('cap_total')->nullable();
            $table->unsignedInteger('cap_per_member')->nullable();
            // fixed (valid_from to valid_until), days (each copy for validity_days from its issue) or month_end (each
            // copy until the end of the month it was issued). For the last two, valid_until is the last day to issue.
            $table->string('validity', 10)->default('fixed');
            $table->unsignedSmallInteger('validity_days')->nullable();
            // A discount's menu items (the menu's item IDs); null for the whole bill.
            $table->jsonb('menu_item_ids')->nullable();
        });

        DB::statement("update vouchers set status = 'ended' where ended_at is not null");
        // A cash voucher's value is its amount: it has no discount type.
        DB::statement('alter table vouchers alter column discount_type drop not null');
        DB::statement("alter table vouchers add constraint vouchers_kind check (kind in ('discount', 'cash'))");
        DB::statement("alter table vouchers add constraint vouchers_status check (status in ('draft', 'active', 'paused', 'ended'))");
        DB::statement("alter table vouchers add constraint vouchers_cash_is_an_amount check (kind = 'discount' or (discount_type is null and amount > 0 and percent is null and max_discount is null and menu_item_ids is null))");
        DB::statement("alter table vouchers add constraint vouchers_validity check ((validity = 'days') = (validity_days is not null))");
        DB::statement('alter table vouchers add constraint vouchers_caps check ((cap_total is null or cap_total > 0) and (cap_per_member is null or cap_per_member > 0))');

        Schema::table('member_vouchers', function (Blueprint $table) {
            // The copy's own first and last days, in Malaysian time: the Voucher's, or counted from the issue.
            $table->date('valid_from')->nullable();
            $table->date('expires_on')->nullable();
        });

        DB::statement('update member_vouchers set valid_from = vouchers.valid_from, expires_on = vouchers.valid_until from vouchers where vouchers.id = member_vouchers.voucher_id');
        DB::statement('alter table member_vouchers alter column valid_from set not null');
        DB::statement('alter table member_vouchers alter column expires_on set not null');

        Schema::table('offer_issues', function (Blueprint $table) {
            // An Automation run's Members left out once the Voucher's total cap was reached, and those of any issue
            // left out as they had their per-Member limit of copies already.
            $table->unsignedInteger('capped')->default(0)->after('already_complete');
            $table->unsignedInteger('at_limit')->default(0)->after('capped');
        });

        Schema::table('pos_orders', function (Blueprint $table) {
            // In sen: what the cash vouchers held on the order paid.
            $table->unsignedBigInteger('cash_voucher_paid')->default(0)->after('collected');
        });

        // Order Payments (POS contract v0.8) gain the cash voucher's reservation (v0.9): a `cash_voucher` payment is a
        // CDP cash voucher, and names the reservation that held it; no other payment names one. A `cash_voucher` sent
        // under v0.8 was a paper voucher, with no reservation: it becomes `other`, named in its provider. Its event
        // keeps what was sent (ADR-036).
        DB::statement("update pos_order_payments set method = 'other', provider = coalesce(provider, 'Cash voucher') where method = 'cash_voucher'");
        Schema::table('pos_order_payments', function (Blueprint $table) {
            $table->uuid('reservation_id')->nullable()->after('amount');

            $table->foreign(['tenant_id', 'reservation_id'])->references(['tenant_id', 'id'])->on('reservations');
        });
        DB::statement("alter table pos_order_payments add constraint pos_order_payments_cash_voucher_reservation check ((method = 'cash_voucher') = (reservation_id is not null))");

        Schema::create('voucher_settings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->unique();
            // Whether a discount voucher can be used on an order that has a POS promotion.
            $table->boolean('with_promotions')->default(false);
            // Whether what cash vouchers paid earns points and counts toward Tiers.
            $table->boolean('points_on_cash_vouchers')->default(false);
            // Who is emailed when an Automation skips Members because a Voucher reached its cap.
            $table->jsonb('alert_emails')->default('[]');
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestampsTz();
        });

        Schema::create('voucher_cap_alerts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('voucher_id');
            // At most one alert per Voucher per Malaysian day.
            $table->date('alerted_on');
            $table->unsignedInteger('skipped');
            $table->timestampTz('created_at');

            $table->unique(['voucher_id', 'alerted_on']);
            $table->foreign(['tenant_id', 'voucher_id'])->references(['tenant_id', 'id'])->on('vouchers');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('voucher_cap_alerts');
        Schema::dropIfExists('voucher_settings');
        DB::statement('alter table pos_order_payments drop constraint pos_order_payments_cash_voucher_reservation');
        Schema::table('pos_order_payments', fn (Blueprint $table) => $table->dropForeign(['tenant_id', 'reservation_id']));
        Schema::table('pos_order_payments', fn (Blueprint $table) => $table->dropColumn('reservation_id'));
        Schema::table('pos_orders', fn (Blueprint $table) => $table->dropColumn('cash_voucher_paid'));
        Schema::table('offer_issues', fn (Blueprint $table) => $table->dropColumn(['capped', 'at_limit']));
        Schema::table('member_vouchers', fn (Blueprint $table) => $table->dropColumn(['valid_from', 'expires_on']));

        foreach (['vouchers_caps', 'vouchers_validity', 'vouchers_cash_is_an_amount', 'vouchers_status', 'vouchers_kind'] as $constraint) {
            DB::statement("alter table vouchers drop constraint {$constraint}");
        }

        DB::statement("delete from vouchers where kind = 'cash'");
        DB::statement('alter table vouchers alter column discount_type set not null');
        Schema::table('vouchers', fn (Blueprint $table) => $table->dropColumn(['kind', 'status', 'cap_total', 'cap_per_member', 'validity', 'validity_days', 'menu_item_ids']));
    }
};
