<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Two things a Campaign's send may do since prototype v1.1 (K2d): leave out the Members a Campaign with the same goal
 * messaged in the last 14 days (ticked by default), and follow up the Campaign once, to the Members it messaged who
 * have not ordered since, or not used its Voucher.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('broadcasts', function (Blueprint $table) {
            $table->boolean('leave_out_recent')->default(true);
            // How many of the Snapshot's Members it left out, once it is taken.
            $table->unsignedInteger('left_out_recent')->nullable();
            // not_ordered | not_used, for a Follow Up; null for the Campaign's own sends.
            $table->string('follow_up', 12)->nullable();
        });

        // One Follow Up per Campaign; one cancelled or failed does not count.
        DB::statement("create unique index broadcasts_one_follow_up on broadcasts (campaign_id) where follow_up is not null and status not in ('cancelled', 'failed')");

        self::guard(', new.leave_out_recent, new.follow_up', ', old.leave_out_recent, old.follow_up');
    }

    public function down(): void
    {
        self::guard('', '');
        DB::statement('drop index broadcasts_one_follow_up');

        Schema::table('broadcasts', function (Blueprint $table) {
            $table->dropColumn(['leave_out_recent', 'left_out_recent', 'follow_up']);
        });
    }

    /**
     * `broadcasts_guard` as K2c left it, with these columns or without.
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
                    new.channels, new.push_title, new.push_body, new.send_at, new.scheduled_by,
                    new.whatsapp_template_id, new.whatsapp_template_version_id, new.fills, new.no_app_body, new.no_app_text{$new}
                ) is distinct from (
                    old.segment_id, old.segment_version_id, old.sms_template_id, old.body, old.text, old.encoding,
                    old.channels, old.push_title, old.push_body, old.send_at, old.scheduled_by,
                    old.whatsapp_template_id, old.whatsapp_template_version_id, old.fills, old.no_app_body, old.no_app_text{$old}
                ) then
                    raise exception 'a Broadcast''s Segment, channel, text and time never change once it is sending';
                end if;

                return new;
            end
            \$\$;
            SQL);
    }
};
