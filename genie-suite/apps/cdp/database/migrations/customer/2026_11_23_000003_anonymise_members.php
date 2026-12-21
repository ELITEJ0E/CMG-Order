<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Anonymise replaces Delete Member (HITL 10b, ADR-043). An anonymised Member keeps their row, Member ID, orders and
 * points, under `deleted_at` as before; their personal data moves to `anonymised_members`, kept but shown nowhere, and
 * their row no longer holds it. The Members deleted before are anonymised the same way.
 */
return new class extends Migration
{
    protected $connection = 'customer';

    private const array PERSONAL = ['phone', 'first_name', 'last_name', 'email', 'birthday', 'gender', 'notes'];

    public function up(): void
    {
        Schema::create('anonymised_members', function (Blueprint $table) {
            $table->uuid('member_id')->primary();
            $table->unsignedBigInteger('tenant_id');
            $table->string('phone', 15);
            $table->string('first_name', 100)->nullable();
            $table->string('last_name', 100)->nullable();
            $table->string('email')->nullable();
            $table->date('birthday')->nullable();
            $table->string('gender', 10)->nullable();
            $table->text('notes')->nullable();
            $table->timestampTz('anonymised_at');

            $table->foreign(['tenant_id', 'member_id'])->references(['tenant_id', 'id'])->on('members');
        });

        Schema::table('members', function (Blueprint $table) {
            $table->string('phone', 15)->nullable()->change();
        });

        $db = DB::connection($this->connection);
        $columns = implode(', ', self::PERSONAL);
        $db->statement("insert into anonymised_members (member_id, tenant_id, {$columns}, anonymised_at) select id, tenant_id, {$columns}, deleted_at from members where deleted_at is not null");
        // `updated_at` moves, so the warehouse's next load takes the cleared row (its birthday).
        $db->table('members')->whereNotNull('deleted_at')->update([...array_fill_keys(self::PERSONAL, null), 'updated_at' => now()]);

        // A Member not anonymised has a phone; an anonymised one has none.
        $db->statement('alter table members add constraint members_phone_unless_anonymised check ((deleted_at is null) = (phone is not null))');
    }

    public function down(): void
    {
        $db = DB::connection($this->connection);
        $db->statement('alter table members drop constraint members_phone_unless_anonymised');
        $set = implode(', ', array_map(fn (string $column): string => "{$column} = archived.{$column}", self::PERSONAL));
        $db->statement("update members set {$set} from anonymised_members as archived where archived.member_id = members.id");

        Schema::drop('anonymised_members');

        Schema::table('members', function (Blueprint $table) {
            $table->string('phone', 15)->nullable(false)->change();
        });
    }
};
