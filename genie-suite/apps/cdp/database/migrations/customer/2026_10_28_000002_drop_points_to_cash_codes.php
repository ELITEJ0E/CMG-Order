<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'customer';

    /**
     * Spending points takes no code since ADR-031: a code only signs in, so it authorises nothing more than its
     * phone. Open points codes are of no use any more, and every code left was sent to a phone.
     */
    public function up(): void
    {
        DB::connection($this->connection)->table('otp_challenges')->where('purpose', 'points_to_cash')->orWhereNull('phone')->delete();

        Schema::table('otp_challenges', function (Blueprint $table) {
            $table->dropColumn('payload');
            $table->string('phone', 15)->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('otp_challenges', function (Blueprint $table) {
            $table->string('phone', 15)->nullable()->change();
            // What the code authorised, e.g. {order_id, outlet_id, amount_due, points}.
            $table->jsonb('payload')->default('{}');
        });
    }
};
