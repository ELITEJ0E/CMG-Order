<?php

namespace App\Customer\Members;

use App\Customer\CustomerModel;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * One change to a Member's consent on one channel. Rows are only ever added: the Member's consent on a channel is
 * its latest row, and with no row there is none.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $member_id
 * @property Channel $channel
 * @property bool $granted
 * @property ConsentSource $source
 * @property string|null $outlet_id
 * @property string|null $pos_staff_id
 * @property int|null $user_id
 * @property ConsentRequestVia|null $request_via
 * @property Carbon $recorded_at
 */
class MemberConsent extends CustomerModel
{
    use BelongsToTenant;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'channel' => Channel::class,
            'granted' => 'boolean',
            'source' => ConsentSource::class,
            'request_via' => ConsentRequestVia::class,
            'recorded_at' => 'datetime',
        ];
    }

    /**
     * Only each Member's latest row per channel: their consent now.
     *
     * @param  Builder<MemberConsent>  $query
     */
    public function scopeCurrent(Builder $query): void
    {
        $query->distinct('member_id', 'channel')
            ->orderBy('member_id')
            ->orderBy('channel')
            ->orderByDesc('recorded_at')
            ->orderByDesc('id');
    }
}
