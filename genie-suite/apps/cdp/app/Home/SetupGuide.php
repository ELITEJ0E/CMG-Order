<?php

namespace App\Home;

use App\Broadcasting\Broadcast;
use App\Broadcasting\BroadcastStatus;
use App\Customer\CustomerSetup;
use Genie\Auth\Access\Entitlement;
use Genie\Auth\Access\Permission;
use Illuminate\Support\Facades\Gate;
use LogicException;

/**
 * The Setup Guide (CDP hi-fi `setup.html` and the top bar's Setup icon; HITL 3 group A, A5): the steps a new Tenant
 * takes before the CDP is fully in use, shared by its staff. A step is done once the records say so, or once staff
 * mark it done by hand (or skip it), as a step whose defaults suit the Tenant has nothing to save. A step for a
 * product the Tenant has not bought is left out: Create your first voucher needs the Mobile App. Import your members
 * is left out for those who may not import (CDP Admins only, HITL 60), and Add banners and pop-ups for those who do
 * not manage Campaigns (D6): no one else could open them.
 */
final readonly class SetupGuide
{
    public function __construct(private CustomerSetup $customer) {}

    /**
     * The Tenant's steps in order. `ticked` is a step marked done by hand, which can be unmarked; `locked` one waiting
     * for the step before it.
     *
     * @return list<array{key: string, group: string, href: string, done: bool, ticked: bool, locked: bool}>
     */
    public function steps(): array
    {
        $steps = $this->available();
        $records = [
            ...$this->customer->done(),
            'campaign' => Broadcast::query()->whereNotNull('campaign_id')->whereIn('status', [BroadcastStatus::Sending, BroadcastStatus::Sent])->exists(),
        ];
        $ticked = SetupTick::query()->pluck('step')->map(fn (SetupStep $step): string => $step->value)->all();
        $done = fn (SetupStep $step): bool => $records[$step->value] || in_array($step->value, $ticked, true);

        return array_map(fn (SetupStep $step): array => [
            'key' => $step->value,
            'group' => $step->group(),
            'href' => $step->href(),
            'done' => $done($step),
            'ticked' => ! $records[$step->value] && in_array($step->value, $ticked, true),
            'locked' => ($first = $step->lockedBy()) !== null && in_array($first, $steps, true) && ! $done($first),
        ], $steps);
    }

    /**
     * Marks the step done by hand, or unmarks one marked by hand. A step the records say is done stays done.
     *
     * @throws LogicException for a step waiting for the one before it, or one the Tenant does not have
     */
    public function toggle(SetupStep $step, int $userId): void
    {
        $row = collect($this->steps())->firstWhere('key', $step->value) ?? throw new LogicException("The Tenant has no {$step->value} step.");

        if ($row['locked']) {
            throw new LogicException("The {$step->value} step waits for the one before it.");
        }

        if ($row['ticked']) {
            SetupTick::query()->where('step', $step)->delete();
        } elseif (! $row['done']) {
            SetupTick::query()->create(['step' => $step, 'ticked_by' => $userId]);
        }
    }

    /**
     * Skips every step not done yet, as the prototype's Skip all: a locked one too.
     */
    public function skipAll(int $userId): void
    {
        foreach ($this->steps() as $row) {
            if (! $row['done']) {
                SetupTick::query()->firstOrCreate(['step' => $row['key']], ['ticked_by' => $userId]);
            }
        }
    }

    /**
     * @return list<SetupStep>
     */
    private function available(): array
    {
        return array_values(array_filter(SetupStep::cases(), fn (SetupStep $step): bool => match ($step) {
            // Vouchers and referrals are the Mobile App's.
            SetupStep::Voucher, SetupStep::Referral => Gate::allows(Entitlement::MobileApp->value),
            SetupStep::Import => Gate::allows('importMembers'),
            // Every Tenant has the Mini Program's pop-up (D6); the editor is for staff who manage Campaigns.
            SetupStep::Content => Gate::allows(Permission::ManageCampaigns->value),
            default => true,
        }));
    }
}
