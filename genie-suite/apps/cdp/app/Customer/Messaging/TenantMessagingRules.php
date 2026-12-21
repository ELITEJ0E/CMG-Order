<?php

namespace App\Customer\Messaging;

use App\Customer\CustomerModel;
use App\Messaging\MessageChannel;
use App\Tenancy\BelongsToTenant;
use Illuminate\Support\Carbon;

/**
 * The stored row of a Tenant's Messaging Rules (slice 10, D10). A Tenant without one has the defaults.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $quiet_from
 * @property string $quiet_until
 * @property int $cap_messages
 * @property int $cap_days
 * @property list<string> $channel_order
 * @property int|null $updated_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class TenantMessagingRules extends CustomerModel
{
    use BelongsToTenant;

    protected $table = 'messaging_rules';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'cap_messages' => 'integer',
            'cap_days' => 'integer',
            'channel_order' => 'array',
        ];
    }

    public function rules(): MessagingRules
    {
        // Postgres returns times as HH:MM:SS.
        return new MessagingRules(
            substr($this->quiet_from, 0, 5), substr($this->quiet_until, 0, 5), $this->cap_messages, $this->cap_days,
            MessageChannel::order($this->channel_order ?? []) ?? MessageChannel::REACH,
        );
    }
}
