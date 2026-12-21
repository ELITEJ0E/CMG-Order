<?php

namespace App\Automations\Http;

use App\Automations\Automation;
use App\Automations\AutomationTrigger;
use App\Campaigns\Http\CampaignsController;
use App\Campaigns\Http\Results;
use App\Customer\Vouchers\VoucherWallets;
use App\Messaging\MessageChannel;

/**
 * All Automations (CDP prototype v1.1 `auto-campaigns.html`; K8c): every Automation, a row each with what it is
 * (on or off, trigger, timing, Voucher, channels) and its figures this month from the warehouse, as of the last Closed
 * Day; and Not Set Up, the triggers with none yet, each to set up. A Tenant has at most one Automation a trigger, so
 * the page holds them all and tabs, searches, filters and sorts them itself.
 */
final readonly class AutomationList
{
    public function __construct(private Results $results, private VoucherWallets $wallets) {}

    /**
     * @return array<string, mixed>
     */
    public function props(): array
    {
        $automations = Automation::query()->orderByRaw('lower(name)')->get();
        $vouchers = $this->wallets->names($automations->pluck('voucher_id')->filter()->map(fn (mixed $id): int => (int) $id)->values()->all());
        $notSetUp = array_map(fn (AutomationTrigger $trigger): string => $trigger->value, Automation::freeTriggers());
        $can = CampaignsController::can();

        return [
            'automations' => $automations->map(fn (Automation $automation): array => [
                'id' => $automation->id,
                'name' => $automation->name,
                'trigger' => $automation->trigger->value,
                'timing' => $automation->timing->value,
                'timingValue' => $automation->timing_value,
                'active' => $automation->isActive(),
                'voucher' => $automation->voucher_id === null ? null : ($vouchers[$automation->voucher_id] ?? __('Voucher :id', ['id' => $automation->voucher_id])),
                'channels' => $automation->channels?->map(fn (MessageChannel $channel): string => $channel->value)->values()->all() ?? [],
            ])->values()->all(),
            'figures' => fn (): array => $this->results->automationList($automations->modelKeys()),
            'notSetUp' => $notSetUp,
            // Add Automation, while a trigger has none (one a trigger per Tenant).
            'can' => [...$can, 'add' => $can['manage'] && $notSetUp !== []],
        ];
    }
}
