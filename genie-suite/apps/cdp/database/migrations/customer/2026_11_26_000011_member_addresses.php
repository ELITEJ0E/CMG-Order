<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Delivery addresses (CDP HITL 11, group D3): the addresses a Member keeps in the app, in Malaysia, one of them their
 * primary, which gives the profile's City and State. Personal data (PDPA): shown only to staff who see it, never loaded
 * into the warehouse, and moved to `anonymised_members` when the Member is anonymised.
 */
return new class extends Migration
{
    protected $connection = 'customer';

    public function up(): void
    {
        Schema::connection($this->connection)->create('member_addresses', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedBigInteger('tenant_id');
            $table->uuid('member_id');
            // home | work | other
            $table->string('label', 10);
            $table->string('line1', 120);
            $table->string('line2', 120)->nullable();
            $table->char('postcode', 5);
            $table->string('city', 60);
            // A MalaysianState value.
            $table->string('state', 20);
            $table->boolean('is_primary');
            $table->timestampsTz();

            $table->foreign(['tenant_id', 'member_id'])->references(['tenant_id', 'id'])->on('members');
            $table->index(['tenant_id', 'member_id']);
        });

        $db = DB::connection($this->connection);
        // One primary address a Member at most.
        $db->statement('create unique index member_addresses_one_primary on member_addresses (tenant_id, member_id) where is_primary');

        Schema::connection($this->connection)->table('anonymised_members', function (Blueprint $table) {
            // The addresses they kept, as they were (HITL 11): kept with the rest of their personal data, shown nowhere.
            $table->jsonb('addresses')->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->table('anonymised_members', function (Blueprint $table) {
            $table->dropColumn('addresses');
        });
        Schema::connection($this->connection)->dropIfExists('member_addresses');
    }
};
