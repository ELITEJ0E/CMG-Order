<?php

namespace App\Automations\Builder;

use App\Automations\Automation;
use App\Automations\AutomationTiming;
use App\Automations\AutomationTrigger;
use App\Campaigns\Builder\PlanMessage;
use App\Messaging\MessageChannel;

/**
 * An Automation as the builder's automation mode has it (CDP prototype v1.1 `campaign-builder.html` with `auto`, K8b):
 * its trigger, name, timing and Send At, its Preferred Outlet, and its offer and message, which are a Campaign's
 * (PlanMessage). The Automation keeps it as it was saved (`automations.plan`), so the builder reopens as it was left;
 * AutomationPlanCheck says what it still needs, and AutomationBuilder turns it on or saves it.
 */
final readonly class AutomationPlan
{
    /** A set Send At: a half-hour from 09:00 to 20:30, inside the hours messages may go out (`SEND_TIMES`). */
    public const string FIRST_SEND_TIME = '09:00';

    public const string LAST_SEND_TIME = '20:30';

    /**
     * @param  list<string>|null  $outlets  the Preferred Outlet, null for All Outlets
     * @param  bool  $sendSet  A Set Time rather than the trigger's own time
     */
    public function __construct(
        public string $name = '',
        public ?AutomationTrigger $trigger = null,
        public ?AutomationTiming $timing = null,
        public ?int $timingValue = null,
        public bool $sendSet = false,
        public ?string $sendAt = null,
        public ?array $outlets = null,
        public PlanMessage $message = new PlanMessage,
        public bool $smsOwn = false,
        public bool $pushOwn = false,
        public int $step = 0,
    ) {}

    /**
     * From the builder's fields, or the plan as the Automation kept it: what is not there is not set.
     *
     * @param  array<string, mixed>  $plan
     */
    public static function fromArray(array $plan): self
    {
        $list = fn (mixed $value): array => is_array($value) ? array_values(array_unique(array_filter($value, is_string(...)))) : [];

        return new self(
            name: is_string($plan['name'] ?? null) ? trim($plan['name']) : '',
            trigger: AutomationTrigger::tryFrom((string) ($plan['trigger'] ?? '')),
            timing: AutomationTiming::tryFrom((string) ($plan['timing'] ?? '')),
            timingValue: is_numeric($plan['timing_value'] ?? null) ? (int) $plan['timing_value'] : null,
            sendSet: (bool) ($plan['send_set'] ?? false),
            sendAt: is_string($plan['send_at'] ?? null) && $plan['send_at'] !== '' ? $plan['send_at'] : null,
            outlets: is_array($plan['outlets'] ?? null) ? $list($plan['outlets']) : null,
            message: PlanMessage::fromArray($plan),
            smsOwn: (bool) ($plan['sms_own'] ?? false),
            pushOwn: (bool) ($plan['push_own'] ?? false),
            step: max(0, is_numeric($plan['step'] ?? null) ? (int) $plan['step'] : 0),
        );
    }

    /**
     * The plan the Automation was saved with, or, for one set up before the builder kept it (K8a's), its columns.
     */
    public static function ofAutomation(Automation $automation): self
    {
        if ($automation->plan !== null) {
            return self::fromArray([...$automation->plan, 'trigger' => $automation->trigger->value]);
        }

        return self::fromArray([
            'name' => $automation->name,
            'trigger' => $automation->trigger->value,
            'timing' => $automation->timing->value,
            'timing_value' => $automation->timing_value,
            'send_set' => $automation->send_at !== null,
            'send_at' => $automation->send_at,
            'outlets' => $automation->outlets,
            'voucher_id' => $automation->voucher_id,
            'channels' => $automation->channels?->map(fn (MessageChannel $channel): string => $channel->value)->values()->all() ?? [],
            'whatsapp_template_id' => $automation->whatsapp_template_id,
            'fills' => $automation->fills ?? [],
            'sms_body' => $automation->body,
            'sms_own' => $automation->body !== null,
            'no_app_body' => $automation->no_app_body,
            'push_title' => $automation->push_title,
            'push_body' => $automation->push_body,
            'push_own' => $automation->push_title !== null,
        ]);
    }

    /**
     * As the builder posts it, and the Automation keeps it.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'trigger' => $this->trigger?->value,
            'timing' => $this->timing?->value,
            'timing_value' => $this->timingValue,
            'send_set' => $this->sendSet,
            'send_at' => $this->sendAt,
            'outlets' => $this->outlets,
            ...$this->message->toArray(),
            'sms_own' => $this->smsOwn,
            'push_own' => $this->pushOwn,
            'step' => $this->step,
        ];
    }

    /**
     * Its Send At as the Automation keeps it: a set time for a timing in days, else null for the trigger's own time.
     */
    public function sendTime(): ?string
    {
        return $this->sendSet && $this->timing?->inDays() === true ? $this->sendAt : null;
    }

    /**
     * Whether a time is one A Set Time offers.
     */
    public static function isSendTime(string $time): bool
    {
        return preg_match('/^([01]\d|2[0-3]):(00|30)$/', $time) === 1 && $time >= self::FIRST_SEND_TIME && $time <= self::LAST_SEND_TIME;
    }
}
