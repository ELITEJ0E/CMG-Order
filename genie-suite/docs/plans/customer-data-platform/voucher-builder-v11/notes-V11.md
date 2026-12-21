# V11 notes (worker)

Read slice-V11.md and this after a compaction, before any code.

## Calls (mine, on top of the map)
- Until Paused is a Validity case, `until_paused` (column widened to 20), not "fixed with valid_until null": a draft
  with Fixed Dates and no Until yet would read as Until Paused otherwise. valid_until null = until_paused on a created
  Voucher (check constraint); until_paused only for distribution wallet. Copies' expires_on null too.
- `vouchers.distribution` column: catalogue | wallet. Redeem with Points stays catalogue in the column (a Reward names
  it); the draft jsonb keeps the builder's choice (null/catalogue/points/wallet) as V7 left it.
- Hold of a direct Voucher: one copy per order (a second hold on the same order, e.g. cash, is
  409 voucher_all_held_on_order); a copy held on another order is not taken: a new copy is made.
- Nullable valid_until spread beyond the map's list: MemberRecord (Member page wallet), ShopRewardResource,
  MessageFills (unreachable for wallet, null-safe), Validity, VoucherTests. Small: kept Until Paused.

- Voucher gains isDirect, termsFixed(?at), isOnOffer (content may link: open + copies left), isInWallets (direct,
  on offer, started; consumer Content filter). isIssuable = !direct && isOnOffer. notIssuableReason: direct last.
- VoucherWallets: addWalletCopy(Voucher, memberId) (throws CannotIssueVoucher at cap), private newCopy shared with
  addCopy; onOffer() list for Content editor; validDays ?int.
- VoucherReferences (new, App\Customer\Vouchers): givers(id) = carriers->name || Reward; deletable(Voucher) moved
  from VouchersController. SaveVoucherRequest after(): draft named by givers can't switch to wallet (error on
  `distribution`).
- SaveVoucherRequest: private direct() (input for new/draft, column for created); validity Rule::enum->only();
  valid_until exclude_if:validity,until_paused; cap_per_member prohibitedIf direct; isIssued -> termsFixed;
  voucherAttributes sets `distribution` column for new/draft only.
- Problems: 404 voucher_not_found detail changed (mentions Direct to Wallet); 409 voucher_paused, voucher_sold_out.
- Wallet: direct ones sort after every last day (null valid_until '9999-12-31'); leaves when uses_period total and
  use_limit_reached.
- Pause flash for direct: "Voucher paused. It is out of Wallets until you resume it."
- Known gap: MemberRecord shows a paused direct Voucher's copy as 'expired' (copyUsable false). Left.

