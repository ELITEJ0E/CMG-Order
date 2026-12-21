<?php

namespace App\Customer\Consumer\Http;

use App\Customer\Vouchers\CollectPromoCode;
use App\Customer\Vouchers\VoucherHolds;
use App\Customer\Vouchers\Wallet;
use App\Http\Api\RespondsWithProblem;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Vouchers (slice 7), for the mobile app's backend only (D5): a signed-in Member's Wallet, a promo code collected into
 * it (ADR-050), and using a Voucher on an app order. The Voucher is held on the order, and its `OrderCompleted` uses it.
 */
#[Group('Vouchers', 'For the mobile app\'s backend only (client `genie-mobile-app`). A signed-in Member\'s Wallet, a promo code collected into it, and using one of its Vouchers on an app order: the Voucher is held on the order, and its `OrderCompleted` uses it.', weight: 5)]
final class VouchersController
{
    /**
     * List a Member's Wallet
     *
     * The Vouchers the Member can still use, soonest to expire first: not used, not ended by the Tenant, and not past
     * their last valid day. Each is listed once, with the number of copies the Member holds. A Direct to Wallet Voucher
     * (`direct`) is listed for every Member it is for while the Tenant runs it, from its first day, though they hold no
     * copy; one with no last day comes after the rest. It leaves the Wallet once paused or ended, or once the Member
     * has used it as many times in total as its terms allow. Describe the order with
     * the query, as far as it is known yet, and each Voucher says whether it applies now, why not, and the discount
     * it gives. A line-level Voucher's checks on the lines, and its discount, need the lines with their `qty` and
     * `unit_price`.
     *
     * @param  string  $member  The `sub` of the customer's Member Token.
     */
    #[RespondsWithProblem(403, 'vouchers_app_only', 'The caller is not the mobile app\'s backend.')]
    #[RespondsWithProblem(404, 'member_not_found', 'The Tenant has no Member with this `member_id`.')]
    public function wallet(string $member, WalletRequest $request, Wallet $wallet): AnonymousResourceCollection
    {
        return WalletVoucherResource::collection($wallet->list(SignedInMember::find($member), $request->order(), now()));
    }

    /**
     * Collect a promo code
     *
     * The Member typed a promo code in the app's code-entry box, under Vouchers: the CDP puts a copy of its Voucher in
     * their Wallet, to hold on an order like any other. Case, spaces and dashes are ignored. A code is one the Tenant
     * shared (one code for everyone, `TEATIME50`) or a single-use code (`HHK7M2QP`), which only one Member collects. Each
     * Member collects a Voucher once, by any of its codes; its caps then apply. The Voucher must be running: not ended or
     * past its last day, not paused (pausing stops its codes at once) and its first day come. A code may be for new
     * Members only (joined after it went live) or existing ones (joined before), and its Voucher for some tiers' or
     * Segments' Members. Five unknown codes in a row lock code entry for the Member for 15 minutes; a refused real code
     * does not count, a run of them lasts an hour from its first, and a collect clears it. Send each code entered with a
     * new `Idempotency-Key`: a refusal is replayed to the same key for 72 hours.
     *
     * @param  string  $member  The `sub` of the customer's Member Token.
     */
    #[Response(201, 'The copy is in the Wallet.', type: PromoCodeCollectionResource::class)]
    #[RespondsWithProblem(403, 'vouchers_app_only', 'The caller is not the mobile app\'s backend.')]
    #[RespondsWithProblem(404, 'member_not_found', 'The Tenant has no Member with this `member_id`.')]
    #[RespondsWithProblem(404, 'promo_code_unknown', 'No Voucher has this code. It counts toward the lock: `attempts_left` says how many more wrong codes lock code entry.')]
    #[RespondsWithProblem(429, 'promo_code_locked', 'Five unknown codes in a row, within an hour, lock code entry for 15 minutes; so does a sixth code sent while five are still being checked. `Retry-After` says how many seconds are left.')]
    #[RespondsWithProblem(409, 'promo_code_expired', 'The code\'s Voucher has ended, or its last day has passed.')]
    #[RespondsWithProblem(409, 'promo_code_paused', 'The Tenant paused the code\'s Voucher: the code works again once it is resumed.')]
    #[RespondsWithProblem(409, 'promo_code_not_started', 'The code\'s Voucher starts later: `starts_on`, a Malaysian date.')]
    #[RespondsWithProblem(409, 'promo_code_used', 'This single-use code was collected by another Member.')]
    #[RespondsWithProblem(409, 'promo_code_already_collected', 'The Member has collected this Voucher already, with this code or another of its codes.')]
    #[RespondsWithProblem(409, 'promo_code_not_eligible', 'The Member cannot collect this code. `reason` says why: `new_members_only` (the code is for Members who joined after it went live), `existing_members_only` (for those who joined before), or `member_not_eligible` (the Voucher is for some tiers\' or Segments\' Members, and the Member is not among them).')]
    #[RespondsWithProblem(409, 'promo_code_limit_reached', 'The Voucher has no copies left: `limit` `total`, its total cap, or `per_member`, as many as one Member can hold.')]
    public function collect(string $member, CollectPromoCodeRequest $request, CollectPromoCode $collect): JsonResponse
    {
        return (new PromoCodeCollectionResource($collect->handle(SignedInMember::find($member), $request->string('code')->toString())))->response()->setStatusCode(201);
    }

