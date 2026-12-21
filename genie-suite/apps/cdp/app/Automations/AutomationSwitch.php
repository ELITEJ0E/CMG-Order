<?php

namespace App\Automations;

use App\Broadcasting\Broadcast;
use App\Customer\Messaging\BroadcastMessages;
use Illuminate\Support\Facades\DB;

/**
 * Turns an Automation off and on (K8c), as the prototype's confirmation says: turned off, no new messages are sent and
 * its queued ones are cancelled, on every channel; vouchers already given are kept. Turned on, it sends what falls due
 * from then (D14). Each switch is logged.
 *
 * A run still being delivered when it is turned off is ordered against it by the Automation's lock: the run checks it
 * after queuing its messages (stillOn), so either the switch sees the run's Broadcast or the run sees the switch.
 */
final readonly class AutomationSwitch
{
    /**
     * Runs younger than this may still have messages queued: longer than the quiet hours or WhatsApp's daily limit
     * hold one. Older runs' messages have all gone out, failed or been skipped.
     */
    public const int QUEUED_WITHIN_DAYS = 7;

    public function __construct(private AutomationLog $log, private BroadcastMessages $messages) {}

    /**
     * Turns it off and cancels its queued messages. Nothing happens when it is already off.
     */
    public function turnOff(int $userId, Automation $automation): void
    {
        $this->log->together(function () use ($userId, $automation): void {
            $locked = Automation::query()->lockForUpdate()->findOrFail($automation->id);

            if (! $locked->isActive()) {
                return;
            }

            $locked->forceFill(['active_since' => null])->save();
            $this->log->switched($userId, $locked, false);
            $this->messages->cancel(self::recentBroadcasts($locked));
        });
    }

    /**
     * Turns it on, from now. Nothing happens when it is already on.
     */
    public function turnOn(int $userId, Automation $automation): void
    {
        $this->log->together(function () use ($userId, $automation): void {
            $locked = Automation::query()->lockForUpdate()->findOrFail($automation->id);

            if ($locked->isActive()) {
                return;
            }

            $locked->forceFill(['active_since' => now()])->save();
            $this->log->switched($userId, $locked, true);
        });
    }

    /**
     * Whether the run's Automation is still on as it was when the run was made. Off, or turned off and on since, the
     * run's Broadcast, if it has one by now, is cancelled: the switch could not see it yet.
     */
    public function stillOn(AutomationRun $run): bool
    {
        return DB::transaction(function () use ($run): bool {
            $automation = Automation::query()->lockForUpdate()->find($run->automation_id);

            if ($automation !== null && $automation->isActive() && $automation->active_since->lessThanOrEqualTo($run->created_at)) {
                return true;
            }

            $broadcastIds = Broadcast::query()->where('automation_run_id', $run->id)->pluck('id')->all();

            if ($broadcastIds !== []) {
                $this->messages->cancel($broadcastIds);
            }

            return false;
        });
    }

    /**
     * @return list<int>
     */
    private static function recentBroadcasts(Automation $automation): array
    {
        return Broadcast::query()
            ->whereIn('automation_run_id', AutomationRun::query()->select('id')
                ->where('automation_id', $automation->id)
                ->where('created_at', '>', now()->subDays(self::QUEUED_WITHIN_DAYS)))
            ->pluck('id')->all();
    }
}
