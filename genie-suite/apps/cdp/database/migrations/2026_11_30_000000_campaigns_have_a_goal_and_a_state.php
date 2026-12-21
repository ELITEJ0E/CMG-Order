<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A Campaign's goal, how it goes out and where it stands (CDP prototype v1.1, K1). Until now it had no state of its
     * own (slice 10b, D11): each Campaign is given one from its Broadcasts, as CampaignLifecycle would have set it, and
     * the scratch goal and a single send, as the midfi made them.
     */
    public function up(): void
    {
        Schema::table('campaigns', function (Blueprint $table) {
            // CampaignGoal; the goal's own choices (dayparts and days, an outlet, an occasion) in goal_details.
            $table->string('goal', 20)->default('scratch');
            $table->jsonb('goal_details')->nullable();
            // CampaignTiming, null in a draft until chosen; Repeat with repeating.
            $table->string('timing', 12)->nullable();
            $table->string('repeat', 8)->nullable();
            // A repeating Campaign's last day of sends; a self-promote Campaign's dates.
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            // Self-promote: where the code is shared and what promoting it cost (RM), both staff's.
            $table->jsonb('places')->nullable();
            $table->decimal('promotion_spend', 12, 2)->nullable();
            // CampaignStatus, and the builder step a draft was left at.
            $table->string('status', 10)->default('draft');
            $table->unsignedSmallInteger('draft_step')->nullable();
            $table->timestampTz('ended_at')->nullable();

            $table->index(['tenant_id', 'status']);
        });

        DB::statement("alter table campaigns add constraint campaigns_repeat check ((timing = 'repeating') = (repeat is not null))");

        // Each Campaign's state from its Broadcasts: sent or sending, Running until 14 days after its last send
        // (ADR-045), then Ended; else Scheduled while one waits; else a Draft.
        DB::statement(<<<'SQL'
            update campaigns set timing = 'once', status = case
                when exists (select 1 from broadcasts b where b.campaign_id = campaigns.id and b.status = 'sending') then 'running'
                when exists (select 1 from broadcasts b where b.campaign_id = campaigns.id and b.status = 'sent') then
                    case when exists (select 1 from broadcasts b where b.campaign_id = campaigns.id and b.status = 'scheduled')
                        or (select max(b.sent_at) from broadcasts b where b.campaign_id = campaigns.id) > now() - interval '14 days'
                    then 'running' else 'ended' end
                when exists (select 1 from broadcasts b where b.campaign_id = campaigns.id and b.status = 'scheduled') then 'scheduled'
                else 'draft' end
            SQL);
        DB::statement(<<<'SQL'
            update campaigns set ended_at = (select max(b.sent_at) from broadcasts b where b.campaign_id = campaigns.id) + interval '14 days'
            where status = 'ended'
            SQL);
        DB::statement("update campaigns set timing = null where status = 'draft'");
    }

    public function down(): void
    {
        DB::statement('alter table campaigns drop constraint campaigns_repeat');

        Schema::table('campaigns', function (Blueprint $table) {
            $table->dropIndex(['tenant_id', 'status']);
            $table->dropColumn(['goal', 'goal_details', 'timing', 'repeat', 'starts_on', 'ends_on', 'places', 'promotion_spend', 'status', 'draft_step', 'ended_at']);
        });
    }
};
