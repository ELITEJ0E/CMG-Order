<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Send to Test Members (CDP HITL 63, group B4): a copy put in a test account's Wallet is marked as a test, so its uses
 * count in no Voucher figure and it takes nothing from the Voucher's caps. The copy is marked, not the Member: a test
 * account removed later keeps its test uses out and its real ones in.
 */
return new class extends Migration
{
    protected $connection = 'customer';

    public function up(): void
    {
        Schema::table('member_vouchers', function (Blueprint $table) {
            $table->boolean('test')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('member_vouchers', fn (Blueprint $table) => $table->dropColumn('test'));
    }
};
