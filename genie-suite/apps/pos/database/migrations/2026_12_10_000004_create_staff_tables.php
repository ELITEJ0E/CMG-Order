<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * POS staff, who sign in on a paired device with a PIN, and the outlets each works at. The POS keeps them until
     * the Back Office provisions them (plan C2).
     */
    public function up(): void
    {
        Schema::create('staff', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->bigInteger('tenant_id');
            $table->string('code', 20);
            $table->string('name', 100);
            $table->string('short_name', 30);
            // App\Domain\Staff\Role: cashier, kitchen_crew, assistant_manager, outlet_manager.
            $table->string('role', 30);
            // bcrypt, cost 10, `$2b$` (App\Domain\Staff\PinHash): devices check PINs offline against it.
            $table->char('pin_hash', 60);
            $table->timestampTz('pin_changed_at');
            // Wrong current PINs on a device's change of PIN since the last right one; 5 lock changes for 5 minutes.
            $table->unsignedSmallInteger('pin_failures')->default(0);
            $table->timestampTz('pin_locked_until')->nullable();
            $table->boolean('active')->default(true);
            $table->timestampsTz();

            $table->unique(['tenant_id', 'code']);
            $table->unique(['tenant_id', 'id']);
        });

        Schema::create('staff_outlets', function (Blueprint $table) {
            $table->bigInteger('tenant_id');
            $table->uuid('staff_id');
            $table->uuid('outlet_id');

            $table->primary(['staff_id', 'outlet_id']);
            $table->index('outlet_id');
            $table->foreign(['tenant_id', 'staff_id'])->references(['tenant_id', 'id'])->on('staff')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'outlet_id'])->references(['tenant_id', 'id'])->on('outlets')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_outlets');
        Schema::dropIfExists('staff');
    }
};
