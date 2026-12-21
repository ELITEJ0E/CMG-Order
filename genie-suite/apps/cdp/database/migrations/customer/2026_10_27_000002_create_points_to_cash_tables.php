<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'customer';

    /**
     * Points-to-cash (slice 13b): each Tenant turns it on in its programme, and a Member authorises each spend with
     * a one-time code. The points are held as a reservation whose `pos_order_id` is the mini program order's ID,
     * which its POS Order takes when the order is completed (ADR-029).
     */
    public function up(): void
    {
        Schema::table('loyalty_programme_versions', function (Blueprint $table) {
            // Members may spend points as a cash discount on mini program orders (D6).
            $table->boolean('points_to_cash')->default(false);
        });

        Schema::create('otp_challenges', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedBigInteger('tenant_id');
            // The Member the code was sent to. No phone is kept.
            $table->uuid('member_id');
            // points_to_cash.
            $table->string('purpose', 30);
            // What the code authorises, e.g. {order_id, outlet_id, amount_due, points}.
            $table->jsonb('payload');
            // HMAC-SHA256 of the challenge's ID and the code, under the app key.
            $table->char('code_hash', 64);
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestampTz('expires_at');
            // Verified, or ended by a newer challenge for the same Member and purpose.
            $table->timestampTz('used_at')->nullable();
            $table->timestampTz('created_at');

            $table->unique(['tenant_id', 'id']);
            $table->foreign(['tenant_id', 'member_id'])->references(['tenant_id', 'id'])->on('members');
            $table->index(['tenant_id', 'member_id', 'purpose']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('otp_challenges');

        Schema::table('loyalty_programme_versions', function (Blueprint $table) {
            $table->dropColumn('points_to_cash');
        });
    }
};
