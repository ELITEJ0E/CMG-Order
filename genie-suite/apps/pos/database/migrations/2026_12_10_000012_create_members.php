<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Members through the CDP (B11).
     *
     * An order's member is in its document (`member`: the CDP's member ID, or the fact of a capture) and, for finding a
     * member's orders, in `orders.member_id`. An offline capture's phone, name and email are kept apart, encrypted,
     * only until the CDP has the order. The events for the CDP wait in a transactional outbox, written with the order.
     */
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            // The CDP's member ID; null for none, or a capture the CDP has not made a member yet.
            $table->uuid('member_id')->nullable()->index();
        });

        Schema::create('member_captures', function (Blueprint $table) {
            $table->uuid('order_id')->primary();
            $table->bigInteger('tenant_id')->index();
            // The MemberCaptured that took it.
            $table->uuid('command_id');
            // Encrypted, and the row deleted once the CDP has the order.
            $table->text('phone');
            $table->text('first_name')->nullable();
            $table->text('email')->nullable();
            // {sms, email, whatsapp}: what the customer agreed to be messaged by.
            $table->jsonb('consent');
            // The staff member who asked: the command's.
            $table->uuid('asked_by');
            $table->timestampTz('captured_at');
            $table->timestampsTz();

            $table->foreign(['tenant_id', 'order_id'])->references(['tenant_id', 'id'])->on('orders')->cascadeOnDelete();
        });

        Schema::create('cdp_outbox', function (Blueprint $table) {
            // The delivery order.
            $table->id();
            $table->bigInteger('tenant_id')->index();
            // The CDP's dedupe key: a UUIDv7 made when queued.
            $table->uuid('event_id')->unique();
            // OrderCompleted, OrderRefunded.
            $table->string('event_type', 40);
            $table->uuid('order_id');
            $table->integer('order_version');
            $table->uuid('refund_id')->nullable();
            $table->timestampTz('occurred_at');
            // The event's data, with no personal data: a capture's member is {"capture": "<command_id>"}.
            $table->jsonb('payload');
            // OrderCompleted only: sha256 of its data without order_version, to queue a new one only when it changed.
            $table->char('fingerprint', 64)->nullable();
            // App\Outbox\OutboxStatus (App\Cdp\OutboxStatus before B14a).
            $table->string('status', 20);
            $table->integer('attempts')->default(0);
            $table->timestampTz('next_attempt_at');
            // 7 days after it was queued (or put back by pos:cdp-outbox-retry): then it is given up, `failed`.
            $table->timestampTz('give_up_at');
            // A code and a status, never a body.
            $table->text('last_error')->nullable();
            $table->timestampTz('delivered_at')->nullable();
            $table->timestampsTz();

            $table->index(['status', 'next_attempt_at']);
            $table->index(['order_id', 'id']);
            $table->foreign(['tenant_id', 'order_id'])->references(['tenant_id', 'id'])->on('orders')->cascadeOnDelete();
        });

        // Orders from before B11 have no member.
        DB::statement(<<<'SQL'
            UPDATE orders SET document = document || '{"member": null}'::jsonb
            SQL);
    }

    public function down(): void
    {
        DB::statement(<<<'SQL'
            UPDATE orders SET document = document - 'member'
            SQL);
        Schema::dropIfExists('cdp_outbox');
        Schema::dropIfExists('member_captures');
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['member_id']);
            $table->dropColumn('member_id');
        });
    }
};
