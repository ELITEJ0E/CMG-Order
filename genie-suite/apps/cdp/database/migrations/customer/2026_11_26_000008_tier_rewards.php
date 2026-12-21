<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tier rewards (CDP HITL 40, group C6): the Vouchers the loyalty engine gives a Member on their tier, on reaching it,
 * in their birthday month and each month. A row is a reward given, once in its time: the tier change it was for, the
 * year, or the month. The unique key is what makes each given once, whatever runs twice. The tiers' rewards and perks
 * are in the programme versions' `tiers` JSON, so no column is added there.
 */
return new class extends Migration
{
    protected $connection = 'customer';

    public function up(): void
    {
        Schema::connection($this->connection)->create('tier_rewards', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->uuid('member_id');
            // up | birthday | monthly
            $table->string('kind', 20);
            // Its time: `change:{id}` of the tier change for up, `2026` for birthday, `2026-11` for monthly.
            $table->string('period', 40);
            // The tier code it was given at, and the Voucher, as they were.
            $table->string('tier', 30);
            $table->unsignedBigInteger('voucher_id');
            $table->uuid('member_voucher_id');
            $table->timestampTz('given_at');

            $table->unique(['tenant_id', 'member_id', 'kind', 'period']);
            $table->foreign(['tenant_id', 'member_id'])->references(['tenant_id', 'id'])->on('members');
            $table->foreign('member_voucher_id')->references('id')->on('member_vouchers');
            $table->index(['tenant_id', 'kind', 'period']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->dropIfExists('tier_rewards');
    }
};
