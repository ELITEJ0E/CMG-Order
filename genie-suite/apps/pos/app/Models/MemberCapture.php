<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A customer's number, name, email and consent taken on an order with no CDP to hand (MemberCaptured, B11), kept only
 * until the CDP has the completed order (PDPA): encrypted at rest, and never in the order's document, its change feed,
 * the stored command or the outbox. App\Cdp\MemberCaptures writes and deletes it.
 *
 * @property string $order_id
 * @property int $tenant_id
 * @property string $command_id the MemberCaptured that took it
 * @property string $phone E.164
 * @property string|null $first_name
 * @property string|null $email
 * @property array{sms: bool, email: bool, whatsapp: bool} $consent
 * @property string $asked_by the staff member who asked
 * @property Carbon $captured_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class MemberCapture extends Model
{
    use BelongsToTenant;

    protected $primaryKey = 'order_id';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = ['*'];

    protected $hidden = ['phone', 'first_name', 'email'];

    protected function casts(): array
    {
        return [
            'tenant_id' => 'integer',
            'phone' => 'encrypted',
            'first_name' => 'encrypted',
            'email' => 'encrypted',
            'consent' => 'array',
            'captured_at' => 'datetime',
        ];
    }
}
