<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'customer';

    /**
     * Vouchers (slice 7): staff create one and issue it to a Segment, which puts a copy in each of its Members'
     * Wallets; the mobile app holds a copy on an order, and the order's `OrderCompleted` uses it. They are the Customer
     * API's, as they are Members' (ADR-025).
     */
    public function up(): void
    {
        Schema::create('vouchers', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('name', 100);
            // Shown to the customer in the app.
            $table->string('description', 500)->nullable();
            // The terms, fixed once the Voucher is first issued (D9). amount: `amount` sen off; percent: `percent`
            // off, at most `max_discount` sen when set.
            $table->string('discount_type', 10);
            $table->unsignedInteger('amount')->nullable();
            $table->unsignedSmallInteger('percent')->nullable();
            $table->unsignedInteger('max_discount')->nullable();
            // In sen, on the amount due; 0 for none.
            $table->unsignedInteger('min_spend');
            // Inclusive, in Malaysian time.
            $table->date('valid_from');
            $table->date('valid_until');
            // Null for any: Genie POS outlet IDs, order types, ISO days of the week (1 is Monday), and a time of day.
            $table->jsonb('outlet_ids')->nullable();
            $table->jsonb('order_types')->nullable();
            $table->jsonb('days')->nullable();
            $table->time('starts_at')->nullable();
            $table->time('ends_at')->nullable();
            // Ended: no longer issued, and its unused copies can no longer be held.
            $table->timestampTz('ended_at')->nullable();
            $table->timestampTz('first_issued_at')->nullable();
            // The CDP user (no foreign key across databases).
            $table->unsignedBigInteger('created_by');
            $table->timestampsTz();

            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'ended_at']);
        });

        Schema::create('voucher_issues', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('voucher_id');
            // The CDP's Segment and its version, the CDP user who issued it, and the Closed Day its Members are as of
            // (no foreign keys across databases). The Segment's name is kept as it was, as the Customer API does not
            // read the CDP's Segments.
            $table->unsignedBigInteger('segment_id');
            $table->unsignedBigInteger('segment_version_id');
            $table->string('segment_name', 200);
            $table->date('facts_as_of');
            $table->unsignedBigInteger('issued_by');
            // The Segment's Members, the copies issued, and the Members skipped as they still held an unused copy.
            $table->unsignedInteger('members');
            $table->unsignedInteger('issued');
            $table->unsignedInteger('already_held');
            $table->timestampTz('issued_at');

            $table->unique(['tenant_id', 'id']);
            $table->foreign(['tenant_id', 'voucher_id'])->references(['tenant_id', 'id'])->on('vouchers');
            $table->index(['tenant_id', 'voucher_id']);
        });

        Schema::create('member_vouchers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('voucher_id');
            $table->uuid('member_id');
            $table->unsignedBigInteger('voucher_issue_id');
            // unused or used.
            $table->string('status', 10);
            $table->timestampTz('issued_at');
            $table->timestampTz('used_at')->nullable();
            // The reservation whose order used it.
            $table->uuid('reservation_id')->nullable();

            $table->unique(['tenant_id', 'id']);
            $table->foreign(['tenant_id', 'voucher_id'])->references(['tenant_id', 'id'])->on('vouchers');
            $table->foreign(['tenant_id', 'member_id'])->references(['tenant_id', 'id'])->on('members');
            $table->foreign(['tenant_id', 'voucher_issue_id'])->references(['tenant_id', 'id'])->on('voucher_issues');
            $table->index(['tenant_id', 'member_id', 'status']);
            $table->index(['voucher_id', 'status']);
        });

        // A Member holds at most one unused copy of a Voucher (D8).
        DB::statement("create unique index member_vouchers_one_unused on member_vouchers (tenant_id, voucher_id, member_id) where status = 'unused'");

        Schema::table('reservations', function (Blueprint $table) {
            $table->uuid('member_voucher_id')->nullable();

            $table->foreign(['tenant_id', 'member_voucher_id'])->references(['tenant_id', 'id'])->on('member_vouchers');
        });

        // One Voucher held on an order (D7), and a copy held on one order at a time. Only holds: a confirmation always
        // wins (P3), even of a hold another took the place of.
        DB::statement("create unique index reservations_one_voucher_held_per_order on reservations (tenant_id, pos_order_id) where kind = 'voucher' and status = 'held'");
        DB::statement("create unique index reservations_one_hold_per_member_voucher on reservations (member_voucher_id) where status = 'held'");
    }

    public function down(): void
    {
        DB::statement('drop index reservations_one_hold_per_member_voucher');
        DB::statement('drop index reservations_one_voucher_held_per_order');
        DB::table('reservations')->where('kind', 'voucher')->delete();

        Schema::table('reservations', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'member_voucher_id']);
            $table->dropColumn('member_voucher_id');
        });

        Schema::dropIfExists('member_vouchers');
        Schema::dropIfExists('voucher_issues');
        Schema::dropIfExists('vouchers');
    }
};
