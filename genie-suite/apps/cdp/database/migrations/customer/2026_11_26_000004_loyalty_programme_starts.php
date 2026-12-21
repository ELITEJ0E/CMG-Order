<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * When Changes Start (CDP HITL 39, group C2): a saved version of the loyalty programme starts when it is saved, as
 * before, or at the start of a later business day staff choose. A version waiting to start can be cancelled, by
 * staff or by a later save; a cancellation is a row of its own, so a version is still never changed.
 */
return new class extends Migration
{
    protected $connection = 'customer';

    public function up(): void
    {
        Schema::table('loyalty_programme_versions', function (Blueprint $table) {
            // When it is in force from: its created_at, or 00:00 in Malaysia of a later day.
            $table->timestampTz('starts_at')->nullable();
        });

        // Every version so far started when it was saved. The versions refuse any change, so the backfill steps
        // past the trigger once.
        DB::statement('alter table loyalty_programme_versions disable trigger loyalty_programme_versions_never_change');
        DB::statement('update loyalty_programme_versions set starts_at = created_at');
        DB::statement('alter table loyalty_programme_versions enable trigger loyalty_programme_versions_never_change');

        Schema::table('loyalty_programme_versions', function (Blueprint $table) {
            $table->timestampTz('starts_at')->nullable(false)->change();
            $table->index(['tenant_id', 'starts_at']);
        });

        Schema::create('loyalty_programme_cancellations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            // The version that will now never start.
            $table->unsignedInteger('version');
            // The staff user's copy in the CDP's database (ADR-025), so no foreign key.
            $table->unsignedBigInteger('user_id');
            // The version whose save cancelled it; null when staff cancelled it on its own.
            $table->unsignedInteger('replaced_by')->nullable();
            $table->timestampTz('cancelled_at');

            $table->unique(['tenant_id', 'version']);
        });

        DB::statement('create trigger loyalty_programme_cancellations_never_change before update or delete on loyalty_programme_cancellations for each row execute function refuse_change()');
    }

    public function down(): void
    {
        Schema::dropIfExists('loyalty_programme_cancellations');
        Schema::table('loyalty_programme_versions', function (Blueprint $table) {
            $table->dropIndex(['tenant_id', 'starts_at']);
            $table->dropColumn('starts_at');
        });
    }
};
