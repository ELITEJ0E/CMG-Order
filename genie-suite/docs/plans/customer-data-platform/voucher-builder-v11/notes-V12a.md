# V12a notes (worker)

Read slice-V12.md (V12a part) and this after a compaction, before any code.

## Status
- [x] migration `database/migrations/customer/2026_12_13_000000_voucher_promo_codes.php` (tests only)
- [x] model: Distribution::PromoCode, PromoKind, PromoWho, VoucherCodeBatch, VoucherCode, Voucher (TERMS, isPromo,
      isGivenOut, codeBatches), VoucherCodes, VoucherStages::rewarded, VoucherPerformance::RETURNING
- [x] SaveVoucherRequest (promoRules, after(): taken + givers, promoAttributes, draftState promo)
- [x] VouchersController (store/update firstBatch, update remakeFirstBatch, copy blanks promo_code, show codes tab +
      lazy `codes` + profile.newMembers, details.promo, distribution promo row, index givenThrough, draftState promo)
- [x] VoucherCodesController (create/store/download) + routes `vouchers.codes.create|store|download`
- [x] Change Log: `voucher.codes_add` (place, codes, prefix); changes.ts FIELDS + ACTIONS
- [x] frontend: types, vouchers.ts helpers, voucherReview.ts, Edit.vue Promo Code section, EstimatedCost audience,
      Draft.vue promo, Show.vue (Codes tab, Add Codes primary, chip, Distribution row, Profile New Members),
      ReadyCheck, Codes/Create.vue, members.ts offerSourceLabel, `.rule-card` CSS
- [x] tests: `tests/Feature/Vouchers/PromoCodesTest.php` (12), VoucherPageTest (codes [], promo null), VoucherDraftsTest
      (promo null), Vitest in `voucherReview.test.ts` (4 promo cases), journey `vouchers.spec.ts` Promo Code (+ :90 fixed)
- [x] docs: deviations (row 83 now "Voucher builder: Promo Code", row 87 widened, 2 new rows: Codes tab Download, promo
      Voucher in Campaigns), HITL 108 answered (hitl.md moved to Not waiting on you; hitl-details), ADR-050, ADR-041
      Consequences line, CONTEXT.md "Promo Code" glossary entry
- [x] runs (see the report)

## Calls (mine, on top of the map)
- A promo Voucher is given out only by its codes (as v1.1's campaign builder keeps "Voucher code" vouchers out of
  ordinary campaigns): `isGivenOut()` false, so `isIssuable` false, like Direct to Wallet; a draft a giver names can't
  switch to Promo Code. `addCopy` takes a promo Voucher only from a `promo_code` source.
- promo_* are in `Voucher::TERMS` (fixed after the first copy, logged via LOGGED) but NOT in the `Terms` value class /
  `toArray` (the map said so): `distribution` set the precedent, Terms is use conditions read by the consumer API and
  wallet; the page gets `promo` via `details()`.
- Draft keeps Promo Code as typed in `vouchers.draft.promo`; columns only hold what Create would take (V4 pattern).
- Edit Terms of a created promo Voucher before its first copy shows Promo Code editable (way read-only); a change of
  CODE_TERMS deletes the first batch (place null) and makes it again.
- Created flash for promo: the default "Voucher :name created." (v1.1 adds the campaign hint only for Given out).
- Codes tab: no Add Codes inside the panel (v1.1 has it only in the header); Download per unique batch (deviation).
- Add Codes refused for a draft, a non-promo Voucher, an ended one or one past its last day; paused allowed.
- Prefix default on Add Codes: the Voucher's promo_prefix, else the Tenant's initials (server `initials()`).
- Example codes in the builder: v1.1's fixed-seed `sampleCodes` (vouchers.ts), so they match the prototype.
- Rows 41 and 98 of deviations.md ("no Voucher has a code until HITL 108") left for V6: v1.1's Code there is the
  Voucher's own code, not a promo code.

- `promo_who` is null for a Voucher not collected by code (check: `(promo_kind is null) = (promo_who is null)`), so a
  catalogue Voucher's Create logs no promo field.
