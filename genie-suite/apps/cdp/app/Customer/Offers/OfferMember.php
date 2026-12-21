<?php

namespace App\Customer\Offers;

use App\Customer\CustomerModel;
use App\Tenancy\BelongsToTenant;

/**
 * A Member a points offer reached when it went out (slice 13g, D11): only they can earn it.
 *
 * @property int $tenant_id
 * @property int $offer_issue_id
 * @property string $member_id
 */
class OfferMember extends CustomerModel
{
    use BelongsToTenant;

    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = null;

    protected $guarded = [];
}