    /**
     * Hold a Voucher on an order
     *
     * Holds the Voucher the signed-in Member chose on the order and answers its value. A discount voucher takes the
     * place of any discount held there already (one per order), unless both are `stackable`: then it stays, and the
     * new one's `discount` comes off what the others leave of the `amount_due`, and of each line. A discount on menu
     * items and a line-level Voucher (`buy_1_free_1`, `buy_x_get_y`, `free_item`, `member_price`, `bundle`) answer
     * what comes off each line (`lines`, by `line_id`); a line-level one needs every line's `qty` and `unit_price`, and
     * applies once per use. Holding a Voucher held on the order already lets its holds there go and holds it once (the
     * app re-prices the order so), unless `another_use` is true: then a `stackable` line-level Voucher keeps them and
     * adds a use, on another copy, which takes the next set of units from what they left; each use counts toward the
     * Member's uses, the outlet's daily cap and a direct Voucher's total cap. Cash vouchers add up, several paying
     * one order with its other payment methods. The CDP picks which of the Member's copies to hold: a Campaign's or an
     * Automation's first, the newest first, then the rest, the oldest first, so the order credits the latest
     * outreach. A free copy is taken first; when every copy is held on another order, one of those orders lets its
     * copy go. The CDP checks that the Member is among those the Voucher is for (all Members, or its tiers' or
     * Segments' as they are now), then its terms against the order now, then its limits on use: the Member's uses
     * in the period, counted from their completed orders (a hold that would pass it lets go of their oldest hold of
     * it on another order), and its daily cap at the outlet. It takes the `amount_due` as given, as the bill is the
     * app's backend's. Take a discount's `discount` off the bill before tax, or record a cash voucher's as a payment after
     * tax (`payments`, method `cash_voucher`); take each of `lines`' `discount` off its line; a bonus points Voucher takes nothing off (`discount` 0), and the order
     * earns its extra points once completed. List the `reservation_id` on the order's `OrderCompleted`, which uses the
     * Voucher. If the order is not completed in time, the hold lapses and the
     * Voucher is free again; a completion that lists it later still uses it.
     *
     * A Direct to Wallet Voucher (`direct` in the Wallet) needs no copy: once the checks pass, the CDP holds a free copy
     * of the Member's; else, while the Voucher has copies left under its total cap, makes them one; else moves the copy
     * held on another order here, as for any Voucher. It is held once per order, but for `another_use`, which makes a
     * copy under the total cap too. A paused one is out of Wallets, so it cannot be held until the Tenant resumes it.
     */
    #[Response(201, 'The Voucher is held.', type: VoucherReservationResource::class)]
    #[RespondsWithProblem(403, 'vouchers_app_only', 'The caller is not the mobile app\'s backend.')]
    #[RespondsWithProblem(404, 'member_not_found', 'The Tenant has no Member with this `member_id`.')]
    #[RespondsWithProblem(404, 'voucher_not_found', 'The Member holds no unused copy of this Voucher, and it is not a Direct to Wallet Voucher.')]
    #[RespondsWithProblem(409, 'order_completed', 'The order was reported completed already.')]
    #[RespondsWithProblem(409, 'voucher_ended', 'The Tenant ended this Voucher.')]
    #[RespondsWithProblem(409, 'voucher_paused', 'The Tenant paused this Direct to Wallet Voucher: it is out of Wallets until resumed.')]
    #[RespondsWithProblem(409, 'voucher_sold_out', 'The Direct to Wallet Voucher has made as many copies as its total cap allows, and the Member holds none of it to move to this order.')]
    #[RespondsWithProblem(409, 'voucher_expired', 'The Voucher\'s last valid day has passed.')]
    #[RespondsWithProblem(409, 'voucher_all_held_on_order', 'Every copy of this Voucher the Member can use is held on this order already.')]
    #[RespondsWithProblem(422, 'voucher_not_repeatable', '`another_use` is for a `stackable` line-level Voucher only: this one is used once per order.')]
    #[RespondsWithProblem(422, 'lines_required', 'The Voucher is worked out on the order\'s lines: a discount on some menu items needs `lines`, and a line-level Voucher needs them each with its `line_id`, `qty` and `unit_price`.')]
    #[RespondsWithProblem(409, 'voucher_already_held', 'Another hold on the order, or of this Voucher, was made at the same moment: try again.')]
    #[RespondsWithProblem(409, 'voucher_use_limit_reached', 'The Member has used this Voucher as many times as its terms allow in the period: `uses_per_member` in `uses_period`.')]
    #[RespondsWithProblem(409, 'voucher_outlet_cap_reached', 'This Voucher has been used, or is held, as many times as its daily cap allows at this outlet today.')]
    #[RespondsWithProblem(422, 'voucher_not_applicable', 'The Voucher\'s terms do not let it apply to this order now. `reason` says why: `member_not_eligible` (the Voucher is for some tiers\' or Segments\' Members, and the Member is not among them now), `not_yet_valid`, `public_holiday` (the Voucher is not for public holidays, and today is one), `outside_hours` (not on this day of the week, or at this time of day), `outlet_not_eligible`, `order_type_not_eligible`, `min_spend_not_met`, `no_eligible_items` (none of its items on the order, or none left by the discounts stacked before it), `not_enough_items` (a line-level Voucher: too few units of its items, or a Bundle\'s item missing), `nothing_off` (a line-level Voucher would take nothing off: its price is not below what the units are worth, or the discounts stacked before it took them already), `not_with_promotions`, or for a bonus points Voucher `no_points_earned` (loyalty is off, or does not earn in the app).')]
    public function hold(HoldVoucherRequest $request, VoucherHolds $holds): JsonResponse
    {
        $reservation = $holds->hold(
            $request->string('member_id')->toString(),
            $request->integer('voucher_id'),
            $request->string('order_id')->lower()->toString(),
            $request->order(),
            $request->holdUntil(),
            $request->boolean('another_use'),
        );

        return (new VoucherReservationResource($reservation))->response()->setStatusCode(201);
    }

    /**
     * Release a Voucher
     *
     * The Voucher is free again: take its discount off the order's bill. Safe to repeat.
     *
     * @param  string  $reservation  The `reservation_id`.
     */
    #[RespondsWithProblem(403, 'vouchers_app_only', 'The caller is not the mobile app\'s backend.')]
    #[RespondsWithProblem(404, 'reservation_not_found', 'The Tenant has no such Voucher reservation.')]
    #[RespondsWithProblem(409, 'reservation_spent', 'Its order was completed, and the Voucher was used.')]
    public function release(string $reservation, VoucherHolds $holds): VoucherReservationResource
    {
        return new VoucherReservationResource($holds->release($reservation)->load('memberVoucher.voucher'));
    }
}
