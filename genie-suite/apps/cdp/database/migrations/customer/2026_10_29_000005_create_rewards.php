<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'customer';

    /**
     * The reward shop (slice 13d, ADR-032): a Reward is one of the Tenant's Vouchers offered for points in the mobile
     * app. Exchanging one spends the points as a `redeem` entry linked to the copy it put in the Member's Wallet.
     */
    public function up(): void
    {
        Schema::create('rewards', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('voucher_id');
            // Shown to the customer in the shop; the Voucher's own when staff add it.
            $table->string('name', 100);
            $table->string('description', 500)->nullable();
            // Its price, spent at once on an exchange.
            $table->unsignedInteger('points');
            // In the shop. Staff turn it off to stop selling it; copies already exchanged stay usable.
            $table->boolean('active');
            // The CDP user (no foreign key across databases).
            $table->unsignedBigInteger('created_by');
            $table->timestampsTz();

            $table->unique(['tenant_id', 'id']);
            // One Reward per Voucher: a Member holds one unused copy of a Voucher (R12), so a second would sell the same.
            $table->unique(['tenant_id', 'voucher_id']);
            $table->foreign(['tenant_id', 'voucher_id'])->references(['tenant_id', 'id'])->on('vouchers');
            $table->index(['tenant_id', 'active', 'points']);
        });

        DB::statement('alter table rewards add constraint rewards_points_positive check (points > 0)');

        Schema::table('point_entries', function (Blueprint $table) {
            // On a Reward's exchange: the copy it put in the Member's Wallet.
            $table->uuid('member_voucher_id')->nullable();

            $table->foreign(['tenant_id', 'member_voucher_id'])->references(['tenant_id', 'id'])->on('member_vouchers');
        });
    }

    public function down(): void
    {
        Schema::table('point_entries', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'member_voucher_id']);
            $table->dropColumn('member_voucher_id');
        });

        Schema::dropIfExists('rewards');
    }
};
