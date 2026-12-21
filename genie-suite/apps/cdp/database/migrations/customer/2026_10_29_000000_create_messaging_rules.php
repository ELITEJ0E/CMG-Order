<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'customer';

    /**
     * Messaging Rules (slice 10, D10): each Tenant's quiet hours and frequency cap, kept at delivery with consent, so
     * every marketing SMS passes them whatever sent it. A Delivery over the cap is skipped, and says why.
     */
    public function up(): void
    {
        Schema::create('messaging_rules', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->unique();
            // Malaysian time. The window may run past midnight (22:00 to 09:00).
            $table->time('quiet_from');
            $table->time('quiet_until');
            // At most cap_messages marketing SMS per Member in any cap_days days.
            $table->unsignedSmallInteger('cap_messages');
            $table->unsignedSmallInteger('cap_days');
            // The CDP user who last saved them (no foreign key across databases).
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestampsTz();
        });

        Schema::table('sms_deliveries', function (Blueprint $table) {
            // Why a skipped Delivery was skipped: no_consent or capped.
            $table->string('skip_reason', 20)->nullable()->after('status');
            // A queued Delivery its job found inside the quiet hours waits until then; sms:release-held queues it again.
            $table->timestampTz('held_until')->nullable()->after('queued_at');
            $table->index(['status', 'held_until']);
            // The Tenant-wide cap counts a Member's recent marketing SMS.
            $table->index(['member_id', 'status', 'sent_at']);
        });
    }

    public function down(): void
    {
        Schema::table('sms_deliveries', function (Blueprint $table) {
            $table->dropIndex(['member_id', 'status', 'sent_at']);
            $table->dropIndex(['status', 'held_until']);
            $table->dropColumn(['skip_reason', 'held_until']);
        });

        Schema::dropIfExists('messaging_rules');
    }
};
