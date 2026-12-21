<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * SSO users (ADR-021) are keyed by their Keycloak subject and have no local password.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('idp_subject')->nullable()->unique()->after('email');
            $table->string('password')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['idp_subject']);
            $table->dropColumn('idp_subject');
            $table->string('password')->nullable(false)->change();
        });
    }
};
