<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Push (slice 9c, D3, D4): each Broadcast and each Automation chooses its channel, `sms`, `push` or `push_or_sms`
     * (push, with the SMS for those it cannot reach), or none when only the offer goes out; a push has a title and a
     * body, staff's own, `{brand}` filled in when it is sent. An Automation run keeps what it ran with. What a
     * Broadcast sends never changes once it is sending (`broadcasts_guard`).
     */
    public function up(): void
    {
        foreach (['broadcasts', 'automations', 'automation_runs'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->string('channel', 15)->nullable()->after('sms_template_id');
                $table->string('push_title', 100)->nullable()->after('channel');
                $table->string('push_body', 300)->nullable()->after('push_title');
            });
        }

        // Sent Broadcasts never change (`broadcasts_guard`), but every one so far was an SMS: this records it.
        DB::statement('alter table broadcasts disable trigger broadcasts_guard');
        DB::table('broadcasts')->whereNotNull('text')->update(['channel' => 'sms']);
        DB::statement('alter table broadcasts enable trigger broadcasts_guard');
        DB::table('automations')->whereNotNull('sms_template_id')->update(['channel' => 'sms']);
        DB::table('automation_runs')->whereNotNull('sms_template_id')->update(['channel' => 'sms']);

        DB::unprepared(<<<'SQL'
            create or replace function broadcasts_guard() returns trigger language plpgsql as $$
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
                    new.channel, new.push_title, new.push_body, new.send_at, new.scheduled_by
                ) is distinct from (
                    old.segment_id, old.segment_version_id, old.sms_template_id, old.body, old.text, old.encoding,
                    old.channel, old.push_title, old.push_body, old.send_at, old.scheduled_by
                ) then
                    raise exception 'a Broadcast''s Segment, channel, text and time never change once it is sending';
                end if;

                return new;
            end
            $$;
            SQL);
    }

    public function down(): void
    {
        foreach (['broadcasts', 'automations', 'automation_runs'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropColumn(['channel', 'push_title', 'push_body']);
            });
        }
    }
};
