<?php

namespace App\Automations;

/**
 * How often an Automation reaches a Member (CDP prototype v1.1, K8a): once per occasion (a birthday's year, a tier),
 * and for lapsed and near tier, at most once in the trigger's days, by what it fired before and in this run. Read
 * under the Automation's lock, so two runs never both fire.
 */
final class OnceRule
{
    /** @var array<string, array<string, true>> by Member, the occasions it fired for */
    private array $occasions = [];

    /** @var array<string, true> the Members it fired for within the trigger's days */
    private array $recent = [];

    private readonly ?int $capDays;

    /**
     * @param  list<string>  $memberIds
     */
    public function __construct(Automation $automation, array $memberIds)
    {
        $this->capDays = $automation->trigger->capDays();
        $since = $this->capDays === null ? null : now()->subDays($this->capDays);

        $fired = AutomationFiring::query()->fired()
            ->where('automation_id', $automation->id)
            ->whereIn('member_id', array_values(array_unique($memberIds)))
            ->where(fn ($query) => $query->whereNotNull('occasion')->when($since, fn ($query) => $query->orWhere('fired_at', '>', $since)))
            ->get(['member_id', 'occasion', 'fired_at']);

        foreach ($fired as $firing) {
            if ($firing->occasion !== null) {
                $this->occasions[$firing->member_id][$firing->occasion] = true;
            }

            if ($since !== null && $firing->fired_at->greaterThan($since)) {
                $this->recent[$firing->member_id] = true;
            }
        }
    }

    public function allows(string $memberId, ?string $occasion): bool
    {
        return ! ($occasion !== null && isset($this->occasions[$memberId][$occasion]))
            && ! ($this->capDays !== null && isset($this->recent[$memberId]));
    }

    public function fired(string $memberId, ?string $occasion): void
    {
        if ($occasion !== null) {
            $this->occasions[$memberId][$occasion] = true;
        }

        if ($this->capDays !== null) {
            $this->recent[$memberId] = true;
        }
    }
}
