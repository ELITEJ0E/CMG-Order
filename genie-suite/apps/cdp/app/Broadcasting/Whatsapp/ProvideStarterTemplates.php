<?php

namespace App\Broadcasting\Whatsapp;

use App\Models\Tenant;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Gives every CDP Tenant the Beely starter WhatsApp templates it has not had, and submits the starter drafts Meta has
 * not seen (StarterTemplates). It runs on deploy, after migrations, and for a Tenant when the CDP first sees it.
 */
#[Signature('whatsapp:provide-starters {--tenant= : Only this Tenant}')]
#[Description('Give every Tenant the Beely starter WhatsApp templates, submitted to Meta')]
final class ProvideStarterTemplates extends Command
{
    public function handle(StarterTemplates $starters): int
    {
        $tenantIds = Tenant::query()
            ->when($this->option('tenant') !== null, fn ($query) => $query->whereKey((int) $this->option('tenant')))
            ->orderBy('id')
            ->pluck('id');
        $added = 0;
        $submitted = 0;

        foreach ($tenantIds as $tenantId) {
            ['added' => $one, 'submitted' => $sent] = $starters->provide($tenantId);
            $added += $one;
            $submitted += $sent;
        }

        $this->components->info("Starter templates for {$tenantIds->count()} ".str('Tenant')->plural($tenantIds->count()).": {$added} added, {$submitted} submitted to Meta.");

        return self::SUCCESS;
    }
}
