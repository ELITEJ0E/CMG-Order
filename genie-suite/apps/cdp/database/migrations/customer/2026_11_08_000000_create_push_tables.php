<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'customer';

    /**
     * Push (slice 9c): the phones the mobile app registers for each Member (D7), the pushes Broadcasting hands the
     * Customer API with one Delivery per Member (D10), and the Tenant's test accounts, which every test send goes to
     * (D16). Tokens never leave the Customer API.
     *
     * Devices and Deliveries change in bulk, through the query builder, so the database keeps their `updated_at`, which
     * the warehouse loads them by, as for SMS Deliveries.
     */
    public function up(): void
    {
        Schema::create('push_devices', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            // The Member signed in on it now, or last.
            $table->uuid('member_id');
            // The app's own ID for the phone, the same on every request from it.
            $table->string('device_id', 100);
            // android or ios.
            $table->string('platform', 10);
            // fcm or apns: which provider the token is for (D21). Android is always fcm.
            $table->string('provider', 10);
            // production or sandbox, for an APNs token; null for FCM.
            $table->string('environment', 10)->nullable();
            $table->text('token');
            // When the app last sent the token: at sign-in, on a new token, and monthly in the background (D20).
            $table->timestampTz('last_active_at');
            // Set by the weekly job at 60 days (stale), by a provider refusing the token (rejected), or on sign-out.
            $table->timestampTz('inactive_at')->nullable();
            $table->string('inactive_reason', 20)->nullable();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'device_id']);
            $table->unique(['tenant_id', 'provider', 'token']);
            $table->foreign(['tenant_id', 'member_id'])->references(['tenant_id', 'id'])->on('members');
            $table->index(['member_id', 'inactive_at']);
            $table->index(['inactive_at', 'last_active_at']);
        });

        Schema::create('push_messages', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            // The CDP's Broadcast (no foreign key across databases); null for a test send (D16).
            $table->unsignedBigInteger('broadcast_id')->nullable();
            // The CDP user who sent a test; null for a Broadcast.
            $table->unsignedBigInteger('test_by')->nullable();
            $table->string('title', 100);
            $table->string('body', 300);
            // Where tapping it leads (D15): voucher, profile or home.
            $table->string('opens', 10);
            $table->unsignedBigInteger('voucher_id')->nullable();
            $table->timestampTz('created_at');

            $table->unique('broadcast_id');
            $table->index(['tenant_id', 'test_by', 'created_at']);
        });

        Schema::create('push_deliveries', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->foreignId('push_message_id')->constrained();
            // The recipient; null for a test, which keeps only the masked phone of the test account it went to.
            $table->uuid('member_id')->nullable();
            $table->string('sent_to', 20)->nullable();
            // queued, sending, sent, failed, skipped. There is no delivered: no provider reports it (D10).
            $table->string('status', 10);
            $table->string('skip_reason', 20)->nullable();
            // The active devices it went to, and how many a provider accepted.
            $table->unsignedSmallInteger('devices')->nullable();
            $table->unsignedSmallInteger('accepted')->nullable();
            $table->string('failure', 200)->nullable();
            // An SMS was queued in its place (D11).
            $table->boolean('fallback_sms')->default(false);
            $table->timestampTz('queued_at');
            $table->timestampTz('held_until')->nullable();
            $table->timestampTz('claimed_at')->nullable();
            $table->timestampTz('sent_at')->nullable();
            $table->timestampTz('failed_at')->nullable();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['push_message_id', 'member_id']);
            $table->foreign(['tenant_id', 'member_id'])->references(['tenant_id', 'id'])->on('members');
            $table->index(['push_message_id', 'status']);
            $table->index(['status', 'claimed_at']);
            $table->index(['status', 'held_until']);
            // The frequency cap counts a Member's recent messages (D13).
            $table->index(['member_id', 'sent_at']);
        });

        Schema::create('test_accounts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->uuid('member_id');
            // The CDP user who added it.
            $table->unsignedBigInteger('added_by');
            $table->timestampTz('created_at');

            $table->unique(['tenant_id', 'member_id']);
            $table->foreign(['tenant_id', 'member_id'])->references(['tenant_id', 'id'])->on('members');
        });

        foreach (['push_devices', 'push_deliveries'] as $table) {
            DB::connection($this->connection)->statement(
                "create trigger {$table}_touch before update on {$table} for each row execute function touch_updated_at()"
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('test_accounts');
        Schema::dropIfExists('push_deliveries');
        Schema::dropIfExists('push_messages');
        Schema::dropIfExists('push_devices');
    }
};
