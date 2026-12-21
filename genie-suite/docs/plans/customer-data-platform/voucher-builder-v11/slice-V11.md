# Slice V11 map: Direct to Wallet (group C6)

Worktree `/Users/bx.chiew/dev/work/genie-suite-voucher-builder`. Paths are under `apps/cdp/` unless they start with `docs/`. P/ is the read-only prototype (`docs/plans/customer-data-platform/reference/CDP Prototype v1.1/`, a symlink). Read `plan.md` (Handoff, Group C, Log) and `notes-V3.md` first (VoucherEligibility, WhoCanUse, the hold order). **V7 is built before this slice**: grep, as its line numbers will have moved (see "On top of V7").

## The requirement

An active Voucher distributed **Direct to Wallet** shows in every eligible Member's Wallet (Who Can Use It, V3) from its first day until it is paused, ended or past its last day. Nothing to claim, and no Campaign, Automation, Reward, tier or referral gives it. The consumer API lists it. When the app holds it on an order, the CDP makes the Member a copy (MemberVoucher) then, within its caps, and the hold and completion go on as for any copy.

## v1.1 lines

- `voucher-builder.html:331-336` `distBody`: four tiles; Direct to Wallet `{title:'Direct to Wallet', desc:'Goes straight into eligible members\' wallets.', icon:'wallet'}` → `S.issue='Member offer'`. No details section under it (only Points and Promo Code have one, :337-344).
- `voucher-data.js:40`: `{k:'Member offer', d:'Applies by itself at checkout for signed-in members who qualify. Nothing to claim.'}`.
- `voucher-builder.html:278`: Valid For for a Member offer is two tabs, `[-2,'Until Paused'],[-1,'Fixed Dates']`. `:93-96` `normalize`: "no expiry from issue", so a day count becomes Until Paused. `:69` `validText` "Until paused"; `:439` the Wallet Preview's terms "Until paused".
- `voucher-builder.html:384` `whoGets`: the reach is the eligible Members ("members" / "members in <Segment>"), capped by the total cap (:388).
- `voucher-data.js:111-117` `stats`: a Member offer "is 'issued' the moment it is used" (issued = used), and expires nothing (`exp=0`, also :633). `:386` `hasUseRate` is false for it, and `voucher-model.js:41,44` then show no Use Rate and no Outstanding.
- `voucher.html:234`: the Terms tab's Distribution card row `['Direct to wallet', 'Every eligible member has it']`. `:199` Basket Lift (Member offer only). `:37` "Set Launch Dates" for a Ready Member offer.
- `referral-rules.html:21`: a Member offer Voucher can't be a referral's reward. `banner-editor.html:15`: a banner may link to one.

## How it is stored (no column today)

Distribution isn't stored: `Edit.vue:267-268` `type Way = 'catalogue'`, and every saved Voucher reads back as `'catalogue'`.
- New customer migration `database/migrations/customer/2026_12_1x_000000_vouchers_distribution.php` (model: `2026_12_10_000000_vouchers_who_can_use.php`). Add `vouchers.distribution` string(10), default `catalogue`, with a check constraint `in ('catalogue','wallet')`. V12 adds `promo`. **If V7 added a distribution column** (for Redeem with Points), extend that one; don't add a second.
- **Until Paused** (open question 1): `valid_until` becomes nullable, null only for a `wallet` Voucher with `validity = 'fixed'` (a check constraint). `member_vouchers.expires_on` becomes nullable too: a copy of an Until Paused Voucher lasts until the Voucher stops. If V7 made `valid_until` nullable for Drafts, extend V7's constraint.
- Add `distribution` to `Voucher::TERMS` (`Voucher.php:69`), so it is fixed with the terms, and to the casts (a `Distribution` enum beside `WhoCanUse.php`).
- `Terms.php:47-48`: `validUntil` becomes `?CarbonImmutable`. Null-safe uses: `:133` (Expired), `:147-149` `expiredAt`, `:165` `toArray`, `Wallet.php:66` sort (null last), `HomeVouchers.php:21-35` (`whereDate valid_until` or null), `VoucherStage.php:42`, `SaveRewardRequest.php:54` (unreachable for a wallet Voucher, but keep it null-safe).
- Don't migrate the dev database. Tests only.

## The server (each a call unless marked as a question)

