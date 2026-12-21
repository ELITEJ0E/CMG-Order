<?php

namespace App\Automations;

/**
 * The Automations that reward Members on their own (CDP prototype v1.1 `loyalty-settings.html`, Related Reward Pages:
 * Birthday Treat and Complete Your Profile): Loyalty Rules, in the Customer API, reads them only through here
 * (ADR-025), to say what each gives and to open it.
 */
final readonly class RewardAutomations
{
    /** The triggers Loyalty Rules names, by its row. */
    public const array ROWS = ['birthday' => AutomationTrigger::Birthday, 'profile' => AutomationTrigger::ProfileCompleted];

    /**
     * By row, the Automation on its trigger (one a trigger per Tenant), or null while none is set up.
     *
     * @return array<'birthday'|'profile', array{id: int, name: string, voucherId: int|null, on: bool}|null>
     */
    public function all(): array
    {
        $automations = Automation::query()->whereIn('trigger', array_values(self::ROWS))->get()->keyBy(fn (Automation $automation): string => $automation->trigger->value);

        return array_map(function (AutomationTrigger $trigger) use ($automations): ?array {
            $automation = $automations->get($trigger->value);

            return $automation === null ? null : [
                'id' => $automation->id,
                'name' => $automation->name,
                'voucherId' => $automation->voucher_id,
                'on' => $automation->isActive(),
            ];
        }, self::ROWS);
    }
}
