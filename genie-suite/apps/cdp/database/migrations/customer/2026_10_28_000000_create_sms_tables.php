<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'customer';

    /**
     * SMS delivery (slice 9, D9): the Customer API sends what Broadcasting hands it, to Members who consent at the
     * send, and tracks each one. No phone is kept for a Member: it is read from the Member when the job sends.
     */
    public function up(): void
    {
        Schema::create('sms_messages', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            // The CDP's Broadcast (no foreign key across databases); null for a staff test send (D13).
            $table->unsignedBigInteger('broadcast_id')->nullable();
            // The CDP user who sent a test; null for a Broadcast.
            $table->unsignedBigInteger('test_by')->nullable();
            // The final text, `RM0` and the opt-out line included.
            $table->text('text');
            // ascii or unicode.
            $table->string('encoding', 10);
            $table->timestampTz('created_at');

            $table->unique('broadcast_id');
            $table->index(['tenant_id', 'test_by', 'created_at']);
        });

        Schema::create('sms_deliveries', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->foreignId('sms_message_id')->constrained();
            // The recipient; null for a test, which keeps only the masked number it went to.
            $table->uuid('member_id')->nullable();
            $table->string('sent_to', 20)->nullable();
            // queued, sending, sent, delivered, failed, skipped (no consent at the send).
            $table->string('status', 10);
            $table->string('gateway', 20)->nullable();
            $table->string('provider_message_id', 100)->nullable();
            $table->string('failure', 200)->nullable();
            $table->unsignedTinyInteger('parts')->nullable();
            // Sen per part on the gateway that took it (D8).
            $table->decimal('rate', 8, 4)->nullable();
            $table->timestampTz('queued_at');
            $table->timestampTz('sent_at')->nullable();
            $table->timestampTz('delivered_at')->nullable();
            $table->timestampTz('failed_at')->nullable();

            // A retried job never sends one message twice to a Member.
            $table->unique(['sms_message_id', 'member_id']);
            $table->foreign(['tenant_id', 'member_id'])->references(['tenant_id', 'id'])->on('members');
            $table->index(['sms_message_id', 'status']);
            $table->index(['gateway', 'provider_message_id']);
            // A STOP reply finds the Member's latest Broadcast (D10).
            $table->index(['member_id', 'sent_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sms_deliveries');
        Schema::dropIfExists('sms_messages');
    }
};
