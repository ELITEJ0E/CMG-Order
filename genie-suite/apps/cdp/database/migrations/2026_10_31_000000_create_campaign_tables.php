<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Campaigns and Automations (slice 10). A Campaign issues a Voucher and/or sends an SMS to a Segment version, now
     * or later, and keeps who it went to (the Audience Snapshot). An Automation does the same for each Member a
     * Member Moment names. The Voucher Issues and Deliveries are the Customer API's, keyed by these rows' IDs.
     */
    public function up(): void
    {
        Schema::create('campaigns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained();
            $table->string('name', 120);
            $table->foreignId('segment_id')->constrained();
            // The version pinned when it was scheduled (D8).
            $table->foreignId('segment_version_id')->constrained();
            // The Customer API's Voucher (no foreign key across databases). At least one of it and the template.
            $table->unsignedBigInteger('voucher_id')->nullable();
            $table->foreignId('sms_template_id')->nullable()->constrained();
            $table->timestampTz('send_at');
            // scheduled, sending, sent, cancelled, failed.
            $table->string('status', 10);
            $table->string('failure', 300)->nullable();
            // Set once the Audience Snapshot is taken: the Closed Day its Members are as of, and how many.
            $table->date('facts_as_of')->nullable();
            $table->unsignedInteger('recipients')->nullable();
            // The Customer API's Voucher Issue, once the Voucher is in the Wallets (D6).
            $table->unsignedBigInteger('voucher_issue_id')->nullable();
            $table->foreignId('scheduled_by')->constrained('users');
            $table->foreignId('cancelled_by')->nullable()->constrained('users');
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('finished_at')->nullable();
            $table->timestampsTz();

            $table->index(['status', 'send_at']);
            $table->index(['tenant_id', 'send_at']);
        });

        // The Audience Snapshot: written once, at the send, and never changed.
        Schema::create('campaign_audiences', function (Blueprint $table) {
            $table->foreignId('campaign_id')->constrained();
            $table->uuid('member_id');

            $table->primary(['campaign_id', 'member_id']);
        });

        Schema::create('automations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained();
            $table->string('name', 120);
            // joined, first_visit, birthday or lapsed; fixed once it has fired.
            $table->string('trigger', 20);
            $table->unsignedBigInteger('voucher_id')->nullable();
            $table->foreignId('sms_template_id')->nullable()->constrained();
            // Fires for a Member at most once in this many days; null for no cap of its own.
            $table->unsignedSmallInteger('cap_days')->nullable();
            // Null while paused. It acts only on Moments after moment_cursor, set when it is switched on (D14).
            $table->timestampTz('active_since')->nullable();
            $table->unsignedBigInteger('moment_cursor')->default(0);
            $table->timestampTz('first_fired_at')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestampsTz();

            $table->index(['tenant_id', 'trigger']);
        });

        // One batch of an Automation's Moments, delivered together: the Voucher first, then the SMS.
        Schema::create('automation_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained();
            $table->foreignId('automation_id')->constrained();
            // The Moments read, the Members it fired for, and those left out as stale (D14) or under its cap.
            $table->unsignedInteger('moments');
            $table->unsignedInteger('members');
            $table->unsignedInteger('stale');
            $table->unsignedInteger('capped');
            // The Automation's Voucher and template when the run was taken: a change applies from the next run (D14).
            $table->unsignedBigInteger('voucher_id')->nullable();
            $table->foreignId('sms_template_id')->nullable()->constrained();
            $table->unsignedBigInteger('voucher_issue_id')->nullable();
            // Why nothing more was delivered: its Voucher had ended, or its SMS no longer fitted.
            $table->string('failure', 300)->nullable();
            $table->timestampTz('delivered_at')->nullable();
            $table->timestampTz('created_at');

            $table->index(['automation_id', 'created_at']);
            $table->index('delivered_at');
        });

        Schema::create('automation_firings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained();
            $table->foreignId('automation_id')->constrained();
            $table->foreignId('automation_run_id')->constrained();
            // The Customer API's Member Moment and Member (no foreign keys across databases).
            $table->unsignedBigInteger('moment_id');
            $table->uuid('member_id');
            $table->date('occurred_on');
            $table->timestampTz('fired_at');

            // An Automation fires once for a Moment, whatever retries.
            $table->unique(['automation_id', 'moment_id']);
            // Its own cap looks back at a Member's firings.
            $table->index(['automation_id', 'member_id', 'fired_at']);
        });

        // A Broadcast is now a Campaign's SMS or an Automation run's; staff's own from slice 9 keep their Segment.
        Schema::table('broadcasts', function (Blueprint $table) {
            $table->unsignedBigInteger('segment_id')->nullable()->change();
            $table->unsignedBigInteger('segment_version_id')->nullable()->change();
            $table->date('facts_as_of')->nullable()->change();
            $table->unsignedBigInteger('sent_by')->nullable()->change();
            $table->foreignId('campaign_id')->nullable()->unique()->constrained();
            $table->foreignId('automation_run_id')->nullable()->unique()->constrained();
        });

        foreach (['campaign_audiences', 'automation_firings'] as $table) {
            DB::statement("create trigger {$table}_never_change before update or delete on {$table} for each row execute function refuse_change()");
        }
    }

    public function down(): void
    {
        Schema::table('broadcasts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('automation_run_id');
            $table->dropConstrainedForeignId('campaign_id');
        });
        Schema::dropIfExists('automation_firings');
        Schema::dropIfExists('automation_runs');
        Schema::dropIfExists('automations');
        Schema::dropIfExists('campaign_audiences');
        Schema::dropIfExists('campaigns');
    }
};
