---
name: Vue Overview Page
overview: Build the static Genie overview dashboard in Vue 3 from the reference HTML, using shadcn-vue for reusable UI primitives and tokenized theming so palette/component changes propagate across pages.
todos:
  - id: setup-shadcn-tailwind
    content: Set up Tailwind and shadcn-vue with Genie theme tokens.
    status: completed
  - id: create-static-data
    content: Create typed static overview data for metrics, charts, tables, and summaries.
    status: completed
  - id: build-layout
    content: Build app shell, sidebar, topbar, filters, and sticky/mobile interactions in Vue state.
    status: completed
  - id: build-dashboard-sections
    content: Extract dashboard cards, insights, charts, tables, customer, and campaign sections into components.
    status: completed
  - id: wire-routing-tests
    content: Wire App/router to OverviewView and update tests for the new dashboard.
    status: completed
  - id: verify
    content: Run type-check, lint, unit tests, and production build.
    status: completed
isProject: false
---

# Vue Overview Page Plan

## Decision
Use `shadcn-vue`, but not as component storage. shadcn copies editable UI primitives into the repo, usually under `src/components/ui`. App-owned dashboard components still live under `src/components/...`. Palette changes should be centralized in Tailwind/shadcn theme tokens and CSS variables.

## Current Shape
- Source reference: [dashboard-vue/src/Overview.html](dashboard-vue/src/Overview.html) and [references/Overview.html](references/Overview.html).
- Vue app entry exists: [dashboard-vue/src/main.ts](dashboard-vue/src/main.ts).
- Current [dashboard-vue/src/App.vue](dashboard-vue/src/App.vue) is still starter content.
- [dashboard-vue/src/router/index.ts](dashboard-vue/src/router/index.ts) has no routes.
- `chart.js` already exists; `chartjs-plugin-annotation` should be added if keeping chart annotations from the reference.

## Approach
1. Set up Tailwind + shadcn-vue in `dashboard-vue` using npm and the shadcn-vue CLI.
2. Define Genie theme tokens once: colors, radius, fonts, spacing aliases, and chart colors. Keep palette changes in one place.
3. Create static dashboard data in `src/data/overview.ts` with typed objects for metrics, insights, filters, channels, menu items, customers, campaigns, and chart series.
4. Replace the starter app with a routed overview page: `App.vue` renders `RouterView`, router maps `/` to `OverviewView.vue`.
5. Extract reference HTML into Vue components:
   - `src/components/layout/AppShell.vue`
   - `src/components/layout/AppSidebar.vue`
   - `src/components/layout/AppTopbar.vue`
   - `src/components/dashboard/FilterBar.vue`
   - `src/components/dashboard/DataHealthBanner.vue`
   - `src/components/dashboard/InsightStrip.vue`
   - `src/components/dashboard/MetricCard.vue`
   - `src/components/dashboard/SalesTrendChart.vue`
   - `src/components/dashboard/ChannelBreakdown.vue`
   - `src/components/dashboard/TopItemsTable.vue`
   - `src/components/dashboard/CustomerSummary.vue`
   - `src/components/dashboard/CampaignSummary.vue`
6. Use shadcn-vue primitives where they help shared UI: `Button`, `Card`, `DropdownMenu`, `Select`, `Sheet`, `Tooltip`, maybe `Badge`. Keep charts/tables/custom dashboard cards as app components.
7. Port sidebar collapse, mobile menu, brand switcher, sticky filter behavior to Vue state/computed classes instead of direct DOM scripts.
8. Render Chart.js charts with Vue lifecycle cleanup so charts do not leak when components unmount.
9. Update tests to assert dashboard landmarks and key metric text, not old iframe assumptions.
10. Run `npm run type-check`, `npm run lint`, `npm run test:unit`, and `npm run build`.

## Data Flow
```mermaid
flowchart LR
  overviewData[Static Overview Data] --> overviewView[OverviewView]
  overviewView --> appShell[AppShell]
  appShell --> layoutComponents[Sidebar And Topbar]
  overviewView --> dashboardComponents[Dashboard Components]
  dashboardComponents --> shadcnPrimitives[shadcn-vue UI Primitives]
  dashboardComponents --> chartJs[Chart.js Components]
  themeTokens[Theme Tokens] --> shadcnPrimitives
  themeTokens --> dashboardComponents
```

## Notes For Beginner Maintainability
- To change colors later: edit tokens, not every component.
- To change shared UI behavior: edit `src/components/ui/*` or wrapper components once.
- To change dashboard content: edit `src/data/overview.ts` first.
- Avoid copying the full static HTML into one huge Vue file; split by business meaning so future pages can reuse layout/cards/filters.