## Status
- [x] migration
- [x] model/terms/validity/eligibility of nothing-else-gives-it
- [x] holds + wallet + IssueSource
- [x] stage, rows, controller, request (existing Vouchers + Consumer suites pass)
- [x] frontend
- [x] consumer resources + contract v0.25 + openapi
- [x] docs (ADR-049, ADR-041 §3 §4 §5 amendments, CONTEXT, deviations). i18n: none added, translations are paused (AppTest's catalogue check is skipped).
- [x] tests: DirectToWalletTest (10), VoucherStageTest +1, VoucherPageTest +1, journey +1 (and step 5's wallet enabled)
- [x] full runs: composer test (only the 2 CheckDemoTenant arch failures), pnpm test, types, lint, build, voucher journeys 22 passed

Test notes: orderCompleted's default business_date is 2026-10-20, so a completion that must count today's uses passes business_date/completed_at; after travelTo, re-fake Keycloak's JWKS (`$this->keycloak->discovery()->jwks()`) or the consumer API answers 503.

## Review fixes (verification round 1), status when stopped
- F1 pick order: done in code (VoucherHolds: free copy, else new copy under cap and not held on this order, else move the copy held on another order, else voucher_sold_out / voucher_all_held_on_order; walletCopy() removed). ADR-049 §3/§4, ADR-041 §4 amendment, CONTEXT, contract §3.5 bullet + v0.25 entry + §4 row, consumer VouchersController docs and RespondsWithProblem text reworded. Left: regenerate openapi.json (`php artisan scramble:export --api=consumer`; the voucher_sold_out text and hold doc changed) and run ContractTest.
- F2 direct pages: done (Show.vue Campaigns and Issues tabs' empty text and Issues description for wallet; profile startedOn = first day once reached, in VouchersController; Edit.vue Locked Rules "Fixed once in Wallets" and bar "In members' Wallets, :count copies made"). Left: journey/page assertions for the new texts.
- F3 v1.1 text: done (Valid For description is v1.1's for all; the extra hint hidden for direct; new `distributionName()` in vouchers.ts gives "Save to catalogue" / "Redeem with points" / "Direct to wallet" for Summary, Review, Locked Rules, Edit Terms' read-only way, Show's Distribution rows, issue source and member labels, ReadyCheck, change-log words; step 5 tiles keep Title Case). Journey and Vitest expectations updated. Also: Content's banner `problem` now uses new `Voucher::notOnOfferReason()` so a direct Voucher is not flagged.
- F4 OfferIssue members once per Member: done (VoucherWallets::newCopy).
- F5 tests: written, not yet confirmed passing: DirectToWalletTest adds cap two-carts, uses-limit two-carts, members counted once, before first day, Segment eligibility, banner/content editor; VoucherPageTest startedOn now '2026-10-01'.

Last runs: `pnpm types:check` and `pnpm lint:check` clean after the frontend edits. DirectToWalletTest was running when stopped (result below if it came in). Not yet rerun: Vitest, Vouchers/Consumer/Content/ChangeLog/Api suites, pint, build, journeys, composer test.
DirectToWalletTest result: 15 tests, 14 passed. The one failure is in the new Segment test, line ~202. After Ali leaves the Segment, the test expects his Wallet to list the Voucher with `member_not_eligible`. Wallet.php instead leaves out a direct Voucher for a Member it is not for, unless they hold a test copy, even if they hold an ordinary copy (decided earlier). Left: decide which to keep. Either change the test to `assertJsonCount(0, 'data')`, or have Wallet list held copies with `member_not_eligible`, as catalogue Vouchers do. The hold refusal on the next line is unaffected.

## Round 2 status
- A done: Wallet::list no longer filters direct() by eligibility; `$inWallet = eligible && direct->has(id)`. An ineligible Member holding any copy of a direct Voucher gets it listed as member_not_eligible; one holding none gets it left out. Contract (§3.5 bullet, v0.25 entry) and ADR-049 decision 2 reworded to say so.
- C done: vouchers.spec.ts direct journey extended (Campaigns/Issues empty texts, Issues description, Locked Rules "Fixed once in Wallets", bar "In members' Wallets, 0 copies made"). VoucherPageTest startedOn already asserted.
- Ran OK without DB: pint, pnpm test (106 passed), types:check, lint:check, pnpm build.
- BLOCKED: Postgres on :54321 is down (Docker Desktop not running, colima stopped). Left to do once it is up: `php artisan scramble:export --api=consumer` (needs DB; the file in resources/contracts is stale for the F1 text? ContractTest decides), ContractTest, DirectToWalletTest, composer test, `pnpm test:ui` vouchers journey spec.

## Round 2 results (Postgres up)
- Wallet.php had a second filter: the early `return null` for a direct Voucher used `$candidates->isEmpty()`; now `$copies->isEmpty()` (ineligible Member with a copy is listed member_not_eligible). 
- openapi.json regenerated; diff is only V11's text (Wallet, hold description, 404/409 texts, content, voucher_id, one more block). ContractTest + DirectToWalletTest: 32 passed (275 assertions).
- composer test: 1839 tests, 1835 passed, 2 failed (the CheckDemoTenant arch ones, as main), 1 error (AppDaysTest, a transient SSL negotiation connect error; passes alone 4/4), 1 skipped.
- pint passed. Vitest 106, types, lint, build clean (before the last Wallet.php-only change).
- Journeys NOT run: global-setup signs in through Keycloak (:8180), which is not running.
