<?php

namespace App\Customer\Vouchers;

use App\Customer\CustomerModel;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A batch of a promo Voucher's codes (CDP prototype v1.1 `voucher.html` Code Batches; ADR-050): the builder's first, made
 * as the Voucher goes live, a shared code or unique ones; or one staff add for a place they share the Voucher (Add
 * Voucher Codes), always unique single-use codes. Members who collect a code of it get their copy under its Offer Issue
 * (`code-batch:{id}`).
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $voucher_id
 * @property PromoKind $kind
 * @property string|null $place one of VoucherCodes::PLACES; null for the builder's first batch
 * @property string|null $prefix
 * @property string|null $suffix
 * @property int $codes
 * @property int $created_by
 * @property Carbon $created_at
 */
class VoucherCodeBatch extends CustomerModel
{
    use BelongsToTenant;

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'kind' => PromoKind::class,
            'codes' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    /**
     * The Offer Issue key its collections go under (IssueSource::promoCode, CollectPromoCode).
     */
    public function issueKey(): string
    {
        return 'code-batch:'.$this->id;
    }

    /**
     * Its name as the Codes tab gives it, without the example code (v1.1 `voucher.html` Code Batches): a shared code
     * itself; a batch for a place, "HH (Instagram)", or "Instagram" with no prefix; the builder's unique batch, "First
     * batch". It names the Offer Issue its collections go under (IssueSource::promoCode).
     *
     * @param  string  $sharedCode  a shared batch's one code
     */
    public function name(string $sharedCode): string
    {
        if ($this->kind === PromoKind::Shared) {
            return $sharedCode;
        }

        if ($this->place === null) {
            return __('First batch');
        }

        $place = match ($this->place) {
            'instagram' => __('Instagram'),
            'facebook' => __('Facebook'),
            'tiktok' => __('TikTok'),
            'influencer' => __('Influencer'),
            'posters' => __('Posters'),
            default => __('Other'),
        };

        return $this->prefix === null ? $place : __(':prefix (:place)', ['prefix' => $this->prefix, 'place' => $place]);
    }

    /**
     * @return BelongsTo<Voucher, $this>
     */
    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class);
    }

    /**
     * @return HasMany<VoucherCode, $this>
     */
    public function voucherCodes(): HasMany
    {
        return $this->hasMany(VoucherCode::class, 'batch_id');
    }
}
