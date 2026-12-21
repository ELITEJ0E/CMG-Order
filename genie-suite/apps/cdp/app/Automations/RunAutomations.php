<?php

namespace App\Automations;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Queues a run of every active Automation, for every Tenant (slice 10), and queues again the delivery of any run
 * whose job was lost. Scheduled every 5 minutes.
 */
#[Signature('automations:run')]
#[Description('Run the active Automations on their new Member Moments')]
final class RunAutomations extends Command
{
    /** A run not delivered this long after it was taken has lost its job: every try and its backoff fit inside it. */
    public const int STUCK_HOURS = 3;

    public function handle(): int
    {
        $automations = Automation::query()->withoutGlobalScope('tenant')->whereNotNull('active_since')->orderBy('id')->get(['id', 'tenant_id']);

        foreach ($automations as $automation) {
            RunAutomation::dispatch($automation->tenant_id, $automation->id);
        }

        $stuck = AutomationRun::query()->withoutGlobalScope('tenant')
            ->whereNull('delivered_at')->whereNull('failure')->where('created_at', '<', now()->subHours(self::STUCK_HOURS))
            ->get(['id', 'tenant_id']);

        foreach ($stuck as $run) {
            DeliverAutomationRun::dispatch($run->tenant_id, $run->id);
        }

        $this->components->info("Queued {$automations->count()} ".str('Automation')->plural($automations->count()).", {$stuck->count()} ".str('run')->plural($stuck->count()).' again.');

        return self::SUCCESS;
    }
}
