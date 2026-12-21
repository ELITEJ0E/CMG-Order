<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A Broadcast's WhatsApp (CDP prototype v1.1, K2b): the approved template version it sends, pinned at its review as
 * its text is, and what fills each blank. Like the rest of what it sends, never changed once it is sending.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('broadcasts', function (Blueprint $table) {
            $table->foreignId('whatsapp_template_id')->nullable()->constrained();
            $table->foreignId('whatsapp_template_version_id')->nullable()->constrained();
            // {blank: {source, text?, fallback}}, one for each of the version's blanks.
            $table->jsonb('whatsapp_fills')->nullable();
        });

        self::guard(', new.whatsapp_template_id, new.whatsapp_template_version_id, new.whatsapp_fills', ', old.whatsapp_template_id, old.whatsapp_template_version_id, old.whatsapp_fills');
    }

    public function down(): void
    {
        self::guard('', '');

        Schema::table('broadcasts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('whatsapp_template_version_id');
            $table->dropConstrainedForeignId('whatsapp_template_id');
            $table->dropColumn('whatsapp_fills');
        });
    }

    /**
     * `broadcasts_guard` as K2a left it, with the WhatsApp columns or without.
     */
    private static function guard(string $new, string $old): void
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
                    new.channels, new.push_title, new.push_body, new.send_at, new.scheduled_by{$new}
                ) is distinct from (
                    old.segment_id, old.segment_version_id, old.sms_template_id, old.body, old.text, old.encoding,
                    old.channels, old.push_title, old.push_body, old.send_at, old.scheduled_by{$old}
                ) then
                    raise exception 'a Broadcast''s Segment, channel, text and time never change once it is sending';
                end if;

                return new;
            end
            \$\$;
            SQL);
    }
};
