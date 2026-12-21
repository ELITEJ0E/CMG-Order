<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A Broadcast's SMS fills the same blanks as its WhatsApp (CDP prototype v1.1, K2c), so its fills are the Broadcast's,
 * not the WhatsApp's; and Members without the Mobile App, who have no Wallet, get their own SMS when it gives a
 * Voucher. Like the rest of what it sends, never changed once it is sending.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('broadcasts', function (Blueprint $table) {
            $table->renameColumn('whatsapp_fills', 'fills');
        });
        Schema::table('broadcasts', function (Blueprint $table) {
            // Staff's text for Members without the Mobile App, before `RM0` and the brand, and as it is sent.
            $table->text('no_app_body')->nullable();
            $table->text('no_app_text')->nullable();
        });

        self::guard('new.fills, new.no_app_body, new.no_app_text', 'old.fills, old.no_app_body, old.no_app_text');
    }

    public function down(): void
    {
        self::guard('new.whatsapp_fills', 'old.whatsapp_fills');

        Schema::table('broadcasts', function (Blueprint $table) {
            $table->dropColumn(['no_app_body', 'no_app_text']);
            $table->renameColumn('fills', 'whatsapp_fills');
        });
    }

    /**
     * `broadcasts_guard` as K2b left it, with the fills' columns named.
     */
    private static function guard(string $new, string $old): void
    {
        // PL/pgSQL reads the columns' names when the function runs, not when it is created.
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
                    new.channels, new.push_title, new.push_body, new.send_at, new.scheduled_by,
                    new.whatsapp_template_id, new.whatsapp_template_version_id, {$new}
                ) is distinct from (
                    old.segment_id, old.segment_version_id, old.sms_template_id, old.body, old.text, old.encoding,
                    old.channels, old.push_title, old.push_body, old.send_at, old.scheduled_by,
                    old.whatsapp_template_id, old.whatsapp_template_version_id, {$old}
                ) then
                    raise exception 'a Broadcast''s Segment, channel, text and time never change once it is sending';
                end if;

                return new;
            end
            \$\$;
            SQL);
    }
};
