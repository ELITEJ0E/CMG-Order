<?php

use App\Broadcasting\BroadcastText;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Broadcasts belong to Campaigns (slice 10b). A Campaign keeps its name and its Voucher (D1); its Segment, its time,
     * its status and its Audience Snapshot move to its Broadcast, which now exists from when it is scheduled, with its
     * text frozen at the review (D9), and a Campaign may have any number of them. Each Campaign keeps the Broadcast it
     * had or gets one now, and each of slice 9's Broadcasts by staff gets a Campaign of its own (D13, D14).
     */
    public function up(): void
    {
        DB::statement('drop trigger broadcasts_never_change on broadcasts');

        Schema::table('broadcasts', function (Blueprint $table) {
            $table->dropUnique(['campaign_id']);
            $table->renameColumn('sent_by', 'scheduled_by');
            $table->unsignedBigInteger('sms_template_id')->nullable()->change();
            // Null for a Broadcast that only puts the Campaign's Voucher in Wallets (D6).
            $table->string('text', 500)->nullable()->change();
            $table->string('encoding', 10)->nullable()->change();
            $table->unsignedInteger('recipients')->nullable()->change();
            $table->timestampTz('sent_at')->nullable()->change();
            // Staff's own text, before `RM0`, the brand and the opt-out line: what its form edits while it is scheduled.
            $table->string('body', 500)->nullable();
            $table->timestampTz('send_at')->nullable();
            $table->string('status', 10)->nullable();
            $table->string('failure', 300)->nullable();
            // The Customer API's Voucher Issue of the Campaign's Voucher, once it is in the Wallets (D5).
            $table->unsignedBigInteger('voucher_issue_id')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users');
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('finished_at')->nullable();
            $table->timestampsTz();

            $table->index('campaign_id');
            $table->index(['status', 'send_at']);
        });

        // Every Broadcast so far was sent. updated_at is now, so the warehouse load reads each one again.
        DB::statement(<<<'SQL'
            update broadcasts set status = 'sent', send_at = sent_at, started_at = sent_at, finished_at = sent_at,
                created_at = sent_at, updated_at = now()
            SQL);

        // A Campaign's send is its Broadcast's.
        DB::statement(<<<'SQL'
            update broadcasts set segment_id = campaigns.segment_id, segment_version_id = campaigns.segment_version_id,
                send_at = campaigns.send_at, status = campaigns.status, failure = campaigns.failure,
                facts_as_of = campaigns.facts_as_of, recipients = campaigns.recipients,
                voucher_issue_id = campaigns.voucher_issue_id, scheduled_by = campaigns.scheduled_by,
                cancelled_by = campaigns.cancelled_by, started_at = campaigns.started_at,
                finished_at = campaigns.finished_at, created_at = campaigns.created_at
            from campaigns
            where broadcasts.campaign_id = campaigns.id
            SQL);

        // A Campaign with no Broadcast yet (scheduled, cancelled, failed early, or a Voucher only) gets one, with its
        // template's text as it would be sent now: that is what it would have sent (D9).
        $unsent = DB::table('campaigns')
            ->leftJoin('sms_templates', 'sms_templates.id', '=', 'campaigns.sms_template_id')
            ->join('tenants', 'tenants.id', '=', 'campaigns.tenant_id')
            ->whereNotExists(fn ($query) => $query->from('broadcasts')->whereColumn('broadcasts.campaign_id', 'campaigns.id'))
            ->get(['campaigns.*', 'sms_templates.body as template_body', 'tenants.name as tenant_name']);

        foreach ($unsent as $campaign) {
            $text = $campaign->template_body === null ? null : BroadcastText::compose($campaign->template_body, $campaign->tenant_name);

            DB::table('broadcasts')->insert([
                'tenant_id' => $campaign->tenant_id,
                'campaign_id' => $campaign->id,
                'segment_id' => $campaign->segment_id,
                'segment_version_id' => $campaign->segment_version_id,
                'sms_template_id' => $campaign->sms_template_id,
                'body' => $campaign->template_body,
                'text' => $text?->text,
                'encoding' => $text?->encoding->value,
                'send_at' => $campaign->send_at,
                'status' => $campaign->status,
                'failure' => $campaign->failure,
                'facts_as_of' => $campaign->facts_as_of,
                'recipients' => $campaign->recipients,
                'voucher_issue_id' => $campaign->voucher_issue_id,
                'scheduled_by' => $campaign->scheduled_by,
                'cancelled_by' => $campaign->cancelled_by,
                'started_at' => $campaign->started_at,
                // A Voucher-only Campaign that was sent went out when it finished.
                'sent_at' => $campaign->status === 'sent' ? $campaign->finished_at : null,
                'finished_at' => $campaign->finished_at,
                'created_at' => $campaign->created_at,
                'updated_at' => now(),
            ]);
        }

        // Slice 9's Broadcasts by staff each become a Campaign of their own, named after their template (D13).
        $own = DB::table('broadcasts')
            ->join('sms_templates', 'sms_templates.id', '=', 'broadcasts.sms_template_id')
            ->whereNull('broadcasts.campaign_id')->whereNull('broadcasts.automation_run_id')
            ->get(['broadcasts.id', 'broadcasts.tenant_id', 'broadcasts.segment_id', 'broadcasts.segment_version_id', 'broadcasts.scheduled_by', 'broadcasts.sent_at', 'sms_templates.name']);

        Schema::table('campaigns', function (Blueprint $table) {
            $table->renameColumn('scheduled_by', 'created_by');
        });

        foreach ($own as $broadcast) {
            $campaignId = DB::table('campaigns')->insertGetId([
                'tenant_id' => $broadcast->tenant_id,
                'name' => $broadcast->name,
                // Required until these columns go, below.
                'segment_id' => $broadcast->segment_id,
                'segment_version_id' => $broadcast->segment_version_id,
                'send_at' => $broadcast->sent_at,
                'status' => 'sent',
                'created_by' => $broadcast->scheduled_by,
                'created_at' => $broadcast->sent_at,
                'updated_at' => $broadcast->sent_at,
            ]);
            DB::table('broadcasts')->where('id', $broadcast->id)->update(['campaign_id' => $campaignId]);
        }

        // The Audience Snapshot is each Broadcast's. Each Campaign has exactly one Broadcast so far.
        Schema::create('broadcast_audiences', function (Blueprint $table) {
            $table->foreignId('broadcast_id')->constrained();
            $table->uuid('member_id');

            $table->primary(['broadcast_id', 'member_id']);
        });
        DB::statement(<<<'SQL'
            insert into broadcast_audiences (broadcast_id, member_id)
            select broadcasts.id, campaign_audiences.member_id
            from campaign_audiences
            inner join broadcasts on broadcasts.campaign_id = campaign_audiences.campaign_id
            SQL);
        Schema::drop('campaign_audiences');
        DB::statement('create trigger broadcast_audiences_never_change before update or delete on broadcast_audiences for each row execute function refuse_change()');

        Schema::table('campaigns', function (Blueprint $table) {
            $table->dropConstrainedForeignId('segment_id');
            $table->dropConstrainedForeignId('segment_version_id');
            $table->dropConstrainedForeignId('sms_template_id');
            $table->dropConstrainedForeignId('cancelled_by');
            $table->dropColumn(['send_at', 'status', 'failure', 'facts_as_of', 'recipients', 'voucher_issue_id', 'started_at', 'finished_at']);
        });

        Schema::table('broadcasts', function (Blueprint $table) {
            $table->timestampTz('send_at')->nullable(false)->change();
            $table->string('status', 10)->nullable(false)->change();
        });

        // A Broadcast is a Campaign's or an Automation run's, never both or neither (D13).
        DB::statement('alter table broadcasts add constraint broadcasts_one_owner check ((campaign_id is null) <> (automation_run_id is null))');

        // A Broadcast is never deleted, and from the moment it starts sending, what it sends and to whom never changes
        // (U2): only its progress is recorded. Once sent, cancelled or failed, nothing changes.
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
                    new.send_at, new.scheduled_by
                ) is distinct from (
                    old.segment_id, old.segment_version_id, old.sms_template_id, old.body, old.text, old.encoding,
                    old.send_at, old.scheduled_by
                ) then
                    raise exception 'a Broadcast''s Segment, text and time never change once it is sending';
                end if;

                return new;
            end
            $$;
            SQL);
        DB::statement('create trigger broadcasts_guard before update or delete on broadcasts for each row execute function broadcasts_guard()');
    }

    public function down(): void
    {
        throw new LogicException('Broadcasts that belong to Campaigns cannot be folded back into one send per Campaign.');
    }
};
