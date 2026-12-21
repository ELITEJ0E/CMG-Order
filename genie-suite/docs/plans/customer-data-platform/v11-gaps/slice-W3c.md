# Slice W3c: the top bar's Export (slice map)

Plan: [plan.md](./plan.md), row W3c. Inventory: [topbar.md](./topbar.md) row TB-8 (and TB-9 for phone). Prototype: `shell.js:1197`, `3730-3762` (`wireExport`).

## Reuse first: lift the Dashboard's export into shared packages

The Dashboard's Export is complete; the CDP's should be the same code.

- **Client:** `apps/dashboard/resources/js/components/layout/ExportPopover.vue` (147), `composables/usePageExport.ts` (79), `composables/useWorkbookExport.ts` (222), `lib/page-capture.ts` (440), `lib/export-frame.ts` (203), `lib/image-pdf.ts`, `lib/pdf-pages.ts`.
  - PDF is the page's `[data-page-export-root]` captured with `@zumer/snapdom` and cut across A4 pages.
  - Excel is what each `data-export-card` registers, one sheet per card.
  - Move the app-neutral parts to `@genie/ui`. App specifics stay in each app: filters, default-view URL, title.
- **Server:** `WorkbookExportController`, the `WorkbookExport` model and its status, `WorkbookPayload`, and the `BuildWorkbook` job on the `exports` queue.
  - Look for a shared home. Otherwise the CDP gets its own controller, model, migration and job that write the same payload shape with the same library (check the Dashboard's `composer.json`).
  - The migration means stopping for the coordinator before it runs on the dev DB.

## CDP specifics

- **Pages:** Export shows on a page of figures or a list (the prototype shows it on every page; follow `offersExport` in the Dashboard: only where a page registers something to export).
- **Default View:** "Last 28 days, no filters", which is the page's bare path.
- **Cards:** mark the CDP's cards (`KpiCard`, `MeasureTrendCard`, `MeasureBreakdownCard`, `ListTable`) as export cards.
- **Permission:** the Dashboard uses `auth.can.export`; the CDP has no export permission. Call: anyone signed in. Record it in notes.

## Tests

- Dashboard: its export tests and UI must still pass after the lift.
- CDP: Pest for the workbook export (user-owned, queued); UI for the popover and a PDF download on one figure page and one list page.
