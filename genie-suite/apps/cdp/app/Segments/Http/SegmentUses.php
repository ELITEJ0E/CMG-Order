<?php

namespace App\Segments\Http;

use App\Automations\Automation;
use App\Automations\AutomationTrigger;
use App\Broadcasting\Broadcast;
use App\Broadcasting\BroadcastStatus;
use App\Segments\Segment;
use Illuminate\Database\Eloquent\Collection;

/**
 * What uses a Segment (CDP prototype v1.1 `seg-model.js` `usedIn`, deck p.08): the Campaign sends to it, cancelled
 * ones left out (a draft has none), and the Automation whose trigger reaches its Members, on or off
 * (AutomationTrigger::prebuiltSegment). Its page lists them in Used In, and All Segments counts them for In Use.
 */
final readonly class SegmentUses
{
    /**
     * Used In's rows: each Campaign send, the latest first, named as its Campaign's page names it (Send 2, Follow Up);
     * then the Automation, with the day it first sent (or was switched on) and the Members its runs have messaged.
     *
     * @return list<array{key: string, kind: 'campaign'|'automation', id: int, name: string, status: string, send: array{no: int|null, followUp: bool}|null, at: string|null, messaged: int|null}>
     */
    public function of(Segment $segment): array
    {
        $sends = Broadcast::query()
            ->with('campaign:id,name')
            ->where('segment_id', $segment->id)
            ->whereNotNull('campaign_id')
            ->where('status', '!=', BroadcastStatus::Cancelled)
            ->orderByDesc('send_at')
            ->orderByDesc('id')
            ->get();
        $numbers = self::numbers($sends->pluck('campaign_id')->unique()->values()->all());

        $rows = $sends->map(fn (Broadcast $send): array => [
            'key' => "send-{$send->id}",
            'kind' => 'campaign',
            'id' => (int) $send->campaign_id,
            'name' => (string) $send->campaign?->name,
            'status' => $send->status->value,
            'send' => ['no' => $numbers[$send->id] ?? null, 'followUp' => $send->follow_up !== null],
            'at' => $send->send_at->toIso8601String(),
            'messaged' => $send->recipients,
        ])->all();

        foreach ($this->automations($segment) as $automation) {
            $rows[] = [
                'key' => "automation-{$automation->id}",
                'kind' => 'automation',
                'id' => $automation->id,
                'name' => $automation->name,
                'status' => $automation->isActive() ? 'on' : 'off',
                'send' => null,
                'at' => ($automation->first_fired_at ?? $automation->active_since)?->toIso8601String(),
                'messaged' => (int) Broadcast::query()
                    ->whereIn('automation_run_id', $automation->runs()->select('id'))
                    ->sum('recipients'),
            ];
        }

        return $rows;
    }

    /**
     * How many Campaigns and Automations use each Segment, by Segment ID, for All Segments' In Use.
     *
     * @param  Collection<int, Segment>  $segments
     * @return array<int, int>
     */
    public function counts(Collection $segments): array
    {
        $campaigns = Broadcast::query()
            ->whereIn('segment_id', $segments->modelKeys())
            ->whereNotNull('campaign_id')
            ->where('status', '!=', BroadcastStatus::Cancelled)
            ->groupBy('segment_id')
            ->selectRaw('segment_id, count(distinct campaign_id) as campaigns')
            ->pluck('campaigns', 'segment_id');
        $reached = Automation::query()->pluck('trigger')
            ->map(fn (AutomationTrigger $trigger): ?string => $trigger->prebuiltSegment())
            ->filter()
            ->countBy();

        return $segments->mapWithKeys(fn (Segment $segment): array => [
            $segment->id => (int) $campaigns->get($segment->id, 0) + ($segment->prebuilt_key === null ? 0 : (int) $reached->get($segment->prebuilt_key, 0)),
        ])->all();
    }

    /**
     * The Automations whose trigger reaches the Segment's Members: at most one, as a Tenant has one a trigger.
     *
     * @return Collection<int, Automation>
     */
    private function automations(Segment $segment): Collection
    {
        $triggers = array_values(array_filter(
            AutomationTrigger::cases(),
            fn (AutomationTrigger $trigger): bool => $segment->prebuilt_key !== null && $trigger->prebuiltSegment() === $segment->prebuilt_key,
        ));

        return $triggers === [] ? new Collection : Automation::query()->whereIn('trigger', $triggers)->orderBy('id')->get();
    }

    /**
     * Each send's number within its Campaign, as the Campaign's page counts them: its sends in order, Follow Ups not
     * counted. By Broadcast ID; none for a Follow Up.
     *
     * @param  list<int>  $campaignIds
     * @return array<int, int>
     */
    private static function numbers(array $campaignIds): array
    {
        $numbers = [];
        $counted = [];

        Broadcast::query()
            ->whereIn('campaign_id', $campaignIds)
            ->whereNull('follow_up')
            ->orderBy('send_at')
            ->orderBy('id')
            ->get(['id', 'campaign_id'])
            ->each(function (Broadcast $send) use (&$numbers, &$counted): void {
                $counted[$send->campaign_id] = ($counted[$send->campaign_id] ?? 0) + 1;
                $numbers[$send->id] = $counted[$send->campaign_id];
            });

        return $numbers;
    }
}
