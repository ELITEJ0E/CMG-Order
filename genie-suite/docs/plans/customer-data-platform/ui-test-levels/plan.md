# CDP UI tests at the right level

**Goal.** The Playwright suite (`apps/cdp/tests/ui`, about 680 runs, 3.8 min, one shared harness) checks only what needs
Chrome; everything else is a component test (Vitest) or a feature test (Pest), which builders run while they build.
Coverage stays the same: a Playwright check is removed only when the lower levels check all of it.

**Done (8d4903c8).** Vitest in `apps/cdp` (`pnpm test`, Inertia stood in by `tests/vitest/setup.ts`), the first tests
(`hours.ts`, `ChannelBadges`, `MemberOrders`' sort), and the test levels described in `tests/ui/README.md`, which the orchestrator
chooses from by each slice's goal (no rule of its own).

**What each test should be:** [`audit.md`](audit.md) (9 December, read-only, not run: its timings are estimates). The
summary: about 475 runs stay, 120 of them need one size only; about 90 move to Vitest, 37 to Pest, 50 split, and 10
duplicate a Pest test exactly. Expected: 3.8 min to about 2.

## Slices

Every slice ends with the specs it changed run on the harness, so none starts while the v1.1 gaps build holds it
(`../v11-gaps/plan.md`, "Where to pick up"). Each slice is about an hour; a slice that moves a check writes the lower
test first, sees it fail against a broken component (as `MemberOrders.test.ts` was), then removes the Playwright check.

| # | Slice | Audit | Order and why |
|---|---|---|---|
| T1 | Measure: one full run with `--reporter=json`, the per-test timings saved here | §1 "timings are estimates" | First: every later slice is judged against it |
| T2 | `open()` waits for an app-ready signal, not `networkidle` (the layout marks the page ready once its deferred props and charts have loaded) | §1 win 1 | After T1; before the rest, since it changes every test's timing and may unmask flaky waits |
| T3 | One size where one is enough: sweeps' axe, requests and lit sidebar; the export downloads; parity's piece loop; member-trends' lifecycle loop | §3, wins 2–4, 8 | Any time after T2; touches only `sweeps`, `shell`, `parity`, `member-trends` |
| T4 | Remove the exact Pest duplicates (each checked against its Pest test first), and the Orders sort now in Vitest | win 6 | Any time; small |
| T5 | Journeys to Vitest: campaigns' goals and voucher swap, columns' Edit Columns loop, measure's legend logic | wins 5, 7, 9 | After T4 (shares `campaigns.spec.ts`) |
| T6 | The rest of the V and P moves, per spec, with the missing Pest tests written first (Voucher Settings' Undo has none) | §2 | Last; may split by spec |

## Log

- 2026-12-09 · Vitest and the testing rules · 8d4903c8 · the audit saved as `audit.md`
