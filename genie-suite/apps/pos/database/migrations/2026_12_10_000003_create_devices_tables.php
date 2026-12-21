<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The devices paired to a counter, and the one-time codes that pair them. Neither keeps a secret in the clear:
     * only the SHA-256 of the device token and of the pairing code.
     */
    public function up(): void
    {
        Schema::create('devices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->bigInteger('tenant_id');
            $table->uuid('outlet_id');
            $table->uuid('counter_id');
            $table->string('name', 100);
            $table->char('token_hash', 64)->unique();
            $table->timestampTz('paired_at');
            $table->timestampTz('last_seen_at')->nullable();
            $table->timestampTz('revoked_at')->nullable();
            $table->string('app_version', 50)->nullable();
            $table->string('platform', 50)->nullable();

            $table->index(['outlet_id', 'paired_at']);
            $table->foreign(['tenant_id', 'outlet_id'])->references(['tenant_id', 'id'])->on('outlets');
            $table->foreign(['tenant_id', 'counter_id'])->references(['tenant_id', 'id'])->on('counters');
        });

        Schema::create('device_pairings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->bigInteger('tenant_id');
            $table->uuid('outlet_id');
            $table->uuid('counter_id');
            $table->char('code_hash', 64)->unique();
            $table->timestampTz('expires_at');
            $table->timestampTz('used_at')->nullable();
            // The device the code paired, and the hash of the pairing request (its Idempotency-Key and body), so a
            // retry of that request before the code expires gets the device again rather than a refusal.
            $table->uuid('device_id')->nullable();
            $table->char('request_hash', 64)->nullable();
            $table->timestampTz('created_at');

            $table->foreign(['tenant_id', 'outlet_id'])->references(['tenant_id', 'id'])->on('outlets');
            $table->foreign(['tenant_id', 'counter_id'])->references(['tenant_id', 'id'])->on('counters');
            $table->foreign('device_id')->references('id')->on('devices');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('device_pairings');
        Schema::dropIfExists('devices');
    }
};