- `VoucherCodes` writes through `CustomerDatabase::connection()`, not the DB facade (arch test).
- Add Codes page panel test id `codes-form` (the Voucher page's header link is `add-codes`).
- Open, beyond V12a: v1.1's self-promote Campaign carries only promo code Vouchers (`campaign-builder.html:443`); ours
  still carries a catalogue one, and no Campaign can name a promo Voucher. Deviation row added; for the plan.

## Verifier fixes (round 2)
- Codes tab: `.vch-codes` (components.css, by `.vch-carriers`) is `table-layout: auto`, `min-width: 760px`, cells on one
  line, so each batch name and example code shows in full and the table scrolls sideways in `.data-tbl-wrap`, as v1.1.
- Add Voucher Codes: no trail; the top bar's title "Add Voucher Codes" and Back named "Back to {name}", as v1.1's top bar
  makes its hidden `a.crumb.back` the chevron. New optional `backLabel` prop through CdpLayout, CdpShell and CdpTopbar
  (it overrides the trail's "Back to :page"); the other pages are unchanged.
- Widths as v1.1: `.inp` is `width: 100%` unlayered, so a Tailwind `w-*` on it loses; widths go as `max-w-[…]` on the
  input, or a width on the FormField or a wrapper. Add Codes: place 290px (w-m), count and prefix 176px (w-s). Builder:
  code max 290px with Suggest on the same row (no wrap); How Many and Suffix 104px (w-xs), Prefix up to 290px, wrapping,
  so 390px stacks them. Example codes note `.form-note--plain` (v1.1 `fnotice info`: fill, line border, ink3 icon).
- A promo Voucher has no Campaigns tab (Show.vue tabs, and the controller's tab allowlist); every other Voucher keeps it.
- Send to Test Members kept for a promo Voucher (test copies, terms not fixed): ADR-050 §5, a Pest test in
  SendToTestMembersTest.
- ReadyCheck: "No code batch active yet" dropped. Create always makes the first batch, so a promo Voucher is Scheduled
  with a day or Running, never Ready. Its "Promo code scheduled / active from :date" line has a Vitest
  (`components/vouchers/ReadyCheck.test.ts`).
- Tests: PromoCodesTest's Change Log test (create, update, codes_add details), `changes.test.ts` (Vitest).
- v11-gaps `plan.md` "Not built here" now points promo codes at this plan; `add-codes.html` (self-promote) stays there.

## Signatures
- `VoucherCodes::firstBatch(Voucher, int $userId): ?VoucherCodeBatch` (caller holds transaction)
- `VoucherCodes::remakeFirstBatch(Voucher, int $userId): void`
- `VoucherCodes::addBatch(Voucher, string $place, int $count, ?string $prefix, int $userId): VoucherCodeBatch`
- `VoucherCodes::rows(Voucher): list<{id, kind, place, prefix, suffix, codes, example, first, used, newMembers, createdAt}>`
- `VoucherCodes::newMembers(Voucher): int`, `lines(VoucherCodeBatch): Generator`, `takenBy(string, ?int): ?string`,
  `static normalise(string)`
- `VoucherCodeBatch::issueKey(): 'code-batch:{id}'`
- vouchers.ts: cleanCode, codeInitials, suggestCode, sampleCodes, sharedCodeBad, codeCountBad, promoText, promoSub,
  promoWhoLabel, codePlaceLabel, codeBatchLabel, codeKindLabel, VOUCHER_CODE_PLACES, CODE_ALPHABET, MAX_CODES

## For V12b
- The consumer contract is at v0.26 (V4 took it), so V12b's change is **v0.27**, not v0.25 as slice-V12.md says.
- `VoucherWallets::issueOnce` refuses every promo Voucher (`!isGivenOut`), so collecting goes through `addCopy` (or
  amends that guard). `addCopy` does not check `isOpen` (paused, ended, past its days): the caller (`CollectPromoCode`)
  must. Nor does it enforce one copy per Member per code: the collect checks it (map step 5).
- `newCopy` already sets `first_issued_at` on the first copy, so the terms fix (D9) and `remakeFirstBatch` stops.
- `IssueSource::promoCode(batchId, label)`: kind `promo_code`, key `VoucherCodeBatch::issueKey()` (`code-batch:{id}`);
  `rows()`/`newMembers()` already read used copies under those issue keys.
- `VoucherWallets::addCopy` already accepts a promo Voucher only with a `promo_code` source.
- Set `voucher_codes.member_voucher_id` + `collected_at` for a unique code (check constraint: both or neither).
- Enforce `promo_who` (new/existing vs the later of batch `created_at` and the Voucher's first day, MYT).
- Codes CSV `Collected`/`Collected On` read `collected_at`: shared code rows never get one.
