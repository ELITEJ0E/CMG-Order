<?php

namespace App\Automations;

use App\Campaigns\CannotSendBroadcast;
use App\Campaigns\Outreach;
use App\Customer\Offers\IssueSource;
use App\Tenancy\CurrentTenant;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Delivers one Automation run to the Members it fired for (slice 10; K8a), as its Tenant: the offer first, then the
 * message on the first of its channels in the Tenant's channel order that reaches each Member (D6, ADR-046), each
 * keyed by the run so a retry does nothing twice. What refuses it (an ended Voucher, points while loyalty is off, a
 * text that no longer fits, a WhatsApp template no longer approved) is recorded on the run; the Automation goes on
 * with its next Moments. Turned off before the run goes out, it is not sent (K8c); turned off while it is being
 * queued, its queued messages are cancelled (AutomationSwitch).
 */
final class DeliverAutomationRun implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** Longer than every try and its backoff, so `automations:run` never queues a second while one waits. */
    public int $uniqueFor = 3 * 3600;

    public function __construct(public readonly int $tenantId, public readonly int $runId) {}

    public function uniqueId(): string
    {
        return (string) $this->runId;
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [60, 300, 900, 3600];
    }

    public function handle(Outreach $outreach, AutomationSwitch $switch): void
    {
        CurrentTenant::run($this->tenantId, function () use ($outreach, $switch): void {
            $run = AutomationRun::query()->with('automation')->find($this->runId);

            if ($run === null || $run->isSettled()) {
                return;
            }

            if (! $switch->stillOn($run)) {
                $run->forceFill(['failure' => self::turnedOff()])->save();

                return;
            }

            $memberIds = $run->firings()->fired()->distinct()->orderBy('member_id')->pluck('member_id')->all();

            try {
                // A Voucher's cap leaves Members out once its copies run out (ADR-041): they get no message either.
                // Giving again for the run returns the first issue and whom it left out, so a retry skips the same.
                if (($offer = $run->toOffer()) !== null) {
                    $given = $outreach->giveOfferUpToCap($offer, $memberIds, IssueSource::automationRun($run->id, $run->automation->name), $this->birthdays($run));
                    $run->offer_issue_id ??= $given['issue_id'];
                    $run->save();
                    $memberIds = array_values(array_diff($memberIds, $given['skipped']));
                }

                if ($run->message !== null && $memberIds !== []) {
                    $outreach->sendAutomationMessage($run, $memberIds);

                    if (! $switch->stillOn($run)) {
                        $run->forceFill(['failure' => self::turnedOff()])->save();

                        return;
                    }
                }

                $run->forceFill(['delivered_at' => now()])->save();
            } catch (CannotSendBroadcast $exception) {
                $run->forceFill(['failure' => $exception->getMessage()])->save();
            }
        });
    }

    /**
     * For a birthday Automation, the day each Member's copy is for: the birthday of the firing (the latest, if a Member
     * has two), so a Voucher that lasts to month end lasts to the end of the birthday's month, not the month it is
     * issued in. Empty for every other trigger.
     *
     * @return array<string, string> Member ID => `Y-m-d`
     */
    private function birthdays(AutomationRun $run): array
    {
        if ($run->automation->trigger !== AutomationTrigger::Birthday) {
            return [];
        }

        $days = [];

        foreach ($run->firings()->fired()->get(['member_id', 'occurred_on']) as $firing) {
            $day = $firing->occurred_on->toDateString();

            if (! isset($days[$firing->member_id]) || $day > $days[$firing->member_id]) {
                $days[$firing->member_id] = $day;
            }
        }

        return $days;
    }

    /**
     * Why a run was not sent: its Automation was turned off first. Vouchers it gave are kept.
     */
    public static function turnedOff(): string
    {
        return __('Not sent: the automation was turned off.');
    }

    public function failed(?Throwable $exception): void
    {
        CurrentTenant::run($this->tenantId, function (): void {
            $run = AutomationRun::query()->find($this->runId);

            if ($run !== null && ! $run->isSettled()) {
                $run->forceFill(['failure' => __('Something went wrong while sending it.')])->save();
            }
        });
    }
}
