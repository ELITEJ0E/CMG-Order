<?php

namespace App\Customer\Pos;

use App\Customer\CustomerModel;
use App\Tenancy\BelongsToTenant;
use Illuminate\Support\Carbon;

/**
 * A POS Event in the CDP's inbox (slice 5), from Genie POS or the Mini Program Backend (ADR-029): stored as delivered, once per `event_id`, then processed by its
 * job. **Never deleted** (the user, 2026-11-02: "Do not throw away order data"): with the POS Order's lines, totals
 * and refunds (slice 12d, D11), it keeps everything a producer sent, every version and any field beyond the contract
 * (D15). Only an offline capture's phone, name and email leave it, once it is processed: they are the Member's, not
 * the order's.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $event_id
 * @property string $event_type
 * @property int $event_version
 * @property Carbon $occurred_at
 * @property array<string, mixed> $payload the whole envelope
 * @property PosEventStatus $status
 * @property string|null $failure a code, e.g. member_not_found
 * @property string|null $failure_detail
 * @property int|null $superseded_by_version the order's version when a superseded event arrived
 * @property Carbon $received_at
 * @property Carbon|null $processed_at when it was processed, superseded or failed
 */
class PosEvent extends CustomerModel
{
    use BelongsToTenant;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'event_version' => 'integer',
            'occurred_at' => 'datetime',
            'payload' => 'array',
            'status' => PosEventStatus::class,
            'superseded_by_version' => 'integer',
            'received_at' => 'datetime',
            'processed_at' => 'datetime',
        ];
    }

    public function producer(): Producer
    {
        return Producer::from($this->payload['producer']);
    }

    /**
     * Replaces an offline capture's phone, name and email with the Member it reached, or null when it reached none
     * (D15). The rest of the payload stays byte for byte as stored: it is changed in the database, never re-encoded.
     */
    public function forgetPersonalData(?string $memberId): void
    {
        if (! isset($this->data()['member']['phone'])) {
            return;
        }

        $member = $memberId === null ? null : ['member_id' => $memberId];

        $this->getConnection()->update(
            "update pos_events set payload = jsonb_set(payload, '{data,member}', ?::jsonb) where id = ?",
            [json_encode($member, JSON_THROW_ON_ERROR), $this->id],
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function data(): array
    {
        return is_array($this->payload['data'] ?? null) ? $this->payload['data'] : [];
    }
}
