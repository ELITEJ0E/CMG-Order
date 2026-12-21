<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A POST under its Idempotency-Key, and the response it got, kept for 72 hours (plan C7, as the CDP's POS API):
     * RequireIdempotencyKey.
     */
    public function up(): void
    {
        Schema::create('idempotency_keys', function (Blueprint $table) {
            $table->id();
            $table->bigInteger('tenant_id');
            $table->string('key');
            // sha256 of the method, path and body: the same key with another request is a conflict.
            $table->char('request_hash', 64);
            // Null while the first request is still running.
            $table->unsignedSmallInteger('response_status')->nullable();
            $table->string('response_content_type')->nullable();
            $table->text('response_body')->nullable();
            $table->timestampTz('created_at');
            $table->timestampTz('completed_at')->nullable();

            $table->unique(['tenant_id', 'key']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('idempotency_keys');
    }
};
