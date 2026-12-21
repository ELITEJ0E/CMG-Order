# Notes B2

Done, not committed. Rule: a birthday Automation's `month_end` copy lasts to the later of the issue month's end and the birthday month's end.

Signatures changed (all new params optional, last):
- `Validity::copyDays(..., CarbonImmutable $issuedOn, ?CarbonImmutable $occasion = null)`; MonthEnd = max(issue month end, occasion month end).
- `Voucher::copyDays(?CarbonInterface $at = null, ?CarbonImmutable $occasion = null)`.
- `VoucherWallets::issue(..., bool $upToCap = false, array $occasions = [])` (Member ID => Y-m-d); `issueOnce` computes copyDays per Member inside the insert map (1000-row chunks kept). `addCopy`, `validDays`, test sends unchanged.
- `Offers::giveUpToCap(..., bool $upToCap = true, array $occasions = [])`, `Outreach::giveOfferUpToCap(..., array $occasions = [])`.
- `DeliverAutomationRun::birthdays(AutomationRun)`: for AutomationTrigger::Birthday, latest fired `occurred_on` per Member; [] otherwise.

Words: vouchers.ts (2), changes.ts, types/cdp.ts comment, ADR-041 §5 amendment 2026-12-10, deviations.md Valid For row. No i18n lang files hold the keys.

Tests added: AutomationsTest (days_before 7, birthday 5 Nov, issued 29 Oct => 2026-10-29..2026-11-30; on_the_day 29 Oct => ..10-31); VouchersV2Test Validity::copyDays with occasion.
Results: composer test 1808 tests, 1805 pass, 2 CheckDemoTenant arch failures (as on main). Vitest 98 pass.
