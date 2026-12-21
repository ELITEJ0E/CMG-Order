# Slice V7 map: Create as v1.1 (group C2)

Worktree `/Users/bx.chiew/dev/work/genie-suite-voucher-builder`, branch `feature/cdp-voucher-builder-v11`. Paths are under `apps/cdp/` unless they start with `docs/` or `P/` (the read-only prototype, `docs/plans/customer-data-platform/reference/CDP Prototype v1.1/`). Read `plan.md` (Handoff, Group C, Log) first. Keep `notes-V7.md` beside this file.

## The requirement

The user chose v1.1 for C2: **Create Voucher makes the Voucher live** (Ready, Scheduled or Running, as `VoucherStage` already works out for an active Voucher), and **a Draft is an unfinished save** from the builder's header ("Save as Draft"), which may lack its terms. Activate goes. HITL 104 is answered as option 2. ADR-041 §3 is revised.

## v1.1, exact

- **Header bar** `P/voucher-builder.html:526-528`: a new Voucher or a draft shows "Not saved yet" / "Draft saved" / "Unsaved changes" (`:550`) and **Save as Draft**. Edit shows Cancel instead.
- **Last button** `:531`: `EDIT ? 'Save Changes' : 'Create Voucher'`, disabled until every step is set. Review's line is "**Ready to create.** Everything required is set." (`:322`).
- **saveAsDraft** `:621`: stays in the builder. Toast: "Draft <name or 'Untitled voucher'> saved to All Vouchers", with View opening `vouchers.html`.
- **save** `:588-608`: the record is saved with `status:'live'` (`:600`) and lands on `voucher.html?c=`. The flash is "Voucher X created", plus "; send it in a campaign or set it as a reward" for Save to Catalogue (`:606`).
  - Opened from a Campaign's tab: hands back and shows "Voucher X Created" with View Voucher (`:603`), with no draft note.
  - `?step=N` opens that step with its errors showing (`:613-614`).
- **Stages** `P/voucher-data.js:370-378` and `voucher-model.js:11-13, 145, 164`: Running, Scheduled, Paused, Ready, Draft, Ended. Tabs are in that order, with "Drafts" as the Draft tab's label.
  - Ready means "not in a campaign yet" or "no start date set".
  - A draft row is `{draft, name, status:'Draft', type, dist}` (`voucher-model.js:135-137`). Its link is `voucher-draft.html?draft=` (`:166`).
- **Draft page** `P/voucher-draft.html`:
  - Title: the name, or "Untitled draft" (`:18`).
  - Header `:31-37`: a Draft pill, and the caption "Saved <when>, N required field(s) left". The actions are **Delete Draft** (danger) and **Continue Editing**, which goes to the first missing step (`?draft=&step=`).
  - "Set So Far" card `:39-41`: the builder's Review rows. A missing row reads "Not set" with a "Step N" link. With none missing: "**All required steps complete.** Continue Editing to review and create this voucher."
  - Aside `:42-47`: the Wallet card (terms "Validity not set" when unset), then **Draft Summary**: Completed "N of 6 steps", Issued "0 members", Type, Distribution.
  - Delete `:52`: "Delete This Draft?", "This cannot be undone." There is **no Send to Test Members and no Activate**.
- **Redeem with Points** `P/voucher-builder.html:331-343`:
  - Tile text: "Members spend points on it in the Mobile App."
  - Fields: **Points to Redeem** (points suffix); **Redemptions per Member** (presets 1, 2, 5, Unlimited; custom default 3); **Last Day to Redeem (Optional)**; then the hint "Spending points never lowers a member's tier."
  - Errors `:186`: "Enter points to redeem." / "Enter at least 1 redemption per member."
  - Summary `:84`: "Redeem with points (300 points, 1 per member, until 5 Dec 2026)".
- **Voucher page before launch** `P/voucher.html:33, 247-275`: Ready and Scheduled show Ready to Issue / Launch Readiness with Send to Test Members. Pause appears only once Running.

## How ours maps it

| v1.1 | Ours after V7 |
|---|---|
| Create Voucher | `status = active`. `VoucherStage` (`app/Customer/Vouchers/VoucherStage.php:39-71`, unchanged rules) gives Ready, Scheduled (`valid_from` in the future, or a Campaign still to send) or Running (a Reward in the shop, or a live carrier) |
| Save as Draft | `status = draft`, terms may be missing. Never issued, tested, picked or offered |
| Activate (ours) | Gone: route `vouchers.activate` (`routes/web.php:150`), `VouchersController::activate` (`:270-273`), Show's buttons (`Show.vue:509-515, 595`) |
| Draft's page | v1.1's draft page: a new `pages/Vouchers/Draft.vue`, rendered by `show()` when `status = draft` |
| Ready / Scheduled page | As today (F6, F7): ReadyCheck with Send to Test Members |

