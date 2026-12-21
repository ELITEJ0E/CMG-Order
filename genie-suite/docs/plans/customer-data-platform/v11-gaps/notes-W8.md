# W8 notes (builder hand-off)

Re-read this and `slice-W8.md` after a compaction, before code.

## Design (decided)

- Links (CP-13): `WhoStep.vue` Build a segment, `OfferStep.vue` New Voucher carry `?from=campaign|automation&field=seg|voucher&tab=<id>`, a HoverTip "Opens the segment/voucher builder in a new tab. Your campaign (automation) stays open here." and `aria-label` "… (opens in a new tab)". The tab id comes from the builder's context (`handoff` in the shared message context).
- `resources/js/handoff.ts`: `handoffTab()`, `handoffFrom()`, `handoffHref()`, `sendHandoff()`, `useHandoff(fn)` (localStorage `cdp.handoff`, storage event + focus + visibilitychange, as `BFRAME.handoff`).
- Server (`app/Http/BuilderHandoff.php`): the builder posts `handoff: {from, field, tab}` with the save when its URL has them. `SegmentsController::store` / `VouchersController::store` then redirect to their own `create` route with that query plus `made=<id>`; `create` renders `Handoff/Done` when the query names an opener and a record the Tenant has (draft read live from the Voucher's status). First built with a session flash; moved to the address because another request (the live preview, a poll) landing between the save and its redirect would take the flash and the hand-off would be lost. A reload shows the done card again; `Done.vue` notes what it sent in sessionStorage (`cdp.handoff.sent`), so it sends once. The slice map said "the controller's redirect stays": not possible with Inertia (onSuccess runs after the Show page is drawn), so the redirect changes in the hand-off case only. The save uses `replace: true`, so Close Tab's `window.close()` works (history length 1).
- The tab id is kept for the tab's life (sessionStorage `cdp.handoff.tab`), not per page as v1.1's, so a Campaign saved as a draft while the other tab is open (a new page in the same tab) still gets the record. Invisible; no deviation row.
- `pages/Handoff/Done.vue`: the done card (CP-15, SG-7), sends the hand-off once on mount.
- Builders (CP-14): `useHandoff` in Campaign and Automation builders; picked record joins a local list (a Draft Voucher is not in `page.vouchers`), plan field set, toast "Segment X picked" / "Voucher X picked".
- Draft Voucher (Reopened K5): picking it is fine; `Offers::check` now says why a Voucher can't go out (`Voucher::notIssuableReason`): "That Voucher is a draft: activate it first." The done card adds a note for a Draft. Call recorded in deviations.md.

## Progress

- Built: `handoff.ts`, `builder.ts` `useHandoffPicks`, context `vouchers`/`segments`/`handoff` (consumers: OfferStep, WhoStep, both ReviewSteps, SideCards, PlanPreview, AutomationFlow), `pages/Handoff/Done.vue` (+ `.handoff-done` title wraps), Segment and Voucher Edit post the hand-off, `VoucherWallets::problem` behind `Offers::check` (the Campaigns test's ended message is now "That Voucher has ended.").
- Tests: Pest in SegmentsTest, VouchersV2Test, CampaignBuilderTest; UI `specs/journeys/handoff.spec.ts` (3 journeys).
- Deviations: two rows "call, W8" (the Draft note and check; Close Tab's fallback).

- Checks (2026-12-08): types, lint, Pint pass; Pest full suite 1648 passed, the two known `CheckDemoTenant` arch failures only; `pnpm test:ui` 567 passed (27 skipped), with `handoff.spec.ts` and `leave.spec.ts`.
