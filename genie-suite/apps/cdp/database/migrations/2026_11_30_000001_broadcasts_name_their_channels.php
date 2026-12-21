<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A Broadcast names the set of channels it may use (ADR-046, CDP prototype v1.1 K2), tried in the Tenant's channel
 * order, in place of one Message Channel: `sms` is ["sms"], `push` ["push"], and slice 9c's `push_or_sms` ["push",
 * "sms"]. An offer alone names none. What a Broadcast sends still never changes once it is sending (`broadcasts_guard`).
 * Automations keep their one channel until they are rebuilt (K8).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('broadcasts', function (Blueprint $table) {
            $table->jsonb('channels')->nullable();
        });

        DB::statement('alter table broadcasts disable trigger broadcasts_guard');
        DB::statement(<<<'SQL'
            update broadcasts set channels = case channel
                when 'sms' then '["sms"]'::jsonb
                when 'push' then '["push"]'::jsonb
                when 'push_or_sms' then '["push", "sms"]'::jsonb
            end
            where channel is not null
            SQL);
        DB::statement('alter table broadcasts enable trigger broadcasts_guard');

        self::guard('channels');

        Schema::table('broadcasts', function (Blueprint $table) {
            $table->dropColumn('channel');
        });
    }

    public function down(): void
    {
        Schema::table('broadcasts', function (Blueprint $table) {
            $table->string('channel', 15)->nullable();
        });

        DB::statement('alter table broadcasts disable trigger broadcasts_guard');
        DB::statement(<<<'SQL'
            update broadcasts set channel = case
                when channels = '["sms"]'::jsonb then 'sms'
                when channels = '["push"]'::jsonb then 'push'
                when channels @> '["push", "sms"]'::jsonb then 'push_or_sms'
            end
            where channels is not null
            SQL);
        DB::statement('alter table broadcasts enable trigger broadcasts_guard');

        self::guard('channel');

        Schema::table('broadcasts', function (Blueprint $table) {
            $table->dropColumn('channels');
        });
    }

    /**
     * `broadcasts_guard` as slice 9c left it, with the column that names how it reaches Members.
     */
    private static function guard(string $channel): void
    {
        DB::unprepared(<<<SQL
            create or replace function broadcasts_guard() returns trigger language plpgsql as \$\$
            begin
                if tg_op = 'DELETE' then
                    raise exception 'broadcasts rows are never deleted';
                end if;

                if old.status in ('sent', 'cancelled', 'failed') then
                    raise exception 'a % Broadcast never changes', old.status;
                end if;

                if new.campaign_id is distinct from old.campaign_id or new.automation_run_id is distinct from old.automation_run_id then
                    raise exception 'a Broadcast''s Campaign or Automation run never changes';
                end if;

                if old.status <> 'scheduled' and (
                    new.segment_id, new.segment_version_id, new.sms_template_id, new.body, new.text, new.encoding,
                    new.{$channel}, new.push_title, new.push_body, new.send_at, new.scheduled_by
                ) is distinct from (
                    old.segment_id, old.segment_version_id, old.sms_template_id, old.body, old.text, old.encoding,
                    old.{$channel}, old.push_title, old.push_body, old.send_at, old.scheduled_by
                ) then
                    raise exception 'a Broadcast''s Segment, channel, text and time never change once it is sending';
                end if;

                return new;
            end
            \$\$;
            SQL);
    }
};
