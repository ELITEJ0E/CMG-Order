# Slice V1 + V2 map: the Offer step and Valid For, as v1.1 (group A, page only)

Work in the worktree `/Users/bx.chiew/dev/work/genie-suite-voucher-builder`. The prototype is NOT in this worktree: read it from `/Users/bx.chiew/dev/work/genie-suite/docs/plans/customer-data-platform/reference/CDP Prototype v1.1/` (P/ below). Never edit P/.

What a voucher stores (`kind` discount | cash | bonus_points, `discount_type` amount | percent, the validity modes) does not change in this slice. No migration.

## Screens
- `screens/v11-offer-1440.png`: v1.1's Offer step, Percentage picked at 50%.
- `screens/ours-before-1-offer.png`, `ours-before-2-offer-details.png`, `ours-before-4-schedule.png`: ours today, with red and amber marks.

## Files
- `apps/cdp/resources/js/pages/Vouchers/Edit.vue` (949 lines): the builder and Edit Terms.
  - `kinds` :142-146, `laterKinds` :153-159 (the comment above it cites HITL 27), `MULTIPLIERS` :162, `discountTypes` :166-169.
  - Valid For's modes :172-174, `whenOptions` :183.
  - The form :77-102 (`description` :77, `max_discount_ringgit` :82, `min_spend_ringgit` :84).
  - The payload :215-245 and :530-560.
  - The Voucher Name section :626-643, with the Description field at :640-641.
  - Voucher Type :645-662; Cash's details :663; Bonus Points' :669-690; Discount's :691-706 ("Percentage Off" :697, "Most It Takes Off" :700).
  - Valid For :749-779. Limits' Minimum Spend :802-804.
  - The Review rows :490-520; the step-to-field map :349-352.
- `apps/cdp/resources/js/types/cdp.ts`: `VoucherKind`, `DiscountType`, `VoucherValidityMode`.
- Tests:
  - `apps/cdp/tests/ui/specs/journeys/vouchers.spec.ts` (the builder journey);
  - `apps/cdp/tests/Feature/Vouchers/VouchersTest.php` and `VouchersV2Test.php` (the save request, `App\Customer\Vouchers\Http\SaveVoucherRequest`);
  - Vitest under `apps/cdp/resources/js/**/*.test.ts` if any covers Edit.vue (grep for it).
- Deviations: `docs/plans/customer-data-platform/deviations.md` rows 76-96 (the voucher section).

## What to build (v1.1 is the reference: P/voucher-builder.html, P/voucher-data.js)

1. **Type tiles**, as P/voucher-builder.html:243 and :263 (`TYPES` minus Birthday and the `later` ones, `ochipHtml` with title, description and icon `TYPE_IC`). Use v1.1's order: Buy 1 Free 1, Buy X Get Y, Percentage, Amount Off, Free Item, Bonus Points, Bundle, Member Price. Use v1.1's text from P/voucher-data.js:21-31, and v1.1's icons (find `TYPE_IC` in P/ and match it with our icon set).
   - Percentage and Amount Off become two tiles. Each sets `kind = discount` with its `discount_type`, so the Amount Off / Percentage Off toggle goes.
   - **Cash Voucher stays** (a group C item, not decided yet). Put it right after Amount Off, with an icon in the same style. Keep its text.
   - The five we can't apply (Buy 1 Free 1, Buy X Get Y, Free Item, Bundle, Member Price) stay greyed out in their v1.1 places, with v1.1's text. Keep one short line saying why they can't be picked (today: "Needs the app's checkout to apply it").
   - When editing a stored Voucher, its tile is the one picked.
2. **Percentage's fields**, as P/voucher-builder.html:211-212: the label "Discount" (with the % suffix), and "Maximum Discount per Order" (optional, placeholder "No maximum"). Add the warning notice "At 40% or more with no maximum, a large group order has no ceiling on the discount." when the percentage is 40 or more and no maximum is set.
   - Amount Off's field is "Amount Off", with the hint "Set a minimum spend in Limits to keep it off very small orders." (:213).
3. **No Description field** in the builder or Edit Terms.
   - Keep the column and its stored values; don't send `description` from the page.
   - Check what reads it: `app/Customer/Vouchers/VoucherWallets.php:34` (the app wallet) and Rewards' default description (`SaveRewardRequest.php:100`). Make each fall back the way it already does when there's no description, and keep the consumer API's field shape (the contract). If no fallback exists, stop and note it in the notes file.
4. **Bonus Points' Minimum Spend** (deviation row 87): show it only when the Voucher being edited already has one. Otherwise Bonus Points' Limits section is Uses alone, as v1.1 (:289-296).
5. **Valid For** (row 79), as P/voucher-builder.html:278:
   - tabs of 7 Days, 14 Days, 30 Days, 60 Days and Fixed Dates;
   - Fixed Dates keeps the From and Until fields;
   - the tabs save as the `days` mode with that count, or `fixed`.
   - A stored Voucher whose terms are another day count, or `month_end` (a birthday Automation's), shows its own value as one more tab, picked ("45 Days", or "To Month End"), as v1.1 shows "Birthday month" for a birthday source (:69). New Vouchers can't choose it otherwise.
   - Keep the first and last days to issue (row 79's "Voucher's first and last days to issue") as they are today.
   - Check that the Automation builder's new-voucher path still lets a birthday Automation get a `month_end` Voucher. If that path uses this builder's To Month End, stop and note it.
6. **deviations.md:**
   - Remove row 79, and row 87 if item 4 closes it.
   - Add rows for what stays: the Cash tile; the five greyed types; anything else that still differs from v1.1, each with its reason.
   - Use the file's row format.

## Checks
- `cd apps/cdp && pnpm test` (Vitest), `pnpm lint`, `pnpm types` (or whatever `package.json` names them).
- Pest: `composer test -- --filter=Voucher`. The worktree has its own test databases (`bin/test-databases`).
- `pnpm test:ui --grep vouchers` for the builder journey; update its expectations to v1.1's text.
- Don't start or stop the dev servers, and don't run migrations on the dev database.

Keep a notes file `notes-V1V2.md` beside this map with signatures, line numbers and calls you made. Read it after a compaction, before touching any code.