## Our files

- **`Http/VouchersController.php`**
  - `store` (`:129-141`): status Active, and a Reward when Distribution is Redeem with Points (below). Flash in v1.1's words (`:606`).
  - `create`'s done card (`:108-119`): drop `draft`.
  - New `storeDraft` / `saveDraft`, as Campaigns' (`app/Campaigns/Http/CampaignBuilderController.php:197-207`, `CampaignBuilder.php:31-60`). Each redirects to `vouchers.edit` with `?step=` and v1.1's toast.
  - `update` (`:231-241`) on a Draft is **Create**: full rules, status Draft→Active, the Reward too. Log `voucher.update` with `status`, as Campaigns' launch from a draft does.
  - `show` (`:154-205`) renders `Vouchers/Draft` for a Draft.
  - `edit` (`:213-229`) passes the draft's state and `step`.
  - `copy` (`:246-266`) stays: a duplicate is a complete Draft opened in the builder.
  - `deletable` (`:330-341`) and `destroy` stay.
  - Routes: `POST /vouchers/drafts` and `PUT /vouchers/{voucher}/draft`, beside `vouchers.drafts.destroy` (`routes/web.php:146-154`).
- **`Http/SaveVoucherRequest.php`** (`:60-115` rules, `:155-200` attributes)
  - A draft mode: every term optional but still typed and ranged. The name is optional and stored as `''`.
  - Distribution fields: `distribution` (catalogue|points), `points`, `redemptions_per_member` (null for Unlimited), `redeem_until`. Use `SaveRewardRequest`'s limits (`app/Customer/Rewards/Http/SaveRewardRequest.php:22-24, 42-58`).
  - Required when Creating with `points`. The day must be no later than `valid_until`, and today or later.
- **`Voucher.php`**
  - `terms()` (`:146-170`) is for a complete Voucher only. Add a raw, nullable term reader for drafts.
  - `copyUsable` (`:261-264`) and `isTestable` (`:270-273`) drop Draft.
  - `notIssuableReason` (`:311`) becomes "That Voucher is still a draft."
  - The docblocks (`:21-23`) and `VoucherStatus.php:6-12` change too.
- **`VoucherStage.php:42-48`**: test Draft **before** `terms()->expiredAt` (a draft may have no dates). Update the class doc (`:11-13`).
- **`VoucherRows.php:47-62`**
  - `row()` for a draft: terms nulls, `expired` false, name `''`.
  - `compareWith` (`:135`) leaves drafts out, since they have no figures.
- **`VoucherWallets.php`**: `issuable` (`:284-290`) is unchanged (active only), and `problem`'s doc (`:46`). For the hint, add `validity` to `issuable()` and `voucher()` (`:27-42`).
- **`Edit.vue`**
  - StepBar (`:762-765`): a new Voucher or a draft gets save-state plus **Save as Draft**; Edit gets Cancel. The labels are as Campaigns' `Builder.vue:194-215, 305`.
  - Last button (`:1096-1098`): "Create Voucher" for a new Voucher or a draft, "Save Changes" for an active one. Review's line (`:1069`) is unchanged.
  - Remove the rail note (`:1123`).
  - Distribution (`:260-274, 1055-1066`): Redeem with Points can be chosen, with v1.1's fields (`components/form/PresetNumber.vue`, as `pages/Rewards/Edit.vue:179-195`). Promo Code and Direct to Wallet stay "Not available yet" (V11, V12).
  - `missing()` (`:499-560`) adds the points errors.
  - `?step=N` opens that step with its errors showing (`tried`).
  - `save()` (`:675-735`).
  - Opened from a Campaign, only Create hands back (`replace: opener !== null`).
- **Review rows** (`Edit.vue:622-668`): move them into a shared function (e.g. `resources/js/voucherReview.ts`), so `Draft.vue` shows the same rows.
- **`Show.vue`**
  - `primary` (`:137-151`) loses `'activate'`.
  - The Draft-only header block (`:508-516`) moves to `Draft.vue`, with `deletable` and the delete dialog (`:184-198, 884-893`).
  - `offersTest` (`:120`): not for a Draft.
