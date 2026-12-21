<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Do Not Direct Market (HITL 10a): staff withdraw every channel at the Member's request, recorded with the staff user
 * and how the request came in.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('member_consents', function (Blueprint $table) {
            // For source `staff_request`: the staff user's copy in the CDP's database (ADR-025), so no foreign key.
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('request_via', 20)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('member_consents', function (Blueprint $table) {
            $table->dropColumn(['user_id', 'request_via']);
        });
    }
};
