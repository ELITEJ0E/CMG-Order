<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Staff notes are gone (CDP prototype v1.1 has no Edit Details and no notes field): the Member's column, and the copy
 * `anonymised_members` kept of it, are dropped. The notes already written are lost.
 */
return new class extends Migration
{
    protected $connection = 'customer';

    public function up(): void
    {
        Schema::connection($this->connection)->table('members', function (Blueprint $table) {
            $table->dropColumn('notes');
        });

        Schema::connection($this->connection)->table('anonymised_members', function (Blueprint $table) {
            $table->dropColumn('notes');
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->table('members', function (Blueprint $table) {
            $table->text('notes')->nullable();
        });

        Schema::connection($this->connection)->table('anonymised_members', function (Blueprint $table) {
            $table->text('notes')->nullable();
        });
    }
};
