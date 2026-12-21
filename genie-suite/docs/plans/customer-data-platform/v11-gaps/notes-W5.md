# W5 notes: the Member and Order pages

Worker notes for slice W5 ([slice-W5.md](./slice-W5.md)). Read this and the slice map after a compaction, before code.
`provisional.md` is gone (removed in 2957ece0), so the slice map's "update provisional.md" item has nothing to update.

## Where things are (found 2026-12-07)

- Pages live in `apps/cdp/resources/js/pages/` (lowercase on disk). Member: `pages/Members/Show.vue`; tabs in
  `components/member/{MemberOrders,PointsTab,ReferralsTab}.vue`. Order: `pages/Transactions/Show.vue`; All Orders `Index.vue`.
- `components/page/RecordHead.vue`: props `name`, `kind: IdTileKind` (`grey` already exists, `pageTrail.ts`), `icon`,
  `nameTest`; slots chips, caption, actions, links. Links use `title` for their tip and `data-label` (slide-in label).
  Embed CSS: components.css ~6938 (name visually hidden, `.id-tile--lg` hidden), ~7023 (`.record-head`, `.rec-links`).
- Slide-in title initials: `records.ts:229` reads `[data-record-name]`'s `data-record-initials`.
- Server: `MemberRecord::orders(Member, int $page)` (app/Customer/Members/MemberRecord.php:114), called from
  `MembersController::show` (+ the anonymised branch) with `orders` query; `OrderRecord::read(order, othersPage)` →
  private static `others()`; `TransactionsController::show` reads `others`. Sorts: `OrderColumn` (`sortSql`, `nullable`).
