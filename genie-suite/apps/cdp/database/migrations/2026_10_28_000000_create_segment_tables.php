<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Segments and their versions (slice 8b). A Segment is archived, never deleted, and each save that changes its
     * rules adds a version that never changes (D5), so a Campaign that names one always means the same rules.
     */
    public function up(): void
    {
        Schema::create('segments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained();
            $table->string('name', 100);
            $table->string('description', 500)->nullable();
            // Genie's key for a Prebuilt Segment (resources/segments/prebuilt.json), null for a Tenant's own.
            $table->string('prebuilt_key', 50)->nullable();
            $table->timestampTz('archived_at')->nullable();
            // Null for a Prebuilt Segment: Genie made it.
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->timestampsTz();

            $table->unique(['tenant_id', 'prebuilt_key']);
            $table->index(['tenant_id', 'archived_at']);
        });

        // A Tenant's own Segments that are not archived have different names, whatever the case. Prebuilt ones are
        // left out, so a release that adds one never collides with a name a Tenant chose.
        DB::statement('create unique index segments_tenant_name_unique on segments (tenant_id, lower(name)) where archived_at is null and prebuilt_key is null');

        Schema::create('segment_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained();
            $table->foreignId('segment_id')->constrained();
            // 1, 2, … per Segment. The latest is the Segment's rules now.
            $table->unsignedInteger('version');
            // { "all": [ condition | { "any": [condition, …] } ] } (App\Segments\Rules).
            $table->jsonb('rules');
            // Null for a Prebuilt Segment's: Genie saved it.
            $table->foreignId('user_id')->nullable()->constrained();
            $table->timestampTz('created_at');

            $table->unique(['segment_id', 'version']);
        });

        DB::statement(<<<'SQL'
            create or replace function refuse_change() returns trigger language plpgsql as $$
            begin
                raise exception '% rows are never updated or deleted', tg_table_name;
            end
            $$
            SQL);
        DB::statement('create trigger segment_versions_never_change before update or delete on segment_versions for each row execute function refuse_change()');
    }

    public function down(): void
    {
        Schema::dropIfExists('segment_versions');
        Schema::dropIfExists('segments');
        DB::statement('drop function if exists refuse_change()');
    }
};
