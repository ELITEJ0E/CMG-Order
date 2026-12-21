# V7 notes (worker)

Read slice-V7.md and this after a compaction, before any code.

## Status
- [x] migration `2026_12_11_000000_unfinished_voucher_drafts` (tests only; not run on dev)
- [x] backend (request, controller, model, stage, rows, routes, wallets, offer props, search, home)
- [x] types/cdp.ts, vouchers.ts, Index.vue, ReadyCheck, Show.vue, Done.vue, handoff.ts, builder.ts, OfferStep, campaignBuilder.ts
- [x] Edit.vue, Draft.vue, voucherReview.ts (+ voucherReview.test.ts)
- [x] docs (ADR-041, CONTEXT, HITL 104/105, deviations)
- [x] Pest updates + new tests (VoucherDraftsTest.php)
- [x] journeys (vouchers.spec.ts, handoff.spec.ts)
- Done; reported to the coordinator.

## Decisions
- Drafts skip the not-in-the-past date checks and the paired-time requirement; ordering checked only when both values set.
- `end()` refuses drafts ("A draft is not live, so it cannot be ended. Delete it instead."): ending would break `vouchers_complete`. A draft goes only by Delete Draft.
- Save as Draft keeps the handoff query in its redirect, so a later Create from the draft still hands back.
- Create's flash stays a `status` flash (lands on the Voucher page); Save as Draft builds its toast inline (arch rule: Vouchers may not use App\Campaigns), with View → /vouchers. Its redirect is `/vouchers/{id}/edit` (+ handoff query); edit reads `draft_step`, only the Draft page's Step N puts `?step=` (zero-based) in the URL.
- `Voucher::termsSoFar()` for drafts (raw nulls); `terms()` throws on a draft with no dates.
- Reward for points: name = voucher name, description = voucher description, tiers null, active true.
- Edit of an active Voucher: Distribution read-only (catalogue, or Redeem with Points with its Rewards linked) → deviations row.
- Open questions: (1) allow Points with note when Points-to-voucher off; (2) Rewards' Add Claimable Voucher stays on /rewards/create (V6 row); (3) existing complete drafts stay drafts.
- VoucherTerms.valid_from/valid_until are `string | null` in TS; `datesText()` in vouchers.ts; `validForText` takes null ("Not set").
- Draft test copies no longer usable (`copyUsable` = `copiesUsable`); `isTestable` Active only.
- Index list dashes a draft's terms columns and names '' "Untitled draft".
- Send to Test Members refuses a draft: "That Voucher is still a draft: create it to test it." (VoucherTests).
- Campaign/Automation builders: a draft Voucher a plan names reads "That Voucher is still a draft."; the empty-list hint is "No voucher can be given right now: create one, or resume a paused one."
- Draft page Completed: 6 if nothing missing, else 5 − distinct missing steps (a copy missing only Distribution reads 4 of 6).
- UI tests serve `public/build` when no Vite dev server: run `pnpm build` before the journeys, or they test stale assets.

## Signatures changed
- `Voucher::termsSoFar(): array`, `Voucher::isDraft(): bool`; `terms()` throws `LogicException` without dates.
- `SaveVoucherRequest::drafting(): bool`, `draftState(): array{state, step}`, `rewardAttributes(Voucher): ?array`; consts `DISTRIBUTIONS`, `LAST_STEP`.
- `VouchersController::saveDraft(SaveVoucherRequest, ChangeLog, ?Voucher)`; `activate()` removed; `show()` renders `Vouchers/Draft` for drafts; edit props add `draft`, `step`, `rewards`, `pointsToVoucher`.
- Routes: `vouchers.drafts.store` POST /vouchers/drafts, `vouchers.drafts.update` PUT /vouchers/{voucher}/draft; `vouchers.activate` gone.
- `RewardsController::LOGGED` public.
- TS: `HandedBack` and Done's `made` lose `draft`; `BuilderVoucher.validity`; `VoucherPageDetails` loses `deletable`; new `VoucherDraftDetails`, `VoucherDraftState`, `VoucherDistribution`, `VoucherRewardLink`.

## Test results
- First Pest run of tests/Feature/Vouchers after backend: only expected failures (missing `distribution`, draft tests, /activate).
- Final: `composer test` 1822 tests, 1819 pass, 1 skipped, 2 failures = the CheckDemoTenant arch rules as on main. Vitest 18 files / 102 tests pass. types:check, lint:check, Pint pass. Journeys (vouchers + handoff) 25 pass; desktop + phone read-only specs 566 pass.

## Review fixes (round 1)
- Distribution's error is v1.1's "Choose how members get this voucher."; an unnamed draft's toast says "Untitled draft".
- Draft.vue: top bar kind "Voucher Draft"; Draft Summary as v1.1's lfCard/lfRow (`card lf`, `lf-rows`, `lf-r`, `lf-v` right-aligned, `na` for Not set). The Draft pill keeps the dot: status chips are app-wide (deviations "Status chips", DV-45).
- Points to Redeem and Last Day to Redeem in a `w-44 max-w-full` wrapper (176px, v1.1's `w-s`), as the builder's Value field. "Optional" is FormField's shared `fld-opt`, left as is.
- deviations: "A Voucher Draft's page" row (Delete Draft only when nothing issued or names it; Step links and actions only for managers).
- Tests: draft test copy hold → 409 voucher_ended; OfferStep.test.ts (month-end, birthday month, days, empty text); Delete Draft asserted in VoucherDraftsTest.
