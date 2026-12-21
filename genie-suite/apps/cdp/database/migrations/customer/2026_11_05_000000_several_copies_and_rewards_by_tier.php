<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'customer';

    /**
     * Slice 13e (review-log group C): a Member may hold several unused copies of a Voucher, bought with points or
     * issued (R12, D2), and several Rewards may sell one Voucher, each limited to some Tiers (R14).
     */
    public function up(): void
    {
        DB::statement('drop index member_vouchers_one_unused');

        Schema::table('rewards', function (Blueprint $table) {
            $table->dropUnique(['tenant_id', 'voucher_id']);
            $table->index(['tenant_id', 'voucher_id']);
            // Tier codes of the loyalty programme whose Members can exchange it; null for every Member (D8).
            $table->jsonb('tiers')->nullable();
        });
    }

    /**
     * Fails once a Member holds two unused copies of a Voucher, or two Rewards sell one.
     */
    public function down(): void
    {
        Schema::table('rewards', function (Blueprint $table) {
            $table->dropColumn('tiers');
            $table->dropIndex(['tenant_id', 'voucher_id']);
            $table->unique(['tenant_id', 'voucher_id']);
        });

        DB::statement("create unique index member_vouchers_one_unused on member_vouchers (tenant_id, voucher_id, member_id) where status = 'unused'");
    }
};
