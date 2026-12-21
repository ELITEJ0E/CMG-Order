<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A removed Test Phone is kept, deleted, so its toast's Undo puts the same phone back in its place, with its name,
 * number and Preselected (CP-46; prototype v1.1 `test-phones.html`). A number is listed once among those not removed.
 */
return new class extends Migration
{
    protected $connection = 'customer';

    public function up(): void
    {
        Schema::connection($this->connection)->table('test_phones', function (Blueprint $table) {
            $table->timestampTz('deleted_at')->nullable();
            $table->dropUnique(['tenant_id', 'phone']);
        });

        DB::connection($this->connection)->statement('create unique index test_phones_tenant_id_phone_listed on test_phones (tenant_id, phone) where deleted_at is null');
    }

    public function down(): void
    {
        DB::connection($this->connection)->table('test_phones')->whereNotNull('deleted_at')->delete();
        DB::connection($this->connection)->statement('drop index test_phones_tenant_id_phone_listed');

        Schema::connection($this->connection)->table('test_phones', function (Blueprint $table) {
            $table->dropColumn('deleted_at');
            $table->unique(['tenant_id', 'phone']);
        });
    }
};
