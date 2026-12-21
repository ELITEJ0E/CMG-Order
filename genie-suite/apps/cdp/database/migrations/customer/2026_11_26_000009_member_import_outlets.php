<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Where a Member joined, from a profiles file (CDP HITL 60, the user's answer): how many rows named an outlet the CDP
 * doesn't know, which imports their Member with no outlet, for Import History.
 */
return new class extends Migration
{
    protected $connection = 'customer';

    public function up(): void
    {
        Schema::connection($this->connection)->table('member_imports', function (Blueprint $table) {
            $table->unsignedInteger('unknown_outlets')->default(0);
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->table('member_imports', function (Blueprint $table) {
            $table->dropColumn('unknown_outlets');
        });
    }
};
