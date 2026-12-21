<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One data grant (ADR-042): what lets the AI Engine read one Tenant's cards
 * from /api/ai/v1 while it answers one Question or writes one Daily Brief.
 * It belongs to that call's API call row, so the reads behind an Answer can
 * be listed; real foreign keys, not a morph, so the row can't dangle. A grant
 * with no call was issued by hand (`ai:grant`), for the AI Engine to test with.
 * Only the token's SHA-256 is kept; the token itself is handed to the AI
 * Engine once. The entitlements are the ones held when the grant was issued.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_data_grants', function (Blueprint $table) {
            $table->id();
            $table->char('token_hash', 64)->unique();
            $table->bigInteger('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            // Null for a Daily Brief, which no user asks for.
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            // The call it serves: a Question's or a Daily Brief's; neither when issued by hand.
            $table->foreignId('chatbot_api_call_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('daily_brief_api_call_id')->nullable()->constrained()->cascadeOnDelete();
            $table->jsonb('entitlements');
            $table->timestampTz('expires_at');
            $table->timestampTz('revoked_at')->nullable();
            $table->timestampsTz();

            $table->index('expires_at');
        });

        DB::statement('alter table ai_data_grants add constraint ai_data_grants_one_call
            check (num_nonnulls(chatbot_api_call_id, daily_brief_api_call_id) <= 1)');
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_data_grants');
    }
};
