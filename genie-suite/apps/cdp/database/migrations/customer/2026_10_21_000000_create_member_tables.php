<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'customer';

    /**
     * Members and what hangs off them (slice 4; slice 5 moved sign-up to Genie POS), in the Customer API's database
     * (ADR-025). Every table carries `tenant_id`, and each child row references its Member through `(tenant_id, …)`,
     * so the database itself refuses a row that crosses Tenants. `tenant_id` has no foreign key: the Tenants are
     * copies in the CDP's database.
     * Personal data is in plaintext columns; it is encrypted by the storage (ADR-022).
     */
    public function up(): void
    {
        // Trigram indexes keep "contains" search on name, email and phone fast as a Tenant's Members grow.
        DB::statement('create extension if not exists pg_trgm');

        Schema::create('members', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedBigInteger('tenant_id');
            // Normalised Malaysian mobile, digits only (ADR-013): 60123456789.
            $table->string('phone', 15);
            $table->string('first_name', 100)->nullable();
            $table->string('last_name', 100)->nullable();
            $table->string('email')->nullable();
            $table->date('birthday')->nullable();
            $table->string('gender', 10)->nullable();
            $table->text('notes')->nullable();
            $table->string('join_source', 20);
            // The Genie POS outlet where the Member signed up (opaque POS ID).
            $table->string('joined_outlet_id', 100)->nullable();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'phone']);
            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'created_at']);
        });

        DB::statement("create index members_name_trgm on members using gin ((coalesce(first_name, '') || ' ' || coalesce(last_name, '')) gin_trgm_ops)");
        DB::statement('create index members_email_trgm on members using gin (email gin_trgm_ops)');
        DB::statement('create index members_phone_trgm on members using gin (phone gin_trgm_ops)');

        Schema::create('member_consents', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->uuid('member_id');
            $table->string('channel', 10);
            $table->boolean('granted');
            $table->string('source', 20);
            // Who asked, for source `pos`: the outlet and the POS staff member (opaque POS IDs).
            $table->string('outlet_id', 100)->nullable();
            $table->string('pos_staff_id', 100)->nullable();
            $table->timestampTz('recorded_at');

            $table->foreign(['tenant_id', 'member_id'])->references(['tenant_id', 'id'])->on('members');
            $table->index(['tenant_id', 'member_id', 'channel', 'recorded_at']);
        });

        Schema::create('member_audits', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->uuid('member_id');
            // The staff user's copy in the CDP's database (ADR-025), so no foreign key.
            $table->unsignedBigInteger('user_id');
            $table->string('action', 20);
            // For an edit: {"fields": [...], "phone": {"from": ..., "to": ...}}, the phone only when it changed.
            $table->jsonb('changes')->nullable();
            $table->timestampTz('recorded_at');

            $table->foreign(['tenant_id', 'member_id'])->references(['tenant_id', 'id'])->on('members');
            $table->index(['tenant_id', 'member_id', 'recorded_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_audits');
        Schema::dropIfExists('member_consents');
        Schema::dropIfExists('members');
    }
};
