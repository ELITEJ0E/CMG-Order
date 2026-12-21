<?php

namespace App\Campaigns;

use App\Broadcasting\Broadcast;
use App\Broadcasting\BroadcastStatus;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Starts every Campaign's Broadcast whose time has come, for every Tenant (slice 10, D1; slice 10b), and queues again
 * any Broadcast left sending by a job that was lost. Scheduled every minute.
 */
#[Signature('broadcasts:dispatch')]
#[Description('Start the Campaigns\' Broadcasts whose time has come')]
final class DispatchBroadcasts extends Command
{
    /** A Broadcast untouched this long while sending has lost its job: every try and its backoff fit well inside it. */
    public const int STUCK_HOURS = 3;

    public function handle(): int
    {
        // A paused Campaign's wait until it is resumed (K1); SendBroadcast::start checks again under the lock.
        $due = Broadcast::query()->withoutGlobalScope('tenant')->whereNotNull('campaign_id')
            ->where('status', BroadcastStatus::Scheduled)->where('send_at', '<=', now())
            ->whereHas('campaign', fn ($campaign) => $campaign->withoutGlobalScope('tenant')->whereNotIn('status', [CampaignStatus::Paused, CampaignStatus::Ended]))
            ->orderBy('send_at')->get(['id', 'tenant_id', 'campaign_id']);
        $started = $due->filter(fn (Broadcast $broadcast): bool => SendBroadcast::start($broadcast))->count();

        $stuck = Broadcast::query()->withoutGlobalScope('tenant')->whereNotNull('campaign_id')
            ->where('status', BroadcastStatus::Sending)->where('updated_at', '<', now()->subHours(self::STUCK_HOURS))
            ->get(['id', 'tenant_id']);

        foreach ($stuck as $broadcast) {
            SendBroadcast::dispatch($broadcast->tenant_id, $broadcast->id);
        }

        $this->components->info("Started {$started} ".str('Broadcast')->plural($started).", queued {$stuck->count()} again.");

        return self::SUCCESS;
    }
}
