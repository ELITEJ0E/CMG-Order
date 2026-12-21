<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Services\AiData\AiDataGrants;
use Genie\Auth\Access\Entitlement;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;

/**
 * Issues a data grant by hand (ADR-042), so the AI Engine can test its card client against /api/ai/v1 without
 * Laravel calling it. The token is printed once, on its own last line; only its hash is kept. In production it asks
 * first (--force skips the question).
 */
#[Signature('ai:grant
    {tenant : The Tenant\'s id}
    {--minutes=60 : How long it reads, at most a day}
    {--without-cdp : Leave out the CDP, so Members and Rewards cards are refused}
    {--force : Issue it in production without asking}')]
#[Description('Issue a data grant for a Tenant by hand, for the AI Engine to test /api/ai/v1 with')]
class IssueAiGrant extends Command
{
    use ConfirmableTrait;

    public function handle(AiDataGrants $grants): int
    {
        $minutes = filter_var($this->option('minutes'), FILTER_VALIDATE_INT);

        if ($minutes === false || $minutes < 1 || $minutes > AiDataGrants::MAX_BY_HAND_MINUTES) {
            $this->error('--minutes must be a whole number from 1 to '.AiDataGrants::MAX_BY_HAND_MINUTES.'.');

            return self::FAILURE;
        }

        $tenant = Tenant::query()->find($this->argument('tenant'));

        if ($tenant === null) {
            $this->error("There's no Tenant {$this->argument('tenant')}.");

            return self::FAILURE;
        }

        if (! $this->confirmToProceed()) {
            return self::FAILURE;
        }

        $entitlements = $this->option('without-cdp')
            ? [Entitlement::Dashboard->value]
            : [Entitlement::Dashboard->value, Entitlement::Cdp->value];
        $expiresAt = now()->addMinutes($minutes);

        $token = $grants->issueByHand($tenant->id, $entitlements, $expiresAt);

        $this->line(sprintf(
            'Grant for Tenant %d (%s), with %s, until %s. Send it as "Authorization: Bearer <grant>" to /api/ai/v1:',
            $tenant->id,
            $tenant->tenant_name,
            implode(', ', $entitlements),
            $expiresAt->toIso8601String(),
        ));
        $this->line($token);

        return self::SUCCESS;
    }
}
