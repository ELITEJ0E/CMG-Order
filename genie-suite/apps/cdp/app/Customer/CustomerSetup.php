<?php

namespace App\Customer;

use App\Customer\Content\ContentItem;
use App\Customer\Loyalty\ProgrammeVersion;
use App\Customer\Members\Imports\ImportStatus;
use App\Customer\Members\Imports\MemberImport;
use App\Customer\Messaging\TenantMessagingRules;
use App\Customer\Referrals\ReferralRules;
use App\Customer\Vouchers\Voucher;

/**
 * What the current Tenant has set up in the Customer API, for Home's Setup Guide (CDP hi-fi `shell.js` `CDP_SETUP`;
 * HITL 3 group A, A5). Each is true once staff have done it, from the records it leaves.
 */
final class CustomerSetup
{
    /** The settings Edit Tier Settings saves: the tiers and how they're counted (HITL 35). */
    private const TIER_SETTINGS = ['tiers' => true, 'tier_period' => true, 'tier_review' => true, 'tier_move_down' => true];

    /**
     * `loyalty`: staff saved the programme with its earning, expiry or redemption changed, or turned it on, from the
     * starting point; `tiers`: they saved it with the tiers or how they're counted changed (Edit Tier Settings, C3);
     * `messaging`: they saved the Messaging Rules;
     * `voucher`: there is a Voucher, a draft too; `import`: an import of Members has finished; `referral`: they saved
     * the Referral Rules; `content`: there is a banner or a pop-up, a hidden one too (D6).
     *
     * @return array{import: bool, loyalty: bool, tiers: bool, messaging: bool, voucher: bool, referral: bool, content: bool}
     */
    public function done(): array
    {
        $loyalty = false;
        $tiers = false;
        $before = ProgrammeVersion::defaults()->settings();

        foreach (ProgrammeVersion::query()->notCancelled()->orderBy('version')->get() as $version) {
            $now = $version->settings();
            $tiers = $tiers || array_intersect_key($now, self::TIER_SETTINGS) != array_intersect_key($before, self::TIER_SETTINGS);
            $loyalty = $loyalty || array_diff_key($now, self::TIER_SETTINGS) != array_diff_key($before, self::TIER_SETTINGS);
            $before = $now;
        }

        return [
            'import' => MemberImport::query()->where('status', ImportStatus::Done)->exists(),
            'loyalty' => $loyalty,
            'tiers' => $tiers,
            'messaging' => TenantMessagingRules::query()->exists(),
            'voucher' => Voucher::query()->exists(),
            // Saved once: on or off, the Tenant has chosen (D5).
            'referral' => ReferralRules::query()->exists(),
            'content' => ContentItem::query()->exists(),
        ];
    }
}
