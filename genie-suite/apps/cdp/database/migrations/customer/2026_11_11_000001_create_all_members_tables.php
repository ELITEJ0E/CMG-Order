<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'customer';

    /**
     * All Members (slice 15, D5): each Member's current Consent per channel, kept by the database as Consent is
     * recorded, so the list filters and counts by it without reading the whole history; the sorts on the Member's own
     * fields; and the log of each export (D2).
     */
    public function up(): void
    {
        $db = DB::connection($this->connection);

        // The latest Consent of each Member on each channel, as MemberConsent::current() reads it from the history.
        Schema::create('member_current_consents', function (Blueprint $table) {
            $table->unsignedBigInteger('tenant_id');
            $table->uuid('member_id');
            $table->string('channel', 10);
            $table->boolean('granted');
            $table->timestampTz('recorded_at');
            $table->unsignedBigInteger('consent_id');

            $table->primary(['member_id', 'channel']);
            $table->foreign(['tenant_id', 'member_id'])->references(['tenant_id', 'id'])->on('members');
        });
        $db->statement('create index member_current_consents_granted on member_current_consents (tenant_id, channel, member_id) where granted');

        // Every Consent recorded moves its channel's current one, unless it was recorded earlier than it (a sign-up
        // captured offline and sent later). Written by the database, so no code path can miss it.
        $db->unprepared(<<<'SQL'
            create or replace function keep_current_consent() returns trigger language plpgsql as $$
            begin
                insert into member_current_consents (tenant_id, member_id, channel, granted, recorded_at, consent_id)
                values (new.tenant_id, new.member_id, new.channel, new.granted, new.recorded_at, new.id)
                on conflict (member_id, channel) do update
                    set granted = excluded.granted, recorded_at = excluded.recorded_at, consent_id = excluded.consent_id
                    where (excluded.recorded_at, excluded.consent_id) > (member_current_consents.recorded_at, member_current_consents.consent_id);
                return null;
            end
            $$;
            create trigger member_consents_keep_current after insert on member_consents
                for each row execute function keep_current_consent();
            SQL);

        $db->statement(<<<'SQL'
            insert into member_current_consents (tenant_id, member_id, channel, granted, recorded_at, consent_id)
            select distinct on (member_id, channel) tenant_id, member_id, channel, granted, recorded_at, id
            from member_consents
            order by member_id, channel, recorded_at desc, id desc
            SQL);

        // All Members sorts on these within the Tenant (D8); the phone sorts on its unique index.
        $db->statement("create index members_name_sort on members (tenant_id, (coalesce(first_name, '') || ' ' || coalesce(last_name, '')))");
        $db->statement('create index members_email_sort on members (tenant_id, email)');
        $db->statement('create index members_birthday_sort on members (tenant_id, birthday)');
        $db->statement('create index member_points_balance_sort on member_points (tenant_id, balance)');

        // Who exported All Members, when, with which filters and sort, which columns and how many rows (D2).
        Schema::create('member_list_exports', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            // The staff user's copy in the CDP's database (ADR-025), so no foreign key.
            $table->unsignedBigInteger('user_id');
            $table->jsonb('query');
            $table->jsonb('columns');
            $table->unsignedInteger('rows');
            $table->timestampTz('exported_at');

            $table->index(['tenant_id', 'exported_at']);
        });
        $db->statement('create trigger member_list_exports_never_change before update or delete on member_list_exports for each row execute function refuse_change()');
    }

    public function down(): void
    {
        $db = DB::connection($this->connection);

        Schema::dropIfExists('member_list_exports');
        $db->statement('drop index if exists member_points_balance_sort');
        $db->statement('drop index if exists members_birthday_sort');
        $db->statement('drop index if exists members_email_sort');
        $db->statement('drop index if exists members_name_sort');
        $db->statement('drop trigger if exists member_consents_keep_current on member_consents');
        $db->statement('drop function if exists keep_current_consent()');
        Schema::dropIfExists('member_current_consents');
    }
};
