<?php

namespace App\Campaigns;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * A Campaign's clock (prototype v1.1, K1), for every Tenant: self-promote Campaigns start on their first day and end
 * after their last, and the others end 14 days after their last send once nothing is left to send. Scheduled hourly.
 */
#[Signature('campaigns:advance')]
#[Description('Start and end the Campaigns whose time has come')]
final class AdvanceCampaigns extends Command
{
    public function handle(): int
    {
        ['started' => $started, 'ended' => $ended] = CampaignLifecycle::advance();

        $this->components->info("Started {$started}, ended {$ended} ".str('Campaign')->plural($started + $ended).'.');

        return self::SUCCESS;
    }
}
