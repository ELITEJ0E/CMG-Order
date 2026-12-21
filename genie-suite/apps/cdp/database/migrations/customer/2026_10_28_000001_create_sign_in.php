<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'customer';

    /**
     * Sign-in (ADR-030): a customer proves their phone with a code, which may be sent to a phone that is not a Member
     * yet. The Member's phone is then recorded as verified.
     */
    public function up(): void
    {
        Schema::table('otp_challenges', function (Blueprint $table) {
            // The phone the code was sent to, normalised: a Sign-in's may be no Member's yet, and signs them up.
            // Kept for a day, as the challenge is.
            $table->string('phone', 15)->nullable()->after('tenant_id');
            // None for a Sign-in to a phone that is no Member's yet.
            $table->uuid('member_id')->nullable()->change();
            $table->index(['tenant_id', 'phone', 'purpose']);
        });

        Schema::table('members', function (Blueprint $table) {
            // When a code sent to the phone was last right: a Sign-in or a points-to-cash spend.
            $table->timestampTz('phone_verified_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('members', function (Blueprint $table) {
            $table->dropColumn('phone_verified_at');
        });

        Schema::table('otp_challenges', function (Blueprint $table) {
            $table->dropIndex(['tenant_id', 'phone', 'purpose']);
            $table->dropColumn('phone');
            $table->uuid('member_id')->nullable(false)->change();
        });
    }
};