1. **Nothing else gives it.**
   - `Voucher::isIssuable` (:299) is false for a wallet Voucher, and `notIssuableReason` (:307) says "That Voucher goes straight to Wallets: nothing gives it out." That one change keeps it out of `VoucherWallets::issuable` (:284-290, used by OfferProps, ReferralRulesController:125, LoyaltySettingsController:174), `RewardsController::offerable` (:112-118) and `SaveRewardRequest:71`.
   - `VoucherWallets::issue` (:114) and `addCopy` (:196) throw `CannotIssueVoucher` for a wallet Voucher.
   - Content/banners (`ContentController.php:167`) may link one, as v1.1 does: give it its own list there, not `issuable()`.
   - `SaveVoucherRequest` refuses `distribution=wallet` while anything names the Voucher. Reuse `VouchersController::deletable`'s checks (:332-342: issues, copies, Rewards, content, pushes, carriers), moved to `Voucher` or a small class.
   - Copies per Member (`cap_per_member`) is prohibited for a wallet Voucher: uses per Member does that job, and V8 hides the field anyway.
2. **The copy at the hold.** Add `VoucherWallets::addWalletCopy(Voucher $voucher, string $memberId): MemberVoucher`, as `addCopy` (:196-235) but:
   - refuses at the total cap (`copiesLeft() === 0`);
   - uses a new `IssueSource::wallet(int $voucherId)`: kind `wallet`, key `wallet:{id}`, name `__('Direct to Wallet')`. It is one running OfferIssue per Voucher, as `IssueSource::reward` (:45-48);
   - sets `first_issued_at ??= now`.

   In `VoucherHolds::hold` (:46-159), when the Voucher is a wallet one:
   - `copies()` (:200-212) must not 404. Read the Voucher first, by `voucher_id` and `distribution=wallet`, before the copies.
   - Lock it (as :64-66; the lock order stays points → copies → Voucher).
   - Check, in v0.24's order: active (Paused → new `409 voucher_paused`, Ended → `409 voucher_ended`), the first day come, eligible (`member_not_eligible`, :78-84; test copies as now), the terms, BonusPoints, then `VoucherUses` (:111-115).
   - Only then, if no unused copy is free for this order, call `addWalletCopy` and hold the new copy. At the cap it is a new `409 voucher_sold_out`.
   - A released hold leaves its copy unused, and the next hold reuses it (`creditOrder`, `MemberVoucher.php:62-70`, puts it last; it is the Member's only copy anyway).
3. **The Wallet** (`Wallet.php:23-70`).
   - After the copies, add every wallet Voucher that is `status=active`, not ended, started (`valid_from <= today`) and not past its last day, for which `VoucherEligibility::allows` the Member (:46; a handful of Vouchers, so one per Voucher is fine), and that has copies left or a copy the Member holds.
   - Leave one out when its uses per Member are `total` and used up (it can never apply again). A period limit lists it with `use_limit_reached`, as now.
   - Group with the Member's copies of the same Voucher (:39). `WalletEntry` (:20-27) gains `bool $direct`; `copies` may be 0.
4. **Pause and end.** `Voucher::copiesUsable` (:252) / `copyUsable` (:261) are Active only for a wallet Voucher. Paused, it leaves Wallets and its unused copies can't be held. Holds already made still complete, as `ApplyPosEvent` never refuses a completion. Resume brings it back. Ended is as today. Amend ADR-041 §3 ("a paused one's copies can still be used") for this.
5. **Stage** (`VoucherStage.php:62`): `$givesNow` is true for an active wallet Voucher whose first day has come, so it is Running, never Ready. Scheduled is as today (`:55-59`).
6. **Terms fixed** (open question 2): add `Voucher::termsFixed(?CarbonInterface $at = null)`. It is `isIssued()`, or for a wallet Voucher, active or paused and started (it has shown in Wallets). Use it where the lock now reads `isIssued()`/`first_issued_at`:
   - `SaveVoucherRequest.php:70, :125, :165`;
   - `VouchersController.php:227` (`audience`);
   - a new `termsFixed` prop for `Edit.vue:100` (`locked` reads `issuedAt` today).
7. **What "issued" means:**
   - Vouchers Issued (`VoucherRows.php:35` `issued_count`, `VouchersController.php:164`) counts the copies made at holds. That is ≈ uses plus abandoned carts, close to v1.1's "issued the moment it is used".
   - Use Rate and Outstanding are null for a wallet Voucher, as v1.1's `hasUseRate`: `VoucherRows.php:96-123`, `VouchersController.php:191-192`, `Show.vue:433-434, :738-742`.
   - The Issues tab shows the one running issue. Total Cap counts copies (PD-1 unchanged).
   - No cap alert email on a hold at the cap. Home's near-cap notification (`HomeVouchers`) covers it.
8. **Distribution on the voucher pages.**
   - `VouchersController::distribution` (:431) puts a first row `['source' => 'wallet', 'name' => null, 'id' => null, 'points' => null]` for a wallet Voucher, so `givenThrough` (:175) has it before any copy. The list's sources (:88-97) do the same.
   - Add `wallet` to `VoucherIssueSource` (`types/cdp.ts:836`) and `issueSourceLabel` (`vouchers.ts:202-204`: "Direct to Wallet").
   - Show.vue's Distribution panel (:773-790) shows v1.1's row: "Direct to Wallet" / "Every eligible member has it".
   - `details()` (:415) and `VoucherDetails` (`cdp.ts:812`) carry `distribution`.
   - Change Log: `voucher.distribution` in `changes.ts`, as V3 did `voucher.who_can_use`.

## The builder (`resources/js/pages/Vouchers/Edit.vue`)

- `:264-274`: `Way` gains `'wallet'`, choosable (`why: null`), with v1.1's title and text as now at :273. The initial value is `props.voucher?.distribution`, not always `'catalogue'` (:268). Send `distribution` in the save (around :365). Once `termsFixed`, it reads back as a Locked Rule.
- `:226-248` Valid For: for `wallet`, the tabs are v1.1's two, Until Paused and Fixed Dates (`:278`). Picking wallet with a day count or To Month End switches to Until Paused, and leaving wallet from Until Paused goes to 30 Days (v1.1 `normalize` :96). Until Paused hides Until and sends `valid_until: null`; From stays (its first day). The `:537-538` "Choose the last day." check skips Until Paused.
- Review (:436), Summary (:665) and `BuilderSummary :distribution` (:1120): a name per way, "Direct to Wallet". `validityText`/`validForText` (`vouchers.ts:207-216`) say "Until paused"; `walletTerms` too (v1.1 :439).
- The doc comments at :76-83 and :264-266 say what is true now.
- `SaveVoucherRequest`:
  - `distribution` is required, as `Rule::enum`;
  - `valid_until` is `nullable` only when `distribution=wallet` and `validity=fixed`;
  - `validity` `days`/`month_end` is prohibited for wallet;
  - `cap_per_member` is prohibited for wallet;
  - the "nothing names it" check above;
  - the save mapping at :175-190.

## On top of V7

V7 (create lands Ready/Scheduled; Save as Draft; Redeem with Points at create) will most likely have changed:
- `Edit.vue:267-274`: `Way` gains `'points'`, choosable, with a Points section;
- :436 / :665 / :1120: names by way;
- :1122: the "Saved as a draft; activate it…" note is gone;
- `:550-551` (the distribution check);
- `SaveVoucherRequest` (nullable terms for a Draft; a draft flag; maybe `distribution`);
- `Voucher::notIssuableReason` :311;
- `VouchersController::store` :129-140 (the redirect status).

V11 adds `'wallet'` beside V7's ways and reuses V7's way-name helper and any column or request field it added. A Draft wallet Voucher shows in no Wallet. Created live (V7), it shows from its first day, so V7's "lands Ready" is Running or Scheduled for wallet. Send to Test Members works as today: test copies, HITL 105.

## The consumer contract (`docs/plans/customer-data-platform/contracts/genie-mini-program-cdp.md`)

- Bump the next version after what the file says when you start. V7 is not expected to bump it: v0.24 → **v0.25**. Change `:1`, and add a changelog entry above `:40` in its style.
- §3.5 (`:275-299`):
  - the Wallet may list a Voucher the Member holds no copy of, `direct: true`, `copies: 0`. It applies by itself for every Member it is for: the app may offer it at checkout with nothing to claim;
  - `valid_until` may be `null` ("until the Tenant pauses or ends it");
  - a hold of a direct Voucher makes the copy it holds (`member_voucher_id` in the 201);
  - new refusals `409 voucher_paused` and `409 voucher_sold_out`;
  - a paused direct Voucher leaves the Wallet.
- §4's error table (`:435+`): the two codes.
- Consumer code to change with it:
  - `WalletVoucherResource.php:21-113`: `direct`, and the `valid_until` docblock "null: until paused or ended";
  - the consumer `VouchersController.php:20-68`: the docs and `#[RespondsWithProblem]` for the two codes;
  - `HoldVoucherRequest.php:25` (the `voucher_id` doc).
- Regenerate the OpenAPI: `php artisan scramble:export --api=consumer` (`tests/Feature/Api/ContractTest.php:71`).

## Docs to change

- `docs/plans/customer-data-platform/deviations.md`:
  - `:84` (Distribution): Direct to Wallet is now choosable; the row keeps only what stays (Promo Code until V12; Redeem with Points as V7 left it);
  - `:82` (Valid For): add Until Paused for Direct to Wallet;
  - add rows for no Basket Lift (v1.1 `voucher.html:199`, call: no basket measure for a Voucher yet) and for "Set Launch Dates" (`:37`, never Ready).
- **ADR:** a new `docs/adr/049-direct-to-wallet-vouchers.md`:
  - a Voucher every eligible Member holds until paused;
  - its copy made at the hold;
  - "issued" = copies made;
  - pause takes it out of Wallets;
  - terms fixed once it shows.

  Add a dated amendment line to ADR-041 §3 and §4 pointing to it (the B2 style, `041…md:21`).
- `apps/cdp/CONTEXT.md:290` (Offer Issue: a running issue per direct Voucher) and `:298` (Wallet: a direct Voucher listed with no copy). Add a **Direct to Wallet** term.
- The i18n files `apps/cdp/lang/ms.json`, `zh_CN.json` for every new `__()` string (check how V3 handled them).

## Tests

- **New** `tests/Feature/Vouchers/DirectToWalletTest.php`, in `WhoCanUseTest.php`'s shape (its `beforeEach` :31, `whoOnTier` :43, `whoSegment` :51). Helpers: `makeVoucher(['distribution' => 'wallet', 'status' => 'active', …])` (`tests/Pest.php:511`), `copyOf` (:558), `appPost` (:496), and the hold and completion bodies from `tests/Feature/Consumer/VouchersTest.php:32-58` (`holdVoucher`, `appOrderCompleted`). Cover:
  1. it lists with no copy for an eligible Member, and not for one outside its tiers or Segments;
  2. the first hold makes one copy and one running OfferIssue, and sets `first_issued_at`; release and hold again reuses it; completion uses it and the next hold makes another;
  3. uses per Member 1 per day lists `use_limit_reached` the same day and is held again the next; 1 in total leaves it out;
  4. at the total cap: `409 voucher_sold_out`, and it is not listed;
  5. paused: not listed, `409 voucher_paused`, a hold made before pausing still completes; ended: `409 voucher_ended`;
  6. Until Paused (`valid_until` null) lists and holds;
  7. Campaign, Automation, Reward, referral and tier refuse it, and it is not in `issuable()`;
  8. the save rules (Until Paused only for wallet, no Copies per Member, can't switch to wallet once named);
  9. terms fixed once it has started; a Scheduled one still edits.
- Extend:
  - `tests/Feature/Vouchers/VoucherStageTest.php` (wallet → Running / Scheduled);
  - `VoucherPageTest.php` (Distribution row, null Use Rate and Outstanding);
  - `tests/Feature/Api/ContractTest.php` (passes after the regeneration).
- Journey `tests/ui/specs/journeys/vouchers.spec.ts:77-81`: `distribution-wallet` is enabled; picking it shows Until Paused and Fixed Dates; create; the Summary and Review read "Direct to Wallet".

## Checks

Pint; `pnpm types:check`, `pnpm lint:check`, `pnpm test`; `composer test` (2 CheckDemoTenant arch failures are on main); `pnpm test:ui --project=journeys --no-deps specs/journeys/vouchers.spec.ts`. Don't start or stop servers or migrate the dev database. Keep `notes-V11.md` beside this file; reread it and this map after a compaction. Do not commit.

## Open questions (each has a default; build on it)

1. **Until Paused.** Default: build it as v1.1 (`valid_until` and a copy's `expires_on` nullable, wallet only). The other option is Fixed Dates only, with a deviation row. Change it only if the nullable `valid_until` spreads beyond the files listed above; then take Fixed Dates only and say so in the notes.
2. **When a direct Voucher's terms are fixed.** Default: once it has shown in Wallets (active or paused, and started). The other option is at its first copy, as for any Voucher (the hold), but then a Member could see its terms change.
3. **For the user: the app team.** v1.1 says it "applies by itself at checkout"; the CDP only lists it (`direct: true`) and makes its copy at the hold. Picking it for the customer is the app's job, so the app team must know about v0.25 before merge, as for V12 and V13. Default: build now; the coordinator tells the user at commit.
