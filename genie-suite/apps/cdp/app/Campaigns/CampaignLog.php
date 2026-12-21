<?php

namespace App\Campaigns;

use App\Automations\Automation;
use App\Broadcasting\Broadcast;
use App\Changes\CdpChangeLog;
use App\Customer\Changes\ChangeArea;
use App\Messaging\MessageChannel;
use Closure;
use Illuminate\Database\Eloquent\Model;

/**
 * A Campaign's changes and its Broadcasts' in the Change Log (HITL 64). A Broadcast's row names its Campaign, the record
 * with a page, and carries the Broadcast's ID. Both are in the CDP's own database, so each change runs in `together`.
 */
final readonly class CampaignLog
{
    /** The Campaign's columns staff set: a self-promote Campaign's Promotion Spend too (K6c). */
    public const array CAMPAIGN = ['name', ...Campaign::OFFER_COLUMNS, 'promotion_spend'];

    /** The Broadcast's columns staff set; its channels are logged as `channel` (see channelChange). */
    public const array BROADCAST = ['segment_id', 'body', 'push_title', 'push_body', 'whatsapp_template_id', 'fills', 'no_app_body', 'leave_out_recent', 'follow_up', 'send_at'];

    public function __construct(private CdpChangeLog $log) {}

    /**
     * @template T
     *
     * @param  Closure(): T  $change
     * @return T
     */
    public function together(Closure $change): mixed
    {
        return $this->log->together($change);
    }

    public function campaign(int $userId, string $action, Campaign $campaign): bool
    {
        return $this->log->saved($userId, ChangeArea::Campaigns, $action, $campaign, self::subject($campaign), self::CAMPAIGN);
    }

    /**
     * A draft deleted (K6c).
     */
    public function deleted(int $userId, Campaign $campaign): void
    {
        $this->log->record($userId, ChangeArea::Campaigns, 'campaign.delete', self::subject($campaign), []);
    }

    /**
     * A Broadcast scheduled or changed: the columns its save changed. Nothing is logged when none did.
     */
    public function broadcast(int $userId, string $action, Broadcast $broadcast, Campaign $campaign): bool
    {
        $changes = [...self::channelChange($broadcast), ...$this->log->changes($broadcast, self::BROADCAST)];
        // In the order the form shows them, as before the channels were stored as a set.
        $changes = array_replace(array_intersect_key(array_flip(['segment_id', 'channel']), $changes), $changes);

        if ($changes === []) {
            return false;
        }

        $this->recordBroadcast($userId, $action, $broadcast, $campaign, $changes);

        return true;
    }

    /**
     * @param  array<string, array{0: mixed, 1: mixed}>  $changes
     */
    public function recordBroadcast(int $userId, string $action, Broadcast $broadcast, Campaign $campaign, array $changes): void
    {
        $this->log->record($userId, ChangeArea::Campaigns, $action, self::subject($campaign), ['broadcast' => [null, $broadcast->id], ...$changes]);
    }

    /**
     * What a save changed of a Broadcast's or an Automation's channels (K8b), logged as `channel`, the name older rows
     * have, so the Change Log reads them all alike.
     *
     * @param  Broadcast|Automation  $record
     * @return array<string, array{0: string|null, 1: string|null}>
     */
    public static function channelChange(Model $record): array
    {
        $after = $record->channels === null ? null : self::channelName($record->channels);

        if ($record->wasRecentlyCreated) {
            return $after === null ? [] : ['channel' => [null, $after]];
        }

        if (! $record->wasChanged('channels')) {
            return [];
        }

        $raw = $record->getPrevious()['channels'] ?? null;
        $before = $raw === null ? null : self::channelName(array_map(MessageChannel::from(...), (array) json_decode((string) $raw, true)));

        return $before === $after ? [] : ['channel' => [$before, $after]];
    }

    /**
     * The channels in order, comma separated (`whatsapp,sms`). Rows from before K10 may name a set the midfi way
     * (`sms`, `push`, `push_or_sms`); the Change Log reads both.
     *
     * @param  iterable<MessageChannel>  $channels
     */
    private static function channelName(iterable $channels): string
    {
        $values = [];

        foreach ($channels as $channel) {
            $values[] = $channel->value;
        }

        return implode(',', $values);
    }

    /**
     * @return array{0: string, 1: int, 2: string}
     */
    private static function subject(Campaign $campaign): array
    {
        return ['campaign', $campaign->id, $campaign->name];
    }
}
