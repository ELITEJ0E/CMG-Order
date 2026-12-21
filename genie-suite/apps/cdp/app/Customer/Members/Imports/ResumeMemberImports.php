<?php

namespace App\Customer\Members\Imports;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Queues again the imports whose job was lost (a worker stopped between steps): running, with no step for a while.
 * A step is done once however often it is queued, so this is harmless.
 */
#[Signature('member-imports:resume')]
#[Description('Queue again the Member imports whose job was lost')]
final class ResumeMemberImports extends Command
{
    /** Longer than a job's attempts take (3 × 80 seconds and the backoff), so a live import is left alone. */
    public const int STALE_MINUTES = 15;

    public function handle(): int
    {
        $imports = MemberImport::query()->withoutGlobalScope('tenant')
            ->whereIn('status', ImportStatus::running())
            ->where('updated_at', '<', now()->subMinutes(self::STALE_MINUTES))
            ->get(['id', 'tenant_id']);

        foreach ($imports as $import) {
            dispatch(new RunMemberImport($import->tenant_id, $import->id));
        }

        $this->components->info("Queued {$imports->count()} stalled Member ".str('import')->plural($imports->count()).'.');

        return self::SUCCESS;
    }
}
