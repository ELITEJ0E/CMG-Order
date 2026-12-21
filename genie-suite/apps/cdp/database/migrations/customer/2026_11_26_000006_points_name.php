<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A name for points (CDP HITL 36, group C4): what Members read for one point and for many, "point" and "points"
 * until staff name them, as every version so far did. Adding the columns writes no row, so the versions' trigger,
 * which refuses any change, is not in the way.
 */
return new class extends Migration
{
    protected $connection = 'customer';

    public function up(): void
    {
        Schema::connection($this->connection)->table('loyalty_programme_versions', function (Blueprint $table) {
            $table->string('points_name_one', 20)->default('point');
            $table->string('points_name_many', 20)->default('points');
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->table('loyalty_programme_versions', function (Blueprint $table) {
            $table->dropColumn(['points_name_one', 'points_name_many']);
        });
    }
};
