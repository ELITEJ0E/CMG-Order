<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The Change Log page (CDP HITL 64, group B5): each row keeps its record's name as it was (a Voucher's, a Segment's,
 * a Member's ID), so the log reads the same after the record is renamed or deleted.
 */
return new class extends Migration
{
    protected $connection = 'customer';

    public function up(): void
    {
        Schema::table('change_log', function (Blueprint $table) {
            $table->string('subject_name', 200)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('change_log', fn (Blueprint $table) => $table->dropColumn('subject_name'));
    }
};