- **Other components**
  - `components/vouchers/ReadyCheck.vue:30, 45-46, 64`: drop the draft text.
  - `pages/Handoff/Done.vue:16, 20, 29-32, 57, 73` and `handoff.ts:18-19, 96-102`: drop `draft`. `builder.ts:263` and `OfferStep.vue:18`: update the doc lines.
  - `vouchers.ts:94` tip ("A draft: activate it to issue it") becomes "Not finished yet".
  - `vouchers.ts:394-395` (a Reward's Voucher "is a draft"): keep it for old data.
- **Index list** (`pages/Vouchers/Index.vue:55, 315-325, 418`): a draft row links to its Draft page (as today) and dashes its terms. Its name is "Untitled draft" when `''` (also in `CustomerSearch.php:94` results and `HomeVouchers.php:78` names).
- **Change Log** (`resources/js/changes.ts:540, 566-568`)
  - Keep `voucher.activate`'s words for old rows.
  - A new draft logs `voucher.create`, later saves `voucher.update`, and Create logs Status Draft → Active (v1.1 `changelog.html:26` shows Status Draft → Scheduled).
- **Consumer API**: a draft is never offered.
  - `Wallet.php:30`, `VoucherHolds.php:68-69` (test copies of drafts go with `copyUsable`).
  - `RewardShop.php:35-36` (`onSale`): a Reward can only be made for an issuable Voucher.
  - No contract change. The app never saw drafts.

## The Reward that Redeem with Points creates

Create Voucher with `points`:
- In one transaction, a `Reward`: `voucher_id`, `name` the Voucher's name, `points`, `active` true, `tiers` null (V3's Who Can Use It already limits who can exchange it), `redemptions_per_member`, `redeem_until`.
- Log `reward.create` (`RewardsController.php:66-73`).
- The stage becomes Running, or Scheduled if `valid_from` is later (`VoucherStages.php:54-61`).

Edit of an active Voucher shows Distribution read-only: Save to Catalogue, or Redeem with Points with its Reward linked. The Reward is changed in Points-to-voucher.

## Migration (customer DB, tests only; ask before the dev DB)

