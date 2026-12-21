<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'customer';

    /**
     * HITL 45: a Reward may limit how many times one Member exchanges it, and the last day it can be exchanged, before
     * its Voucher's own. Null for no limit.
     */
    public function up(): void
    {
        Schema::table('rewards', function (Blueprint $table) {
            $table->unsignedSmallInteger('redemptions_per_member')->nullable();
            // In Malaysian time, as a Voucher's days.
            $table->date('redeem_until')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('rewards', function (Blueprint $table) {
            $table->dropColumn(['redemptions_per_member', 'redeem_until']);
        });
    }
};
