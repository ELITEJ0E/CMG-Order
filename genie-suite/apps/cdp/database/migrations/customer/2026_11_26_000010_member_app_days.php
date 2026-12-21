<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * App Users (CDP HITL 14, group D2): the days a Member used the mobile app or the mini program, each once a day per
 * client. The CDP keeps no session (the backends do), so a day counts when the Member signs in there, or when the app's
 * backend reads or changes their account, points, offers, Vouchers or phones for them. No personal data: the warehouse
 * loads it as it is, for the Acquisition Funnel's App Users.
 */
return new class extends Migration
{
    protected $connection = 'customer';

    public function up(): void
    {
        Schema::connection($this->connection)->create('member_app_days', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->uuid('member_id');
            // genie-mobile-app | genie-mini-program
            $table->string('client', 40);
            // The business day (Asia/Kuala_Lumpur).
            $table->date('used_on');
            // The first time that day: the warehouse loads new rows by it.
            $table->timestampTz('recorded_at');

            $table->unique(['tenant_id', 'member_id', 'client', 'used_on']);
            $table->foreign(['tenant_id', 'member_id'])->references(['tenant_id', 'id'])->on('members');
            $table->index(['tenant_id', 'recorded_at']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->dropIfExists('member_app_days');
    }
};
