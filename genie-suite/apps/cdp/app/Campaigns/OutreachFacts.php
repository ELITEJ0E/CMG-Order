<?php

namespace App\Campaigns;

use App\Automations\Automation;

/**
 * What Campaign Performance groups a Campaign or an Automation by (K9; `campaign-trends.js` `groupOf`): its name and
 * page, its Campaign Type (One-off, Scheduled or Automation) and its goal, an Automation under the goal it serves
 * (`GOAL_AUTO`) or Other Automations; and whether it asks for no order (an announcement, a profile offer), which the
 * Response Rate leaves out.
 */
final readonly class OutreachFacts
{
    public const OTHER_AUTOMATIONS = 'other_automations';

    /**
     * @param  'once'|'repeating'|'automation'  $type
     * @param  string|null  $trigger  an Automation's
     */
    public function __construct(
        public string $key,
        public string $name,
        public string $type,
        public string $goal,
        public bool $asks,
        public ?string $trigger = null,
    ) {}

    public static function ofCampaign(Campaign $campaign): self
    {
        return new self(
            key: self::campaignKey($campaign->id),
            name: $campaign->name,
            type: $campaign->timing === CampaignTiming::Repeating ? 'repeating' : 'once',
            goal: $campaign->goal->value,
            asks: $campaign->goal === CampaignGoal::Announcement || $campaign->getAttribute('offer') === 'profile',
        );
    }

    public static function ofAutomation(Automation $automation): self
    {
        $goal = collect(CampaignGoal::cases())->first(fn (CampaignGoal $goal): bool => $goal->automationTrigger() === $automation->trigger);

        return new self(
            key: self::automationKey($automation->id),
            name: $automation->name,
            type: 'automation',
            goal: $goal?->value ?? self::OTHER_AUTOMATIONS,
            asks: false,
            trigger: $automation->trigger->value,
        );
    }

    public static function campaignKey(int $id): string
    {
        return "c{$id}";
    }

    public static function automationKey(int $id): string
    {
        return "a{$id}";
    }

    public function isAutomation(): bool
    {
        return $this->type === 'automation';
    }

    /**
     * Its page.
     */
    public function href(): string
    {
        $id = substr($this->key, 1);

        return $this->isAutomation() ? "/automations/{$id}" : "/campaigns/{$id}";
    }
}
