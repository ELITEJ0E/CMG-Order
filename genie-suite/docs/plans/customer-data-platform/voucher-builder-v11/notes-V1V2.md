# Slice V1 + V2 notes

Read this and `slice-V1V2.md` after a compaction, before touching code.

## Findings (2026-12-10)

- P/ ochip icon: `kit-fields.js:384` `ochipHtml` puts `<span class="ochip-ic">` (lucide icon, 14px) before the title;
  theme `.ochip-ic{24px, radius 6px, background var(--fill), color var(--ink-2)}`, `.ochip.on .ochip-ic{background
  var(--brand-50); color var(--brand)}`, `.ochip.bpk .ochip-ic{22px}`. `TYPE_IC` at `voucher-builder.html:325`.
  Lucide -> Tabler: gift IconGift, layers IconStack2, percent IconPercentage, banknote IconCashBanknote, sparkles
  IconSparkles, star IconStar, package IconPackage, tag IconTag; Cash Voucher (ours) IconWallet.
- P/ Percentage fields stack (`fstack`), not side by side.
- Description: read by `WalletVoucherResource` (consumer API, `description` nullable, "written by staff"),
  `VoucherWallets::voucher`, `RewardsController` (Voucher list), `SaveRewardRequest:100`
  (`input('description') ?? $voucher->description`, nullable), Show.vue (caption only when set). All already handle
  null, so no fallback is needed. BUT `SaveVoucherRequest::voucherAttributes` wrote `description => null` whenever the
  request had none, so a page that stops sending it would wipe stored ones: the request no longer takes `description`
  at all (rules, prepareForValidation, attributes); stored values stay, Copy still carries them.
- **Blocked (V2, To Month End): stopped.** A birthday Automation's new Voucher comes from this builder: the Automation
  builder's Offer step (`components/campaigns/builder/OfferStep.vue`, kind `automation`) opens `/vouchers/create`
  through the handoff, and this builder's To Month End is the only way any Voucher gets `month_end` (no seeder, no other
  path; ADR-041 §5 makes `month_end` the birthday month's validity). So To Month End stays a tab every Voucher can pick,
  after Fixed Dates, until the coordinator / user decide. The rest of Valid For is built: 7, 14, 30, 60 Days, Fixed
  Dates, and a stored Voucher's other day count as one more tab.

## Calls made

- A new Voucher still starts on Amount Off (v1.1 starts with no type) and on Fixed Dates (v1.1 starts with no validity),
  as today: the journeys and the server's defaults rely on them.
- Bonus Points' Minimum Spend shows only when the stored Voucher is Bonus Points with a minimum spend above 0; otherwise
  its Limits are Uses alone and it saves 0.
- Voucher Details' section descriptions (ours, v1.1 has none) kept: not marked in the map.
- Offer step's amount, percent and maximum fields sit in a 176px box (v1.1 `w-s`), wrapped in `w-44`: AffixInput
  binds `class` to its input, where `.affix > input { width: 100% }` wins, so the old `class="w-40"` did nothing.
- Valid For is a SegmentedSwitch (`data-test="valid-for"`), the From / Until (or Last Day to Issue) fields as today.
- deviations.md: row 79 rewritten (tabs plus To Month End and a stored count), row 87 narrowed to a stored Bonus Points
  Voucher's minimum spend, three rows added (Voucher Type tiles: Cash and the five greyed; a new Voucher's first
  choices; Voucher Details' lines).

## Checks run

- `pnpm types:check`, `pnpm lint:check`: clean. `pnpm test` (Vitest): 98 passed.
- `php artisan test --filter=Voucher`: 293 passed. `composer test`: 1795 passed, 2 failed (Arch tests on
  `app/DemoTenants/CheckDemoTenant.php`, untouched here, already failing), 1 skipped.
- `pnpm test:ui --project=journeys --no-deps specs/journeys/vouchers.spec.ts`: 18 passed (after `pnpm exec vite build`).
- `pnpm test:ui specs/sweeps.spec.ts -g oucher`: 30 passed.
