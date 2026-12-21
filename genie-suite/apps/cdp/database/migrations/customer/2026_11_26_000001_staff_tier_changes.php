<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Change Tier (CDP HITL 62, group B3): staff move a Member to another tier, which counts as reached today. The change
 * is a tier change like any other, reason `staff`, with the staff user and the reason they typed.
 */
return new class extends Migration
{
    protected $connection = 'customer';

    public function up(): void
    {
        Schema::table('member_tier_changes', function (Blueprint $table) {
            // For reason `staff`: the staff user's copy in the CDP's database (ADR-025), so no foreign key.
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('note', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('member_tier_changes', fn (Blueprint $table) => $table->dropColumn(['user_id', 'note']));
    }
};
