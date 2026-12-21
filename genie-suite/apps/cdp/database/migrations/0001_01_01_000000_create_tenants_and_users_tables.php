<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Copies of the Tenants and users Keycloak describes, made at sign-in (ADR-021, ADR-047). IDs are the Tenant
     * Organization's `tenant_id`, subjects Keycloak's; nothing here is created any other way, and no passwords are
     * stored.
     */
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table) {
            $table->unsignedBigInteger('id')->primary();
            $table->string('name');
            $table->timestampsTz();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('idp_subject')->unique();
            $table->foreignId('tenant_id')->constrained();
            $table->string('name');
            // Not unique: a copy of Keycloak's profile, which may move an email between users across sign-ins.
            $table->string('email')->index();
            $table->rememberToken();
            $table->timestampsTz();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('users');
        Schema::dropIfExists('tenants');
    }
};
