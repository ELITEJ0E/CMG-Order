<?php

namespace App\Customer\Reservations;

use App\Customer\CustomerModel;
use App\Customer\Orders\PosOrder;
use App\Customer\Vouchers\MemberVoucher;
use App\Http\Api\ApiProblem;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Something held for an order until it is completed: points, for points-to-cash on a mini program order (slice 13b,
 * ADR-029), or a copy of a Voucher, on a mobile app order (slice 7). The order's `OrderCompleted` confirms it by
 * listing it. The Member may release it before then, and one that is neither expires. A confirmation always wins, even
 * after expiry or a release (P3, R10): the order was paid with the discount.
 *
 * @property string $id
 * @property int $tenant_id
 * @property ReservationKind $kind
 * @property string $member_id
 * @property string $pos_order_id
 * @property string $outlet_id
 * @property int|null $points
 * @property string|null $member_voucher_id
 * @property int $discount in sen
 * @property list<array{line_id: string, discount: int, units?: int, worth?: int}>|null $lines a Voucher hold's, per line (OffTheOrder::heldLines); null off the bill as a whole, cash or bonus points
 * @property string $currency
 * @property ReservationStatus $status
 * @property Carbon $expires_at
 * @property Carbon|null $confirmed_at
 * @property bool $confirmed_late
 * @property Carbon|null $released_at
 * @property Carbon|null $returned_at a Voucher reservation's: when a void or full refund of its order gave its copy back (slice 06b, D10)
 * @property Carbon $created_at
 * @property-read MemberVoucher|null $memberVoucher
 */
class Reservation extends CustomerModel
{
    use BelongsToTenant;
    use HasUuids;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'kind' => ReservationKind::class,
            'points' => 'integer',
            'discount' => 'integer',
            'lines' => 'array',
            'status' => ReservationStatus::class,
            'expires_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'confirmed_late' => 'boolean',
            'released_at' => 'datetime',
            'returned_at' => 'datetime',
        ];
    }

    /**
     * A Voucher reservation's copy.
     *
     * @return BelongsTo<MemberVoucher, $this>
     */
    public function memberVoucher(): BelongsTo
    {
        return $this->belongsTo(MemberVoucher::class);
    }

    /**
     * What the hold takes off each of the order's lines, as the API answers it: only the lines something comes off.
     *
     * @return list<array{line_id: string, discount: int}>|null
     */
    public function discountLines(): ?array
    {
        if ($this->lines === null) {
            return null;
        }

        return array_values(array_map(
            fn (array $line): array => ['line_id' => (string) $line['line_id'], 'discount' => (int) $line['discount']],
            array_filter($this->lines, fn (array $line): bool => (int) $line['discount'] > 0),
        ));
    }

    /**
     * Held and not yet due to expire.
     *
     * @param  Builder<Reservation>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->where($query->qualifyColumn('status'), ReservationStatus::Held)->where($query->qualifyColumn('expires_at'), '>', now());
    }

    /**
     * @throws ApiProblem when the order was reported completed, so its bill is settled and nothing more is held on it
     */
    public static function ensureOrderOpen(string $posOrderId): void
    {
        if (PosOrder::query()->where('pos_order_id', $posOrderId)->exists()) {
            throw new ApiProblem(409, 'order_completed', 'The order was completed already.');
        }
    }
}
