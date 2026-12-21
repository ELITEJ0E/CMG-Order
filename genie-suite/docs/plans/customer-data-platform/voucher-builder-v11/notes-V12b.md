# V12b notes (worker)

Read slice-V12.md (V12b part) and this after a compaction, before any code.

## Status
- [x] IssueSource::promoCode, VoucherWallets::atMemberLimit (addCopy uses it), VoucherCodeBatch::name
- [x] CollectPromoCode (+ PromoCodeCollection value), lock, checks
- [x] endpoint `POST members/{member}/voucher-codes` (`consumer.vouchers.collect`, vouchers_app_only group, RecordAppDay),
      CollectPromoCodeRequest, PromoCodeCollectionResource
- [x] tests `tests/Feature/Consumer/PromoCodesTest.php` (16); ContractTest paths list +1
- [x] contract v0.27 (title, entry, flow block, §3.5 item 5 with a refusal table, §4 rows, §5 Not yet), openapi export
      (diff only V12b), ContractTest 17/17
- [x] docs: ADR-050 (decision 7, Consequences), CONTEXT.md Promo Code entry, deviations row "Voucher builder: Promo Code"
      removed (closed: codes collect, Who Can Collect enforced). Rows below it moved up one line (old row 98 is 97).
- [x] runs (2026-12-12): composer test 1888 (1884 passed; the 2 CheckDemoTenant arch failures; 1 SSL-negotiation flake in
      Analytics/LoyaltyTest, 12/12 alone); pint clean; Vitest 128; types, lint, build clean; journeys vouchers 26/26;
      Consumer/PromoCodesTest 16/16; ContractTest 17/17.

## Calls (mine, on top of the map)
- Contract version v0.27 (V4 took v0.26), not the map's v0.25.
- Concurrency: the Voucher row is locked (`lockForUpdate`) before every check, as ExchangeReward, so two collects of one
  Voucher (two Members on its last unique code, a shared code at its cap, one Member's two taps) run one at a time and
  the second sees the first's copy. The code row is read again under that lock. The unique code is then taken with a
  conditional update (`where member_voucher_id is null`); 0 rows refuses `promo_code_used`, rolling the copy back. No
  `lockForUpdate` on the code row: the Voucher lock already serialises it, and the conditional update guards anyway.
  Tests: the query order (lock before re-read and count), and a code taken between check and take (model event), each
  mutation-checked (removing the guard / the lock fails its test).
- Wrong-code lock: two RateLimiter keys. `promo:{tenant}:{member}` counts unknown codes (kept an hour from the first of a
  run); on the fifth, it is cleared and `promo-lock:{tenant}:{member}` is hit for 900 s, so the lock runs 15 minutes
  from the fifth wrong code (one key would lock until 15 min after the first). Only a collect clears the count; a real
  but refused code neither counts nor clears. `promo_code_unknown` carries `attempts_left` (as `otp_invalid`).
- A unique code collected by this same Member is `already_collected` (step 5), not `used`.
- Idempotency: refusals are rendered inside the route pipeline, so the middleware stores them: a retried wrong code with
  the same key replays and counts once (tested).
- Live moment for New/Existing: the later of the batch's `created_at` and the Voucher's first day 00:00 MYT (open
  question 1's default); new = joined at or after it.
- `limit: per_member` is checked (map), but once-per-Member comes first and nothing else gives a promo Voucher out, so
  today it is met only by a copy made by hand (the test does).
- 201 body: `{member_voucher_id, collected_at, voucher: WalletVoucher}` (nested, so the Wallet's schema is reused).
- Issue name (`source_name`): the batch as the Codes tab names it without "e.g.": the shared code, "First batch",
  "IG (Instagram)" / "Instagram".
- Validation errors are `400 invalid_request` in this API (not 422).
- plan.md not touched (coordinator's Handoff/Log).

## Verifier's low findings (fixed 2026-12-12, no commit)
- [x] 1. Edit Terms racing the first collect. `Vouchers/Http/VouchersController::update`'s non-draft path now locks and
      reads the Voucher again in its transaction (`lockForUpdate()->findOrFail`), decides fixed or not from that row
      (`SaveVoucherRequest::voucherAttributes(?Voucher $saved)`, defaulting to the route's), and passes it to the log and
      `remakeFirstBatch`. Fixed meanwhile: only the name, caps and pause save, and the flash says "Voucher saved. A Member
      got it while you edited, so its terms stay as they were." (computed before the update, so a Direct to Wallet
      Voucher saved with today as its first day does not say it). The form was checked against the unfixed rules;
      dropping the terms is safe.
      Collect side: the code is read again under the Voucher lock by its text and Voucher (`where voucher_id, code`), not
      `findOrFail(id)` (that rendered as `404 not_found` "no such endpoint", not a 500). Gone: `404 promo_code_unknown`,
      not counted (it was real). Tests: a `Voucher::retrieved` listener collects during the save's route binding (unique
      code, save asks promo_count 2: codes, its copy link, promo_count, amount, promo_who unchanged; name saved; flash);
      a `VoucherCode::retrieved` listener remakes the batch (TEATIME50 to TEATIME99) after the collect's lookup
      (`attempts_left` 5, then TEATIME99 collects). Both mutation-checked (old code fails each).
- [x] 2. Atomic wrong-code count. Each attempt is reserved first (`RateLimiter::increment`, atomic in the database cache
      store), before the lookup; over five, or the lock set meanwhile, answers 429 and gives the attempt back. A real
      code gives it back as soon as it is found; an unknown code keeps it and the 5th sets the lock (hit first, then
      the count cleared). `giveBack` clears the key if a decrement drops below 0 (a clear landed between). A 429 with no
      lock yet (five in flight) says Retry-After 900. Drafts and non-promo Vouchers are filtered in the lookup
      (`whereHas voucher`), so the give-back is decided before the transaction; neither changes after creation.
      Known edge, accepted: a real code's attempt counts until its lookup returns, so four wrong codes sent at the very
      same moment as a real one could lock at "five". Test: each lookup starts the next attempt (DB::listen), six in
      flight: five lookups, the sixth 429 before its lookup, the fifth locks; mutation-checked against the old order.
- [x] 3. `promo_code_not_started` detail: "The code's Voucher starts on 2026-11-01." (asserted).
- [x] 4. Test: the run of wrong codes lasts an hour from its first (59 min still counts, 60 starts a new run). Said in
      contract §3.5 item 5, the v0.27 entry, ADR-050 §7, CONTEXT.md and the endpoint's docblock / 429 text. Test:
      Segment-based Who Can Use It (Mei exited: `member_not_eligible`; Ali in it: collects). It fakes `EvaluateSegment`:
      in the parallel run the warehouse had facts from another test, so SaveSegment's first run made a run for the same
      date (unique violation).
- [x] 5. Contract §3.5 item 5: a new `Idempotency-Key` per code entered; a refusal is replayed for 72 hours to the same key.
- [x] ADR-050 §7 also says Save Changes locks and rereads, and a remade code is unknown and not counted.
- [x] openapi.json regenerated (docblock and 429 text); ContractTest 17/17.
- [x] runs: composer test 1893 (1890 passed; the 2 CheckDemoTenant arch failures; 1 skipped); pint clean;
      Consumer/PromoCodesTest 21/21; tests/Feature/Vouchers + Consumer 383/383.
