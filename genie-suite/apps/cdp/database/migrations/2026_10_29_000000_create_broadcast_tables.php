<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * SMS Templates and Broadcasts (slice 9). Who got each message, and what became of it, is the Customer API's
     * (`sms_deliveries` in genie_cdp_customer, D9): a Broadcast here says what was sent, to which Segment, by whom.
     */
    public function up(): void
    {
        Schema::create('sms_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained();
            $table->string('name', 100);
            // Staff's text, with `{brand}` for the Tenant's name. `RM0` and the opt-out line are added at send.
            $table->string('body', 500);
            $table->timestampTz('archived_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->timestampsTz();

            $table->index(['tenant_id', 'archived_at']);
        });

        DB::statement('create unique index sms_templates_tenant_name_unique on sms_templates (tenant_id, lower(name)) where archived_at is null');

        Schema::create('broadcasts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained();
            $table->foreignId('segment_id')->constrained();
            // The rules it went to: the Segment's latest version at the send.
            $table->foreignId('segment_version_id')->constrained();
            $table->foreignId('sms_template_id')->constrained();
            // The message as sent, `RM0` and the opt-out line included: a later edit to the template changes nothing.
            $table->string('text', 500);
            $table->string('encoding', 10);
            // The Closed Day the Segment's Members were found as of.
            $table->date('facts_as_of');
            // Members in the Segment then; those without SMS consent at the send are skipped by the Customer API.
            $table->unsignedInteger('recipients');
            $table->foreignId('sent_by')->constrained('users');
            $table->timestampTz('sent_at');

            $table->index(['tenant_id', 'sent_at']);
        });

        // Who sent what, and when, never changes (U2). refuse_change() comes with the Segment tables.
        DB::statement('create trigger broadcasts_never_change before update or delete on broadcasts for each row execute function refuse_change()');
    }

    public function down(): void
    {
        Schema::dropIfExists('broadcasts');
        Schema::dropIfExists('sms_templates');
    }
};
