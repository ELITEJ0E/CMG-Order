<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'customer';

    /**
     * PDPA deletion is a soft delete for now (slice 14). A deleted Member does not hold their phone (D5): the phone
     * is unique among live Members only, so it can sign up again as a new Member.
     */
    public function up(): void
    {
        Schema::table('members', function (Blueprint $table) {
            $table->timestampTz('deleted_at')->nullable();
            $table->dropUnique(['tenant_id', 'phone']);
        });

        DB::connection($this->connection)->statement('create unique index members_tenant_id_phone_unique on members (tenant_id, phone) where deleted_at is null');
    }

    public function down(): void
    {
        DB::connection($this->connection)->table('members')->whereNotNull('deleted_at')->delete();
        DB::connection($this->connection)->statement('drop index members_tenant_id_phone_unique');

        Schema::table('members', function (Blueprint $table) {
            $table->unique(['tenant_id', 'phone']);
            $table->dropColumn('deleted_at');
        });
    }
};
