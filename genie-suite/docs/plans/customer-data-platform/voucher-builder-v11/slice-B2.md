# Slice B2: a birthday Automation's month-end copy lasts to the end of the birthday month

Worktree `/Users/bx.chiew/dev/work/genie-suite-voucher-builder`, branch `feature/cdp-voucher-builder-v11`. All paths below are under `apps/cdp/` unless they start with `docs/`.

## The bug

`Validity::MonthEnd` (`app/Customer/Vouchers/Validity.php:20-34`) ends a copy at the end of the month it was **issued**. ADR-041 §5 assumed a birthday Voucher is issued on the 1st of the birthday month (the old `birthday_month` Moment, §6). Since K8a (2026-12-01) a birthday Automation can also fire **days before** the birthday (`AutomationTiming::DaysBefore`, 1 to 60 days). So a birthday on 5 Nov with "7 days before" issues on 29 Oct and the copy expires 31 Oct, before the birthday month starts.

## The rule to build

A `month_end` copy given by a **birthday Automation's run** lasts from its issue day to the end of the **birthday's month**, that birthday being the firing's `occurred_on` (the Moment's day, this year's birthday). If the copy is issued after that month has ended (a late retry), it lasts to the end of the issue month instead: the later of the two month ends. Every other issue (a Campaign's Broadcast, any other Automation trigger, a Reward, a tier reward, a referral, a test send) keeps today's rule, the issue month. A tier's birthday reward (`TierRewards.php:103,125`) is given in the birthday month, so it is right already: leave it.

## Where it flows (read these, change what the rule needs)

- `app/Automations/DeliverAutomationRun.php:60-70`: `$memberIds = $run->firings()->fired()...->pluck('member_id')`; then `$outreach->giveOfferUpToCap($offer, $memberIds, IssueSource::automationRun(...))`. The firings carry `occurred_on` (`AutomationFiring.php:21,37`, a date cast). The run's trigger is `$run->automation->trigger` (`AutomationTrigger::Birthday`).
- `app/Campaigns/Outreach.php:236-243` `giveOfferUpToCap(Offer, array $memberIds, IssueSource): array`
- `app/Customer/Offers/Offers.php:80-93` `giveUpToCap(Offer, array $memberIds, IssueSource, bool $upToCap = true): array` → `$this->wallets->issue(...)`
- `app/Customer/Vouchers/VoucherWallets.php:76-176` `issue()` / `issueOnce()`: one `[$validFrom, $expiresOn] = $voucher->copyDays($now)` at line 134 for every Member, then the bulk insert at 155-166. This must become per Member (group the inserts by their days if you like; keep the 1000-row chunks).
- `app/Customer/Vouchers/Voucher.php:188-198` `copyDays(?CarbonInterface $at = null)` and `testCopyDays` (205-212): callers at `VoucherWallets.php:134, 215, 288` (`validDays`, the builders' hint: leave as today's rule).
- `app/Customer/Vouchers/Validity.php:27-34` `copyDays(validFrom, validUntil, ?int $days, CarbonImmutable $issuedOn)`.

Design guidance (the coordinator's; change it only with a reason in your notes):
- Carry the day each Member's copy is for as data, not as a new IssueSource kind: e.g. an optional `array<string, string> $occasions` (Member ID ⇒ `Y-m-d`) or a small value object, passed from `DeliverAutomationRun` down to `VoucherWallets::issue`, used only by `month_end`. `DeliverAutomationRun` builds it only for `AutomationTrigger::Birthday` (one fired firing per Member a year; if a run somehow has two for a Member, take the latest `occurred_on`).
- `Validity::copyDays` takes an optional `?CarbonImmutable $occasion`; `MonthEnd` ends at the later of the issue month's end and the occasion month's end. `Fixed` and `Days` ignore it.
- A retry of the same run returns the first issue and does nothing (`issue_key`), so no change there.

## Words to update (the rule is no longer "the month issued")

- `Validity.php:19` docblock, `Voucher.php` near 173 if it mentions it.
- `resources/js/vouchers.ts:136` "Valid to the end of the month issued", `:212` "To the end of the month issued"; `resources/js/changes.ts:184` the same words; `resources/js/types/cdp.ts:700` the comment. Suggested text: "To the end of the birthday month, or the month issued" (short: keep `validForText`'s "To month end" as is). Check the `__()` keys exist in the i18n files the app uses (`grep -rn "end of the month issued" apps/cdp packages/i18n`), and update every locale file that has them.
- `docs/adr/041-discount-and-cash-vouchers.md:21` §5: add a dated amendment (2026-12-10) in the ADR's own style, as §6's "*Superseded ...*" line: a birthday Automation's copy lasts to the end of the birthday month.
- `docs/plans/customer-data-platform/deviations.md:82` (Valid For): its reason says To Month End is "its only way to the birthday month"; keep the row, adjust only if the wording is now wrong.

## Tests to extend

- `tests/Feature/Automations/AutomationsTest.php:221-250` ("days before the birthday ...") shows the setup: `automation('birthday', [...'timing' => 'days_before', 'timing_value' => 7, ...])`, Members' `birthday` set, `$this->artisan(RecordMoments::class)`, `$this->travelTo(...)`, `runAutomations()`. `:589-604` shows an Automation with a Voucher (`makeVoucher([...])`, `'voucher_id' => $voucher->id`) and reading `MemberVoucher` rows. Add one test: a `month_end` Voucher on a birthday Automation 7 days before; birthday 5 Nov, issued 29 Oct ⇒ copy `valid_from` 2026-10-29, `expires_on` 2026-11-30; and a Member whose birthday falls in the issue month (on the 1st-of-month timing, or "on the day") ⇒ end of that month.
- `tests/Feature/Vouchers/VouchersV2Test.php:174-187` covers the issue-month rule for a plain issue: keep it passing (it is the "every other issue" case).
- A unit test for `Validity::copyDays` with an occasion, if there is a unit test file for it (`grep -rn "copyDays" tests`); otherwise the feature test is enough.

## Run

- `cd apps/cdp && php artisan test --compact tests/Feature/Automations tests/Feature/Vouchers` while working; then the whole suite `composer test` (expected: all pass but the 2 `CheckDemoTenant` arch failures that are on main too). Vitest `pnpm test` if you touch TS.
- This worktree has its own test databases; run tests freely. Do not migrate the dev database (no migration is needed for this slice).

## Done when

- The new test passes, and the suite is as above. Notes in `notes-B2.md` beside the plan. Do not commit: the coordinator reviews and commits.
