<?php

namespace App\Automations;

use App\Campaigns\CampaignLog;
use App\Changes\CdpChangeLog;
use App\Customer\Changes\ChangeArea;
use Closure;

/**
 * An Automation's changes in the Change Log (HITL 64), under Campaigns as the sidebar has it: set up and changed by the
 * builder (K8b), as a Campaign's are, then paused and resumed. It is in the CDP's own database, so each change runs in
 * `together`.
 */
final readonly class AutomationLog
{
    /** What staff set before the message, in the builder's order. */
    private const array SETUP = ['name', 'trigger', 'timing', 'timing_value', 'send_at', 'outlets', 'offer', 'voucher_id', 'offer_points', 'offer_days'];

    /** The message after its channels, as a Campaign send's are logged. */
    private const array MESSAGE = ['whatsapp_template_id', 'body', 'no_app_body', 'push_title', 'push_body', 'fills'];

    public function __construct(private CdpChangeLog $log) {}

    /**
     * @template T
     *
     * @param  Closure(): T  $change
     * @return T
     */
    public function together(Closure $change): mixed
    {
        return $this->log->together($change);
    }

    /**
     * Set up (`automation.create`) or changed (`automation.update`): what its save changed. Nothing is logged when
     * nothing did.
     */
    public function saved(int $userId, string $action, Automation $automation): bool
    {
        $changes = [
            ...$this->log->changes($automation, self::SETUP),
            ...CampaignLog::channelChange($automation),
            ...$this->log->changes($automation, self::MESSAGE),
        ];

        if ($changes === []) {
            return false;
        }

        $this->log->record($userId, ChangeArea::Campaigns, $action, self::subject($automation), $changes);

        return true;
    }

    /**
     * Switched off or on.
     */
    public function switched(int $userId, Automation $automation, bool $on): void
    {
        $this->log->record($userId, ChangeArea::Campaigns, $on ? 'automation.resume' : 'automation.pause', self::subject($automation), ['status' => $on ? ['paused', 'active'] : ['active', 'paused']]);
    }

    /**
     * @return array{0: string, 1: int, 2: string}
     */
    private static function subject(Automation $automation): array
    {
        return ['automation', $automation->id, $automation->name];
    }
}
