<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * WhatsApp, a channel as SMS and push are (CDP prototype v1.1, K2b): a Broadcast's WhatsApp message, the approved
 * template version it sends with what fills each blank, and one Delivery per Member. A Delivery costs only once
 * delivered; one that fails says why, and a number not on WhatsApp is handed to the send's next channel (ADR-046).
 */
return new class extends Migration
{
    protected $connection = 'customer';

    public function up(): void
    {
        $schema = Schema::connection($this->connection);

        $schema->create('whatsapp_messages', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            // The CDP's Broadcast (no foreign key across databases).
            $table->unsignedBigInteger('broadcast_id')->nullable();
            // The CDP's template version it sends, and Meta's name and language for the template.
            $table->unsignedBigInteger('template_version_id');
            $table->string('template_name', 100);
            $table->string('language', 10);
            // The version's content, as approved: what the Fake phone shows, and what a Delivery's text was.
            $table->jsonb('content');
            // What fills each blank: {first_name: {source: "first_name", fallback: "there"}, ...}.
            $table->jsonb('fills');
            // The Offer Issue whose Voucher copies fill {{voucher_name}} and {{voucher_expiry}}.
            $table->unsignedBigInteger('offer_issue_id')->nullable();
            $table->string('next_channel', 10)->nullable();
            $table->timestampTz('created_at');

            $table->unique('broadcast_id');
        });

        $schema->create('whatsapp_deliveries', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->foreignId('whatsapp_message_id')->constrained();
            $table->uuid('member_id')->nullable();
            // queued, sending, sent, delivered, failed, skipped.
            $table->string('status', 10);
            // Why it was skipped: no_consent, capped.
            $table->string('skip_reason', 20)->nullable();
            // Why it failed: marketing_limit, not_on_whatsapp, wrong_number, other; and Meta's words.
            $table->string('failure_reason', 20)->nullable();
            $table->string('failure', 200)->nullable();
            // Handed to the send's next channel (ADR-046).
            $table->boolean('handed_on')->default(false);
            $table->string('gateway', 20)->nullable();
            $table->string('provider_message_id', 100)->nullable();
            // Sen for the message once delivered, on the gateway that took it.
            $table->decimal('rate', 8, 4)->nullable();
            $table->timestampTz('queued_at');
            // Held for the quiet hours, or for the account's daily limit, until then.
            $table->timestampTz('held_until')->nullable();
            $table->timestampTz('claimed_at')->nullable();
            $table->timestampTz('sent_at')->nullable();
            $table->timestampTz('delivered_at')->nullable();
            $table->timestampTz('failed_at')->nullable();
            $table->timestampTz('updated_at')->useCurrent();

            // A retried job never sends one message twice to a Member.
            $table->unique(['whatsapp_message_id', 'member_id']);
            $table->foreign(['tenant_id', 'member_id'])->references(['tenant_id', 'id'])->on('members');
            $table->index(['whatsapp_message_id', 'status']);
            $table->index(['gateway', 'provider_message_id']);
            $table->index(['member_id', 'sent_at']);
            $table->index(['tenant_id', 'sent_at']);
            $table->index(['status', 'held_until']);
        });

        // Deliveries change in bulk, through the query builder: the database keeps updated_at, for the warehouse.
        DB::connection($this->connection)->statement(
            'create trigger whatsapp_deliveries_touch before update on whatsapp_deliveries for each row execute function touch_updated_at()'
        );
    }

    public function down(): void
    {
        $schema = Schema::connection($this->connection);
        $schema->dropIfExists('whatsapp_deliveries');
        $schema->dropIfExists('whatsapp_messages');
    }
};
