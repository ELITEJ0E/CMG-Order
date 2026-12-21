<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    protected $connection = 'customer';

    /**
     * A Member's number (HITL 7): staff read and type a short one, `CUS-000001` (CDP hi-fi v1.0 `members.html`), not
     * the UUID, which stays the key every API, link and Member Token uses. Each Tenant counts from 1 in the order its
     * Members joined, and never gives a number twice, a deleted Member's included.
     *
     * The database numbers every insert, however it is made (sign-up, a seeder, SQL), from one row per Tenant in
     * `member_numbers`: the upsert locks it until the insert commits, so two sign-ups never take the same number, and a
     * sign-up rolled back gives its number back. The code is generated from the number, so its format is in one place.
     */
    public function up(): void
    {
        $db = DB::connection($this->connection);

        $db->statement('create table member_numbers (tenant_id bigint primary key, last_number bigint not null)');
        $db->statement('alter table members add column number bigint');

        // The Members there are: in the order they joined, deleted ones too. Not updated_at: nothing a warehouse reads.
        $db->statement(<<<'SQL'
            update members
            set number = numbered.number
            from (select id, row_number() over (partition by tenant_id order by created_at, id) as number from members) as numbered
            where members.id = numbered.id
            SQL);
        $db->statement('insert into member_numbers (tenant_id, last_number) select tenant_id, max(number) from members group by tenant_id');

        $db->statement('alter table members alter column number set not null');
        $db->statement('alter table members add constraint members_tenant_id_number_unique unique (tenant_id, number)');
        $db->statement(<<<'SQL'
            alter table members add column code text generated always as (
                'CUS-' || case when number < 1000000 then lpad(number::text, 6, '0') else number::text end
            ) stored
            SQL);

        // `or replace`: migrate:fresh drops tables, and their triggers, but not functions.
        $db->statement(<<<'SQL'
            create or replace function number_member() returns trigger language plpgsql as $$
            begin
                insert into member_numbers (tenant_id, last_number) values (new.tenant_id, 1)
                on conflict (tenant_id) do update set last_number = member_numbers.last_number + 1
                returning last_number into new.number;
                return new;
            end
            $$
            SQL);
        $db->statement('create trigger members_number before insert on members for each row when (new.number is null) execute function number_member()');
    }

    public function down(): void
    {
        $db = DB::connection($this->connection);

        $db->statement('drop trigger members_number on members');
        $db->statement('drop function number_member()');
        $db->statement('alter table members drop column code, drop column number');
        $db->statement('drop table member_numbers');
    }
};
