<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Test Phones (CDP prototype v1.1, K2e) replace test accounts: a phone staff list for tests, with an optional name and
 * whether Send Test ticks it to begin with. It need not be a Member's: a test goes to it by SMS or WhatsApp whatever it
 * is, and by push only when a Member with the app has it, found as the test is sent. Each test account becomes the
 * phone of its Member, ticked. A WhatsApp test is recorded as an SMS test is, by who sent it and the phone's last digits.
 */
return new class extends Migration
{
    protected $connection = 'customer';

    public function up(): void
    {
        Schema::connection($this->connection)->create('test_phones', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            // Normalised, as a Member's (60123456789).
            $table->string('phone', 15);
            $table->string('name', 60)->nullable();
            // Ticked in Send Test to begin with.
            $table->boolean('preselected')->default(true);
            // The CDP user who added it.
            $table->unsignedBigInteger('added_by');
            $table->timestampTz('created_at');

            $table->unique(['tenant_id', 'phone']);
        });

        DB::connection($this->connection)->statement(<<<'SQL'
            insert into test_phones (tenant_id, phone, name, preselected, added_by, created_at)
            select test_accounts.tenant_id, members.phone, null, true, test_accounts.added_by, test_accounts.created_at
            from test_accounts
            join members on members.tenant_id = test_accounts.tenant_id and members.id = test_accounts.member_id
            where members.phone is not null
            on conflict do nothing
            SQL);

        Schema::connection($this->connection)->drop('test_accounts');

        Schema::connection($this->connection)->table('whatsapp_messages', function (Blueprint $table) {
            // The CDP user who sent it as a test; null for a Broadcast's.
            $table->unsignedBigInteger('test_by')->nullable();
        });

        Schema::connection($this->connection)->table('whatsapp_deliveries', function (Blueprint $table) {
            // A test's phone, its last digits only (`••• 6789`).
            $table->string('sent_to', 20)->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->table('whatsapp_deliveries', fn (Blueprint $table) => $table->dropColumn('sent_to'));
        Schema::connection($this->connection)->table('whatsapp_messages', fn (Blueprint $table) => $table->dropColumn('test_by'));

        Schema::connection($this->connection)->create('test_accounts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->uuid('member_id');
            $table->unsignedBigInteger('added_by');
            $table->timestampTz('created_at');

            $table->unique(['tenant_id', 'member_id']);
            $table->foreign(['tenant_id', 'member_id'])->references(['tenant_id', 'id'])->on('members');
        });

        DB::connection($this->connection)->statement(<<<'SQL'
            insert into test_accounts (tenant_id, member_id, added_by, created_at)
            select test_phones.tenant_id, members.id, test_phones.added_by, test_phones.created_at
            from test_phones
            join members on members.tenant_id = test_phones.tenant_id and members.phone = test_phones.phone and members.deleted_at is null
            on conflict do nothing
            SQL);

        Schema::connection($this->connection)->drop('test_phones');
    }
};
