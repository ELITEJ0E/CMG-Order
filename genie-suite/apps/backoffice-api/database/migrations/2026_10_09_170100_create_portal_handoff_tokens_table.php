<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One-time, short-lived tokens used to auto-log an owner into the PORTAL right
 * after they onboard from the landing site. The landing/API issues a token; the
 * portal redeems it exactly once, then it is consumed.
 *
 * We store only a hash of the token, never the plaintext (same principle as
 * password/reset tokens). The plaintext is returned once to the browser for the
 * redirect to the portal.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('portal_handoff_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->timestamps();

            $table->index(['token_hash', 'consumed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('portal_handoff_tokens');
    }
};
