<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'customer';

    /**
     * When a job claimed a Delivery to send it, so one left at `sending` by a worker that died can be failed by
     * `sms:fail-stuck` rather than count against the Member's frequency cap for ever (slice 9's follow-up).
     */
    public function up(): void
    {
        Schema::table('sms_deliveries', function (Blueprint $table) {
            $table->timestampTz('claimed_at')->nullable()->after('held_until');
            $table->index(['status', 'claimed_at']);
        });

        // Those already sending were last changed when they were claimed.
        DB::connection($this->connection)->statement("update sms_deliveries set claimed_at = updated_at where status = 'sending'");
    }

    public function down(): void
    {
        Schema::table('sms_deliveries', function (Blueprint $table) {
            $table->dropIndex(['status', 'claimed_at']);
            $table->dropColumn('claimed_at');
        });
    }
};
