<?php

namespace App\Automations\Builder;

use App\Automations\Automation;
use App\Automations\AutomationLog;
use App\Customer\Offers\Offer;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Turns an Automation on, or saves its changes, from the builder's automation mode (K8b), once AutomationPlanCheck finds
 * nothing missing: its trigger, name, timing, Send At and Preferred Outlet, its Voucher, and its message as a Campaign
 * send keeps it (PlanMessage::columns), with the plan kept for the builder to reopen. A new one is on from now (D14);
 * one Automation a trigger per Tenant, which the database holds to. A change applies to the next Member it sends to;
 * it keeps its trigger, and stays on or off as it was.
 */
final readonly class AutomationBuilder
{
    public function __construct(private AutomationLog $log) {}

    /**
     * Turn On Automation: a new Automation, on.
     *
     * @throws CannotSaveAutomation
     */
    public function turnOn(int $userId, AutomationPlan $plan): Automation
    {
        try {
            return $this->log->together(function () use ($userId, $plan): Automation {
                $automation = Automation::query()->create([
                    ...self::columns($plan),
                    'trigger' => $plan->trigger,
                    'active_since' => now(),
                    'created_by' => $userId,
                ]);
                $this->log->saved($userId, 'automation.create', $automation);

                return $automation;
            });
        } catch (UniqueConstraintViolationException) {
            throw new CannotSaveAutomation(__('Another automation was just set up on this trigger. Edit it instead.'));
        }
    }

    /**
     * Save Changes: the plan onto the Automation, its trigger kept.
     *
     * @throws CannotSaveAutomation
     */
    public function saveChanges(int $userId, AutomationPlan $plan, Automation $automation): Automation
    {
        return $this->log->together(function () use ($userId, $plan, $automation): Automation {
            $locked = Automation::query()->lockForUpdate()->findOrFail($automation->id);

            if ($plan->trigger !== $locked->trigger) {
                throw new CannotSaveAutomation(__('An automation keeps its trigger. To use another, set up a new automation.'));
            }

            $locked->update(self::columns($plan));
            $this->log->saved($userId, 'automation.update', $locked);

            return $locked;
        });
    }

    /**
     * The columns the builder sets.
     *
     * @return array<string, mixed>
     */
    private static function columns(AutomationPlan $plan): array
    {
        $message = $plan->message;

        return [
            'name' => $plan->name,
            'timing' => $plan->timing,
            'timing_value' => $plan->timingValue,
            'send_at' => $plan->sendTime(),
            'outlets' => $plan->outlets,
            ...Offer::columns($message->voucherId === null ? null : Offer::voucher($message->voucherId)),
            ...$message->columns(),
            'plan' => $plan->toArray(),
        ];
    }
}