`database/migrations/customer/2026_12_11_000000_unfinished_voucher_drafts.php`:
- **`valid_from`, `valid_until` drop NOT NULL.** Created NOT NULL in `2026_10_28_000004_create_voucher_tables.php:34-35`, and the form starts them empty (`Edit.vue:125-126`).
- **`name` stays NOT NULL.** A draft may store `''`. Add `vouchers_complete`: `status = 'draft' or (name <> '' and valid_from is not null and valid_until is not null)`.
- **`min_spend`, `kind`, `validity`, `uses_period`, `stackable`, `who_can_use` keep their NOT NULLs.** The form always sends them (row 80's defaults).
- **Relax for drafts** (`status = 'draft' or (...)`):
  - `vouchers_validity` (`2026_11_12_000002_vouchers_v2.php:43`): days with no count.
  - `vouchers_bonus_points` (`2026_11_26_000013_bonus_points_vouchers.php:33`): bonus points without a multiplier.
  - `vouchers_who_can_use` (`2026_12_10_000000_vouchers_who_can_use.php:35-40`): tiers or segments with none picked.
  - `vouchers_cash_is_an_amount` already passes a null amount. Prove it with a test.
- **Add `draft jsonb null` and `draft_step smallint null`** (Campaigns' precedent, `CampaignBuilder.php:39-40`). They hold the builder state that has no column (distribution, points, redemptions, last day) and are cleared on Create.
- **down():** delete drafts that would break the old constraints, then restore them.

## Folded in from the Handoff

- **The builders' Voucher hint** (`components/campaigns/builder/OfferStep.vue:44-71`, `VoucherWallets::validDays` `:293-298`). A `month_end` Voucher reads "valid to the end of the month" in place of a day count. On an Automation whose `plan.trigger === 'birthday'` (`pages/Automations/Builder.vue:45`) it reads "valid to the end of the birthday month" (ADR-041 §5, B2). Add `validity` to `BuilderVoucher` (`campaignBuilder.ts:245-246`) and to `OfferProps::vouchers` (`app/Campaigns/Http/OfferProps.php:52-67`).
- **A Segment that hasn't run:** left to V5. V7 doesn't touch `TagCombobox`.

## Docs

- **ADR-041** (`docs/adr/041-discount-and-cash-vouchers.md:19`, §3): add a dated amendment in §5's style. A new Voucher is active once created; a Draft is an unfinished save that may lack its terms and is never issued, tested or offered; there is no Activate (C2, HITL 104 answered 2).
- **`CONTEXT.md:261-266`**: "It is a draft until staff activate it" becomes the new rule. Update Ready's entry if it says "activated".
- **HITL 104**: `docs/plans/customer-data-platform/hitl.md:76-84` and `hitl-details.md:606-613` get the Answer: 2, 2026-12-10 (voucher builder C2).
- **HITL 105** (`hitl.md:86-94`, `hitl-details.md:615-622`): record that Drafts are no longer tested (Ready and Scheduled still are).
- **deviations.md**:
  - Remove line 76 ("New Voucher from a Campaign or an Automation") and line 87 ("A Draft Voucher's header").
  - Rewrite line 84 ("Voucher builder: Distribution"): Save to Catalogue and Redeem with Points as v1.1; Promo Code and Direct to Wallet not yet (HITL 108, V11, V12).
  - Add a row if Edit's read-only Distribution stays.

## Tests that assert today's draft-first flow

- **Pest**
  - `tests/Feature/Vouchers/VouchersTest.php:77, 102`: store flash and status Draft become Active and v1.1's flash. `:231-249, 351-386` (delete and list) keep working on `makeVoucher(['status'=>'draft'])`.
  - `VouchersV2Test.php:85, 104-109, 113-120`: the handoff `draft => true`, `/activate`, and "activate it first".
  - `SendToTestMembersTest.php:198-243, 331`: draft test sends become refusals, and `/activate` goes.
  - `Campaigns/CampaignBuilderTest.php:201-208`: the new message.
  - `ChangeLog/ChangeLogWritersTest.php:97-105`: `voucher.activate` becomes Create from a draft.
  - `VoucherStageTest.php:75-83, 281-286`: add a draft with null dates.
  - `VoucherPageTest.php:115-127`: compareWith without drafts.
  - `Home/JumpBackInTest.php:101`.
  - Helper: `makeVoucher` (`tests/Pest.php:511-523`).
  - **New:** a draft with no dates, terms or name saves; Create from a draft; Create with points makes a Reward (shop lists it, stage Running); a points error; a draft's page props; a Reward on a draft Voucher is not in the shop (Consumer `RewardsTest`); the hint's `validity`.
- **UI journeys** (`tests/ui/specs/journeys/`; README `tests/ui/README.md`)
  - `vouchers.spec.ts:8-89` (title "it saves a draft"; `:75-81` Distribution points disabled).
  - `vouchers.spec.ts:398-404` ("A new Voucher is a draft ... nothing asks to activate").
  - `vouchers.spec.ts:515-525` (clicks `activate-voucher`).
  - `vouchers.spec.ts:668-684` (a duplicate "Activate leads").
  - `vouchers.spec.ts:719-746` (the header lists Activate and Send to Test).
  - `handoff.spec.ts:7-8, 76-105` (the draft note and "activate it first").
  - **Add:** Save as Draft with a half-set Voucher, then the Draft page's rows, Step N, Continue Editing and Create; Redeem with Points at Create.
  - Run `pnpm test:ui --project=journeys --no-deps specs/journeys/vouchers.spec.ts specs/journeys/handoff.spec.ts`, then `pnpm test`, `pnpm types:check`, `pnpm lint:check`, Pint and `composer test` (2 CheckDemoTenant arch failures as on main).

## Calls made (coordinator's; change one only with a reason in your notes)

- **No Send to Test Members on a Draft**, as v1.1's draft page. An unfinished draft has nothing to test. Ready and Scheduled keep it (HITL 105).
- **Duplicate still saves a complete Draft and opens the builder.** v1.1 opens an unsaved builder, but ours already has a record.
- **PUT on a Draft is Create** (one route), rather than a separate `/create` route.
- **The Reward has `tiers` null:** Who Can Use It already filters (V3).
- **The draft name is stored as `''`** and shown as "Untitled draft", not nullable: `pluck('name')` callers type it as a string.

## Open questions (each has a default; build on it)

1. **Redeem with Points while Points-to-voucher is off** (`ProgrammeVersion::points_to_voucher`). Default: allow it, with a note under the tile: "Points-to-voucher is off in Loyalty Rules: members see it once it is on."
2. **Points-to-voucher's Add Claimable Voucher** (`pages/Rewards/Index.vue:193-212`). v1.1 opens the builder with Redeem with Points picked (`rewards-catalogue.html:12`, `voucher-builder.html:619`). Default: leave it on `/rewards/create`, which can offer an existing Voucher, and log it for V6 as a row. The alternative is to point it at `/vouchers/create?distribution=points` with v1.1's toast.
3. **Existing complete Drafts in the dev database** stay Drafts. Their page reads "All required steps complete" and Create makes them live. Test copies already sent for a draft stop working. Default: accept, and tell the user before migrating the dev database.
