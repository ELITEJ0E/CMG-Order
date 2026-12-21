<?php

namespace App\Changes;

use App\Broadcasting\SmsTemplate;
use App\Broadcasting\Whatsapp\WhatsappTemplate;
use App\Segments\Segment;

/**
 * The names now of the CDP's own records that a Change Log row names by ID (a Broadcast's Segment and SMS template),
 * for the Change Log page (HITL 64), which is the Customer API's (ADR-025).
 */
final class CdpRecordNames
{
    /**
     * @param  list<int|string>  $ids
     * @return array<string, string>
     */
    public function segments(array $ids): array
    {
        return self::named(Segment::query()->whereKey($ids)->pluck('name', 'id')->all());
    }

    /**
     * @param  list<int|string>  $ids
     * @return array<string, string>
     */
    public function smsTemplates(array $ids): array
    {
        return self::named(SmsTemplate::query()->whereKey($ids)->pluck('name', 'id')->all());
    }

    /**
     * @param  list<int|string>  $ids
     * @return array<string, string>
     */
    public function whatsappTemplates(array $ids): array
    {
        return self::named(WhatsappTemplate::query()->whereKey($ids)->pluck('name', 'id')->all());
    }

    /**
     * @param  array<int, string>  $names
     * @return array<string, string>
     */
    private static function named(array $names): array
    {
        return collect($names)->mapWithKeys(fn (string $name, int $id): array => [(string) $id => $name])->all();
    }
}
