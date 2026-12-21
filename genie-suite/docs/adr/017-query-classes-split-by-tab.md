# ADR-017: Backend Query classes split along Domain Page Tabs

**Status:** Accepted

**Date:** 2026-08-27

## Context

Two backend Query classes have now independently grown to cover every Tab of
a multi-Tab Domain Page in one file: `MemberOverviewQuery` (1,577 lines across
Customers' Overview/Behaviour/RFM/Lifecycle and Loyalty's Tiers) and
`MenuMetricsQuery` (974 lines across Menu's Overview/Category/Sub-Category/
Items/Menu Engineering/Combos, plus cross-page callers in the top-level
Dashboard Overview page and the Sales Domain Page). Both were split
one-class-per-Tab — `ca7851e` for Customers/Loyalty, this change for Menu —
without a recorded rule. `CONTEXT.md`'s **Tab** glossary entry already states
the convention informally ("Backend query classes are named after the Tab
they back — one class per Tab once it earns its own seam"), but nothing
records *how* to judge "earns its own seam," and it has now happened twice by
ad hoc judgment call rather than a citable rule.

The Menu split surfaced two wrinkles the Customers/Loyalty split didn't hit
cleanly: every non-Overview Menu Tab is single-panel (a literal panel-count
reading of the Tab glossary would keep them all bundled), and some methods
(`topItemsByQuantity`, `salesMixTrend`) back no Menu Tab at all — only the
top-level Dashboard page and the Sales Domain Page consume them.

## Decision

1. A backend Query class is named after the Domain Page Tab it primarily
   backs (`App\Services\{Domain}\{Tab}Query`), one class per Tab once that
   Tab's query logic is substantial and self-contained enough to earn its own
   seam. This is judged by depth of logic, not panel count — a single-panel
   Tab with real domain rules (e.g. Menu Engineering's quadrant matrix, or
   Combos' Timeless-dim-joined-to-period-fact pattern) still earns a class.

2. A Tab whose query is trivial — no aggregation or business rule beyond what
   a sibling Tab's Query already computes — is served by that sibling's Query
   until it grows, per the existing Tab glossary wording. It is not
   force-split just to hit one-class-per-Tab.

3. Two Tabs sharing a helper and the same underlying shape (e.g. Menu's
   Category and Sub-Category, both a "breakdown by dimension X" query sharing
   a private helper) may share one class instead of being force-split, when
   neither Tab's own logic is substantial enough to earn a second seam alone.

4. A method is placed by what it computes, not by which controller or page
   currently calls it. Cross-page reuse of a Tab's Query class (e.g. the
   Sales Domain Page calling into Menu's Overview class for its sales-mix
   panel, or the top-level Dashboard page reusing the same class for its own
   menu snapshot) is expected and is not evidence the method belongs
   somewhere else.

5. Migration is one commit — flag day, matching ADR-014's own "PHP, Vue
   consumer, and formatter move together" convention — no dual-class
   transition period.

## Consequences

- Each Tab gets the same locality and direct-unit-testability the
  Customers/Loyalty split gave those Tabs: a bug or test for one Tab no
  longer requires reading (or re-running fixtures against) every other Tab's
  logic in the same file.
- The next time a Query class grows to cover multiple Tabs, this ADR is
  citable instead of re-derived — a candidate `improve-codebase-architecture`
  review or an implementer can point at rules 1–4 rather than re-litigating
  panel-count-vs-logic-depth or consumer-vs-computation placement from
  scratch.
- Any Query class currently sized for one Tab that later grows to cover a
  second Tab (candidates for this in the future: `SalesMetricsQuery`,
  `InventoryMetricsQuery`) should apply this same rule rather than being
  judged fresh.
