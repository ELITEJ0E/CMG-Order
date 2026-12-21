# ADR-048: Shared UI lives in @genie/ui; an app keeps its own version only where its design differs

**Status:** Accepted. The user decided it on 2026-12-01 ("publish components to genie-ui, but allow CDP to come up with its own version of components if the design has discrepancy").

**Date:** 2026-12-01

**Supersedes:** decision 2 of the CDP's hi-fi UI plan ([`hifi-ui-plan.md`](../plans/customer-data-platform/hifi-ui-plan.md), 2026-11-19: "The Dashboard is not changed to share UI with the CDP. The CDP builds its own hi-fi components"), and that plan's defaults "Tokens live in the CDP" and "Components live in the CDP".

## Context

[ADR-019](019-cdp-and-dashboard-separate-apps.md) split the Dashboard and the CDP into two apps and said their shared UI moves to `packages/ui` (`@genie/ui`). When the CDP was rebuilt to its hi-fi prototype, the plan went the other way so the Dashboard would not change: the CDP copied the Dashboard's hi-fi tokens into its own `hifi.css`, held in step by `DesignTokensTest`, and copied or rewrote the components it needed.

By 2026-12-01 the CDP held about twenty such copies (`TrendChart`, `FilterPill`, `SegmentedSwitch`, `KpiCard`, `Panel`, `TipLabel`, `EditColumns`, `CompareToggles`, its own shell, and others), and PHP and TypeScript helpers beside them (`hours.ts`, `trend.ts`, `TrendPoints`, `BusinessDay`). Some had already drifted in behaviour, not only in look: the CDP's trading day starts at 05:00 and the Dashboard's at 06:00, so the same hour can fall on different rows. `@genie/ui` still held the midfi components, some unused (`KpiCard`). The design system is one, so its components should be one too.

## Decision

1. **A component more than one app draws lives in `@genie/ui`, and each app imports it.** The Dashboard's hi-fi components are the starting point: each moves into `@genie/ui` and replaces the midfi component it supersedes. A component only one app draws (a Voucher editor, Ask Beely's panel) stays in that app.
2. **An app keeps its own version only where its prototype differs from the design system** in a way the shared component can't take. In this order:
   1. a prop, slot or variant on the shared component;
   2. a wrapper in the app around the shared component;
   3. the app's own component, as a last resort.
   Either of the last two is listed in the app's deviations file (the Dashboard's [`deviations.md`](../plans/dashboard/deviations.md), the CDP's [`deviations.md`](../plans/customer-data-platform/deviations.md)) with the prototype screen that needs it and what differs. A copy not listed there is a bug, to be replaced by the shared component.
3. **The design system's tokens live in `@genie/ui`'s theme.** Each app's `hifi.css` keeps only what that app adds. `DesignTokensTest`'s copy check goes, since there is nothing left to keep in step.
4. **A helper that encodes a rule both apps show lives beside the shared components**, not in each app: the trading day's hours, a trend's picks, a change's sign and colour. A rule's value that still waits on a decision (the trading day's start: [full-suite HITL 5 to 7](../plans/full-suite/hitl.md)) moves once and changes in one place.

## Considered options

| Option | Why not |
|---|---|
| Each app builds its own components (the rule this replaces) | It kept the Dashboard unchanged, but it doubled every component both apps draw, and the copies drift in behaviour as well as look. |
| Every component shared, no app versions | The CDP's prototype differs from the design system in places on purpose (`provisional.md`); forcing those into the shared component would either bend the design system or drop the CDP's design. |

## Consequences

- **The Dashboard changes.** Its shared components move into `@genie/ui` and its imports change. The move is done on its own branch, one component at a time, each one ending green: first the copies that already behave differently (`TrendChart` and `trend.ts`, `hours.ts`), then the shell (`CdpShell` and `CdpRail` onto `@genie/ui`'s app shell), then the rest as each is next touched.
- **A change to a shared component can change both apps.** A change under `packages/ui` runs both apps' UI tests (the CDP's `pnpm test:ui`, the Dashboard's), and reviewing it means looking at both.
- **The midfi components in `@genie/ui` go** as their hi-fi replacements arrive; the shared midfi ones still on CDP pages not yet rebuilt (`TrendLineChart`, `StackedHistogram`) go with those pages.
- The comments that say "copied (the CDP builds its own components)" are removed with their copies.
