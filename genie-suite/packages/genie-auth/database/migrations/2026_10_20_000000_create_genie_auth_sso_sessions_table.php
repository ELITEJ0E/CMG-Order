<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * App sessions started through SSO, keyed by a random key kept in the app session. Back-channel logout deletes
     * rows by Keycloak session (sid) or user (subject); a session whose row is gone is ended on its next request.
     */
    public function up(): void
    {
        Schema::create('genie_auth_sso_sessions', function (Blueprint $table) {
            $table->string('key', 64)->primary();
            $table->string('sid')->nullable()->index();
            $table->string('subject')->index();
            $table->timestampTz('created_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('genie_auth_sso_sessions');
    }
};