- Referrals: `ReferralsPanel::for` (app/Customer/Referrals/Http/ReferralsPanel.php); successful = `ReferralStatus::Rewarded`.
- Tests: Pest `tests/Feature/Members/MemberProfileTest.php`, `tests/Feature/Transactions/TransactionsTest.php`; UI
  `tests/ui/specs/slide-in.spec.ts` (uses `member-summary` as the loaded signal), `journeys/members.spec.ts`,
  `parity.spec.ts:240` (`member-more` measured against v1.0's first `.hdr-acts .btn` = Adjust Points).

## Plan

1. RecordHead: `initials` prop (letters on the grey circle, `data-record-initials`).
2. Member page: RecordHead (initials, stage chip with tip, Adjust Points + ⋯), links (Name, Tier, Joined, Referrals,
   Referred By), SegTabs under it, KPIs from terms (MB-6/7/8); Profile caption (MB-9); reach chips (MB-11); Engagement
   trimmed (MB-12); addresses (MB-15); short dates.
3. Member Orders tab: server sort (MB-16), short dates; Points tab short dates.
4. Referrals tab (MB-18/19); `ReferralsPanel` `successful` count.
5. Order page OR-1..9: RecordHead grey receipt tile, links, details tips, member card tips (+ usualGap/quietDays on
   `OrderRecord::member`), Other Orders sort (server) + row opens slide-in + Service Type/Points Earned + embed columns.
6. All Orders OR-13 Customer, OR-14 Payment (server columns).
7. Import MB-21/22/23; OR-16 axis "5d".
8. Pest + UI tests.

## Signatures

- `RecordOrderSort::from(mixed $value, array $columns): self`, `->apply(Builder $query, array $own = [])`, `->value(): string`
  (app/Customer/Orders/RecordOrderSort.php). Default `-date`; an unknown key falls back to it; ties newest first.
- `MemberRecord::ORDER_SORTS`, `MemberRecord::orders(Member, int $page, ?RecordOrderSort $sort = null)` → page + `sort`.
  URL `orders_sort` (MembersController, Show and Anonymised).
- `OrderRecord::OTHERS_SORTS`, `OrderRecord::read($order, int $othersPage, ?RecordOrderSort $sort = null)`; `others` carries
  `sort`; `member` gains `usualGap`, `quietDays`. URL `others_sort` (TransactionsController::show).
- Both record pages get `asOf` (the business day, `BusinessDay::today()`), passed down to the tabs for short dates.
- `ReferralsPanel` data gains `successful` (Rewarded count).
- `OrderColumn::Payment` (OneOf, nullable; `PAYMENT_SQL`/`PAYMENTS_SQL`), `OrderColumn::Customer` (sort only, filter null;
  the UI maps a Customer filter onto Member ID's `member` oneOf). Rows carry `payments: string[]`; the CSV gains Payment.
- Frontend: `formatShortDateTime(iso, today?)` (i18n/index.ts); `terms.ts` `rhythmBasis(usualGap)`, `quietBasis(quietDays,
  usualGap)`; `transactions.ts` `PAYMENT_METHODS`, `paymentLabel()`, `ORDER_FILTERS.payment`; `RecordHead` `initials` prop;
  CSS `.id-tile--initials`, `.fact-pill`, `.reach-chips`, `.reach-no`, `html.cdp-embed .embed-hide`.
- Tests: Pest in MemberProfileTest, TransactionsTest, ReferralsTest; UI `specs/record-pages.spec.ts`; seed samples
  `guestOrder`, `unreferred` (tests/ui/database.php); pages.ts 'Guest order', 'Member Referrals, none'.

## Calls

(each changes what staff see)

1. Sorts: every column sorts both ways on the server (Member's Orders, Other Orders), default newest first, ties newest
   first, a sort goes back to page 1 and lives in the URL (`orders_sort`, `others_sort`). Running Total keeps each
   order's own running total whatever the sort. Other Orders' description reads "Newest first" or "Sorted from a column header".
2. "As at" dates use the business day, not the browser's today.
3. Engagement keeps First Order, Last Seen, Visit Cadence and App Account (the rest is in the header or the figures).
   App Account reads "Yes, last used <date>": there is no first-login date to show "since".
4. Joined Date and the other date-times use `formatShortDateTime` (short date plus time).
5. On the Order page the Member card's Tier tip gives the earn rate only when the member's tier is the order's tier.
6. Reach chips are the prototype's grey `.fact-pill`, not TagChip (no TagChip tone matches).
7. Referrals: Refer a Friend and Referred By panels kept. The friends table shows Joined in place of Invited (no invite
   date per friend). The empty line depends on an app account (a device, a code or an invite).
8. The links row names the referrer (the page is already gated by `members.view_personal`); the Order page links the
   Member by code only, and shows a plain span to staff who may not open Members.
9. All Orders' Customer is sorted on the server; its filter is Member ID's `member` filter. Payment filters on any method,
   lists methods in paid order, and is added to the CSV after Status. Both columns are off by default.
10. In the slide-in, the order's minor columns (Category, Combo, Unit Price, Promotion, Voucher; Other Orders' Outlet,
    Order Channel, Service Type, Points Earned; a friend's Joined) are hidden (`embed-hide`).

11. The Member's tabs are the design system's segmented SegTabs straight under the links row (16px), not v1.1's
    underline tabs closing a white `.ent-top` band (6px). The figures sit 16px under them (v1.1: 17).
    `parity.spec.ts`'s tab-spacing test now measures against v1.1 (it measured v1.0's tabs-between-figures-and-cards).

## Left out

- The anonymised Member page keeps its own head (not moved to RecordHead); it gets short dates and the sortable Orders.
- The Customer column is not in the CSV (the Member ID column already says it).
- No migration.

## After the verifier (coordinator, 2026-12-07)

PASS with minor findings. Engagement's First Order and App Account wording, the Referrals tab's extra cards and Joined column, and the Joined tip are rows in `deviations.md` (the tip is the sign-up sentence alone). Follow-ups: a voided order sorts by its stored Amount (0) and Running Total, so a sort can look out of order around it; `formatShortDate` writes "Sept" under en-MY in Chrome where v1.1 writes "Sep" (W1's, every page).
