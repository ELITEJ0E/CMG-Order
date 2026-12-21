# W10 Loyalty's figure pages: worker notes

Slice map: `slice-W10.md`. Rows LR-1, LR-3 to LR-9. Re-read this and the slice map after a compaction.

## Plan

1. dbt: `member_voucher_id` in `data-pipeline/cdp/source.py` (point_entries) and `stg_cdp__point_entries`; new mart
   `cdp_points_channels_daily` (tenant, day, channel null when not on an order, points_earned, points_spent_cash,
   points_spent_voucher, cash_uses); contract in `marts/_cdp__models.yml`; unit test; existing unit tests' stg inputs
   gain the column.
2. PHP: `LoyaltyHistory::channels()`; reader `App\Analytics\LoyaltyMeasures`; `LoyaltyController::measure` and
   `cashUses` (JSON); routes `/loyalty/performance/{measure}` and `/loyalty/performance/points-used/cash-uses`.
3. UI seed (`tests/ui/database.php`): the new mart; cash redemptions and Reward exchanges in `loyalty()`.
4. Vue: `Pages/Loyalty/Measure.vue`, `components/loyalty/CashUsesDrawer.vue`, BreakdownRow `open` callback, KPI hrefs
   (Analytics.vue), sidebar lights Loyalty Performance, search SUBPAGES for the seven pages.
5. Tests: Pest (reader + controller), `pages.ts`, `measure.spec.ts`.
6. Docs: deviations rows (call, W10), hitl-details (HITL 34 built by W10), plan log is the coordinator's.

## Prototype facts (from the html, not in the shots)

- Points Issued: compares Points Used on the RIGHT scale; tabs Order Channels, Tiers (fixed). better higher.
- Points Used: compares Points Issued, Points Expired (right, default); tabs Reward Types (fixed; Mobile App only),
  Tiers. Cash row opens Cash Uses drawer; voucher row goes to Points-to-voucher (`/rewards`).
- Points Expired: inverted; compares Used, Issued on the LEFT scale; tab Tiers.
- Points Outstanding: not inverted on its page (its KPI card in rewards.html is inverted); compares Issued, Used
  (right); tab Tiers, column "Points Held", from holders at the period's end.
- Estimated Liability: inverted, money, no compares; tab Tiers by liability.
- Redemption Rate: pct, change in points (pts), k2 breakdown weight Points Issued; no compares.
- Redeeming Members: members; compares Points Used (right); tab Tiers, k1 measure "Members".
- Cash Uses drawer (points-used.html:20-33): title Cash Uses; sub "Points spent as money off an order, <range>. It is
  a discount, not a cash wallet, and it never lowers a member's tier."; figs Discount Given, Points Spent, Uses,
  Conversion ("N points = RM X"); By Order Channel (Order Channel, Points, Share); "Kiosk does not offer
  points-to-cash."; Recent Uses (Member, Date, Order Channel, Points), 10 rows, open the member.

## Decisions

- Routes as the slice map: `/loyalty/performance/{measure}` (slugs = prototype file names, `LoyaltyMeasures::MEASURES`),
  Cash Uses JSON at `/loyalty/performance/points-used/cash-uses?period=N` (`App\Customer\Loyalty\Http\CashUsesController`;
  the live Ledger read is `App\Customer\Loyalty\CashUses` because arch tests keep PointEntry/Member out of Analytics).
- Tier = Member's tier on the as-of date (as tierPoints/tiers); flows vs the period before, stocks vs the day before.
- Points not on an order: channel row keyed '' -> label "Not on an Order" (deviation, call W10).
- "Kiosk does not offer points-to-cash." becomes the channels Members earn in where Loyalty Rules give no
  points-to-cash (`ProgrammeVersion::spendsIn`; POS never does, POS contract v0.4, HITL 37); the app only with the
  Mobile App. JSON `notOffered` (deviation).
- Discount Given = points valued at the programme's rate now (D16), as liability.
- Points Outstanding change colour: better 'lower' as its KPI card (deviation: points-outstanding.html not inverted).
- Recent Uses without personal data: Member ID, no link (as Top Referrers).
- Search lists the seven under Loyalty Performance, as v1.1 shell.js SUBPAGES (not a deviation).
- Prototype compares on the right scale: the compare line takes scale 'beside' (right), or 'figure' when `left`.
- Channel and reward rows read Title Case through `orderChannelLabel` (loyalty.ts): POS, Mini Program, Mobile App.
- `MeasureBreakdownCard`: `BreakdownRow.action` (a button in the name cell) and `valueLabel` (k1 column head).
- UI seed: cash uses on every 5th member order in the last 90 days, moved to app / mini_program (POS takes no points
  as cash); six Reward exchanges; `loyalty:expire-points` each business day so Points Expired has a history.
- CashUses day bounds: KL midnight converted ->utc() (Eloquent writes Carbon without tz).

## Progress

- Done: everything in the plan. Pest LoyaltyMeasuresTest + LoyaltyTest 31 pass; Arch only the two known
  CheckDemoTenant failures; types, lint, Pint clean; `pnpm build` and full `pnpm test:ui` 590 passed, 27 skipped;
  pipeline pytest test_cdp_source 24 pass.
- Docs: deviations rows (call, W10); archive/hitl-closed.md HITL 34 built by W10; hitl-details calls list W10 line.
- Dev environment needs (coordinator): re-run grants `infra/postgres/grants/cdp-customer.sql`; a CDP load (reloads
  point_entries, `reload=1`); a CDP dbt build (staging + `cdp_points_channels_daily`). No migrations.
