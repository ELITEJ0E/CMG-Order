# Slice 11 — Campaign ROI

**Outcome:**
- Each Campaign's page shows its results: the Vouchers used, the sales of the orders that used them, the gross profit on those sales, the discount and messaging cost, and the ROI (R1–R3, ADR-020).
- Each Automation gets a page with the same results by month, summed over its runs.
- Staff set their Tenant's food cost %, which the gross profit is estimated from until POS reports what each item costs.

*Status: approved 2026-10-29: D1–D3 decided with the user, D4–D12 as proposed (the user: "approved"); built 2026-10-29 (see Result).*

> **Changed by [slice 10b](10b-campaign-broadcasts.md) (2026-10-30), D12:** `cdp_campaign_orders` and `cdp_campaign_results` have a row per Campaign Broadcast (`broadcast_id`) and per Automation run; a Campaign's results are its Broadcasts' summed, and its page shows each Broadcast's sales and ROI. A Broadcast's Voucher Issue is found through `broadcasts.voucher_issue_id`, not the issue key.

## Decisions (with the user, 2026-10-29)

| # | Question | Decision |
|---|---|---|
| D1 | Where the food cost comes from | **An estimated food cost % per Tenant, set in the CDP.** R2 asks for gross profit from Genie food cost, but nothing holds it for a POS order yet. The CDP keeps no order lines (contract §4.2), the Dashboard's Ideal Food Cost book (ADR-015, ADR-016) is keyed by HH's item codes rather than POS's `item_id`s, and a CDP Tenant may not have the Dashboard (P1). The mart keeps the food cost per order, so item-level costs from POS can replace the estimate later without changing the page. |
| D2 | Campaigns and Automations with only an SMS | **Cost and delivery only.** With no Voucher there is nothing to attribute directly, and the page says so. It shows no audience activity after the send, since without a holdout (ADR-020, *Refinement*) that would read as the Campaign's effect. |
| D3 | Automations | **In this slice.** Their Vouchers are keyed `automation-run:ID`, so one mart covers both. |

## Decisions on the design (approved 2026-10-29)

| # | Question | Proposal |
|---|---|---|
| D4 | Which orders a Campaign is credited with (Direct Attribution) | **An order that used a Voucher copy the Campaign or Automation run issued:** its Voucher reservation was confirmed on that order, and the order isn't voided. <ul><li>**No window.** The Voucher's own dates bound it, and a use confirmed late (contract §8) still counts.</li><li>**An order uses one Voucher at most** (slice 7, D7), so it is credited to one Campaign at most.</li><li>**A Member who still held an older copy** was skipped (`already_held`); if they use that copy, the older Campaign gets the order.</li><li>**A voided order counts for nothing,** although its Voucher stays used (slice 7).</li><li>**Slice 7's issues to a Segment and slice 9's Broadcasts** came before Campaigns and get no results.</li></ul> |
| D5 | What the sales are | **The order's items after its discounts, before service charge and tax:** `totals.gross − promotion_discount − voucher_discount`. That's the base gross profit is measured on (as ADR-016's `gross_sales`). `collected` includes service charge and tax, so it isn't used. The CDP keeps `gross`, `promotion_discount` and `voucher_discount` on each POS Order from now on, and fills them in for the orders it holds from their stored `OrderCompleted`. **A refund takes its `refund_total` off the sales,** which may slightly understate them, since a refund may include service charge and tax. |
| D6 | How the food cost is estimated | **The food cost % × the order's `gross`, before any discount.** A discount changes what the customer pays, not what the dishes cost, so taking the % of discounted sales would understate the cost of every Voucher order. A refund doesn't reduce it: the food was made. <ul><li>**One % per Tenant, applied to every order, past and future.** It's an estimate, so a better one should restate every Campaign rather than leave old ones on the old guess. The page names the % it used.</li><li>**No default.** Until it's set, gross profit and ROI read *Set your food cost %* with a link.</li><li>A change shows once the next nightly refresh runs (D9).</li></ul> |
| D7 | Messaging cost | **Each Delivery a gateway took: its parts × its rate** (slice 9, B6). Skipped ones (`no_consent`, `capped`) cost nothing; test sends aren't any Campaign's. Summed in fractions of a sen, rounded to the sen at the end. |
| D8 | ROI | <ul><li>**Gross profit** = sales − food cost.</li><li>**Cost** = the Voucher discount given + the messaging cost.</li><li>**ROI** = (gross profit − messaging cost) ÷ cost. The discount isn't subtracted again, as the sales are already net of it.</li><li>No cost (no Voucher used and no SMS sent) shows no ROI.</li><li>The page repeats ADR-020: this is what Voucher users spent, not what the Campaign caused.</li></ul> *Widened by [slice 13g](./13g-points-offers.md) (D18, D19): a profile offer shows its completions and their cost, not an ROI.* |
| D9 | Where it's worked out, and how fresh | **In dbt, as of the last Closed Day,** like every other mart (`02-architecture.md` §6). The results panel says *As of 28 Oct*. A Campaign sent today shows its results from tomorrow. The live counts the Campaign page already shows (Audience Snapshot, Wallet copies, Deliveries) stay live from the Customer API. The money comes from one place, the mart, so the page never computes ROI itself. |
| D10 | Who sees results | **Everyone with `cdp.view` sees Campaign and Automation pages, read-only.** Scheduling, editing, cancelling, the food cost % and Messaging settings still need `campaigns.manage`. The Analyst role has only `cdp.view`, and results are what it is for. |
| D11 | Where the mart reader lives | **`App\Segments\Warehouse` moves to `App\Warehouse`,** since Campaigns now read it too. It gains `CampaignResults`, scoped to the current Tenant like `MemberFacts`. `tests/Arch` keeps `WarehouseDatabase` inside it. |
| D12 | What the marts expose | **No personal data.** The orders mart has Member IDs, as `cdp_member_daily` does, and the pages show only totals. |

## Pieces

| Piece | What |
|---|---|
| Sales on POS Orders (Customer API) | `pos_orders` gains `gross`, `promotion_discount` and `voucher_discount` (sen, `0` when the event omits a discount). `ApplyPosEvent` stores them with `collected`. The migration fills them in from each order's latest stored `OrderCompleted` (D5). |
| Food cost % (`genie_cdp`) | `cost_settings`: `tenant_id` (unique), `food_cost_percent` (`numeric(5,2)`, 0–100), `updated_by`, timestamps. Set on a **Results settings** page linked from Campaigns, next to Messaging settings (`campaigns.manage`). |
| `updated_at` where dlt needs it | `sms_deliveries` gains `updated_at`, set on every change, so `raw_cdp` can merge it. |
| `raw_cdp` (dlt, `cdp/source.py`, the loader roles) | From the Customer API: `pos_orders`' three new columns; `voucher_issues` (`id`, `tenant_id`, `voucher_id`, `source`, `issue_key`, `issued_at`; append); `member_vouchers` (`id`, `tenant_id`, `voucher_issue_id`, `member_id`, `issued_at`; merge on `id`, cursor `issued_at`, as these columns never change); `reservations` of either kind (`id`, `tenant_id`, `kind`, `member_voucher_id`, `pos_order_id`, `discount`, `status`, `confirmed_at`, `updated_at`; merge); `sms_messages` (`id`, `tenant_id`, `broadcast_id`; append); `sms_deliveries` (`id`, `tenant_id`, `sms_message_id`, `status`, `parts`, `rate`, `updated_at`; merge; no `sent_to`). From the CDP: `campaigns` (`id`, `tenant_id`, `status`, `send_at`, `recipients`, `updated_at`; merge), `broadcasts` (`id`, `tenant_id`, `campaign_id`, `automation_run_id`; append), `automation_runs` (`id`, `tenant_id`, `automation_id`, `created_at`; append), `cost_settings` (merge). Each column granted in `loader_role.sql` or `loader_role_cdp.sql`. |
| dbt (`models/cdp`, `tag:cdp`) | <ul><li>Staging for each new table.</li><li>`int_cdp_outreach`: one row per Campaign and per Automation run, with its Voucher Issue (by `issue_key`) and its Broadcast.</li><li>**`cdp_campaign_orders`** (contract): one row per attributed order up to the as-of date: `tenant_id`, `campaign_id` or `automation_id` and `automation_run_id`, `member_id`, `pos_order_id`, `business_date`, `gross`, `voucher_discount`, `sales` (after refunds), `food_cost`.</li><li>**`cdp_campaign_results`** (contract): one row per Campaign and per Automation run: the ids, `sent_on`, `vouchers_issued`, `vouchers_used`, `orders`, `sales`, `voucher_discount`, `food_cost`, `gross_profit`, `messaging_cost`, `food_cost_percent` (null when unset, and then `food_cost` and `gross_profit` are null too).</li><li>Unit tests for D4–D8; a test that `sales` and `food_cost` sum to the results.</li></ul> |
| `App\Warehouse` (D11) | The move, and `CampaignResults`: `forCampaign(id)`, `forCampaigns(ids)` for the list, and `forAutomationByMonth(id)`, all as of `FactsAsOf`. ROI is computed from the row by one value class, `CampaignReturn`, so the list and the pages agree. |
| Staff UI | <ul><li>**Campaign page:** a *Results* panel: Vouchers used of issued, orders, sales, food cost (with the %), gross profit, the discount, messaging cost, ROI, *As of*, and the ADR-020 note. With no Voucher: messaging cost only, and *An SMS without a Voucher has no attributed sales* (D2).</li><li>**Campaigns list:** sales and ROI columns for sent Campaigns.</li><li>**Automation page** (new, `automations/Show`): the trigger and content, then results by month; the cards link to it.</li><li>**Results settings:** the food cost %, with what it's used for.</li><li>Read-only views for `cdp.view` (D10).</li><li>All in English, Malay and Chinese.</li></ul> |

## Refinements found while designing

- **`02-architecture.md` §6** has ROI join `raw_cdp` to a `raw_genie_pos` for gross profit. That source doesn't exist yet. Until it does, the CDP's own POS Orders and the Tenant's food cost % stand in (D1, D5, D6). When POS publishes item costs, `food_cost` in `cdp_campaign_orders` changes source and nothing above it does.
- **The order's `voucher_discount` is the cost,** not the reservation's `discount`. They agree by the contract (the CDP gave the discount, the app put it on the bill), but the bill is what was charged.
- **Holdout groups stay dropped** (ADR-020, *Refinement*). Nothing here records one.

## Docs

- `01-product.md`: R2 (the food cost %, D1, D6), R3 (D9's freshness).
- `02-architecture.md` §6 (see *Refinements*).
- ADR-020: a second *Refinement* for D1, D4 and D8.
- ADR-003, *The CDP's step*: the new `raw_cdp` tables.
- `apps/cdp/CONTEXT.md`: *Direct Attribution* (D4), new *Campaign Results*, *Food Cost %*, *Attributed Sales*.
- `contracts/genie-pos-cdp.md` §4.2 step 1: the slim record now holds the order's gross and discounts.
- `data-pipeline/README.md`, `04-slices.md` row 11, `handoff.md`.

## Verification

- **Pest:**
  - `ApplyPosEvent` stores `gross` and the discounts; the backfill migration fills them from stored events;
  - `cost_settings` validation and permission; results pages read-only for `cdp.view`, editable for `campaigns.manage`;
  - `CampaignResults` scoped to the current Tenant; `CampaignReturn` with no cost, no food cost %, and a loss;
  - the Campaign page with a Voucher, with only an SMS, and before the first refresh; the Automation page by month.
- **dbt unit tests:** an order credited through its Voucher copy; a voided order; a refund; an older copy credited to the older Campaign; Deliveries skipped cost nothing; no food cost % gives null gross profit; Automation runs grouped.
- **Arch:** `WarehouseDatabase` only in `App\Warehouse`.
- **pytest:** the new `raw_cdp` tables and columns, and no personal column (`sent_to`).
- **End to end (Tenant 3):** set the food cost % to 32; send a Campaign with a Voucher and an SMS to the "joined lately" Segment; `fake_mobile_app.py` reports an app order using the copy; `uv run python -m sync.cdp` with `cdp_as_of_date` today; the Campaign page shows one order, its sales, gross profit, the RM5 discount, the SMS cost and the ROI.

## Not in this slice

- Item-level food cost from POS (D1).
- Holdout groups and exposure attribution (ADR-020, *Refinement*).
- Audience activity for SMS-only outreach (D2).
- Results for slice 7's issues to a Segment and slice 9's Broadcasts (D4).
- Points earned on attributed orders as a cost.
- Charts (slice 12 moves them to `@genie/ui`).

## Result (2026-10-29)

Built as designed, with these differences:

- **`App\Campaigns\CampaignResult`** is the design's `CampaignReturn`. It is one value class for a mart row or a sum of rows: `roi()`, `cost()`, and `toArray()`, which rounds the messaging cost to the sen only where it is shown (D7). `App\Campaigns\Http\Results` wraps `CampaignResults` for the pages. When the warehouse cannot be read, it reports the error, and the page opens and says so.
- **`cdp_campaign_orders` has no Member ID.** It has the Campaign or Automation run, the order, its business date, gross, discount, sales and food cost. Nothing in it changes when a Member is deleted later, so D12 needs no filter there. The Member join stays in staging.
- **`raw_cdp` loads fewer tables and columns than *Pieces* listed:**
  - **`campaigns` is not loaded.** A Campaign is named by `voucher_issues.issue_key` and `broadcasts.campaign_id`, which never change. The mart keys results by Campaign ID, and the CDP names them.
  - **`reservations` are Vouchers' only** (`kind = 'voucher'`), without `confirmed_at`.
  - **`sms_messages`** are Broadcasts' only.
  - **`sms_deliveries`** are Members' only (no test sends), with `member_id` and without `sent_to`.
  - **`broadcasts`** add `sent_at`, so an SMS-only send has a date.
  - **`member_vouchers` merge** with `issued_at` as the cursor.
- **Staging models.**
  - **`stg_cdp__voucher_issues`** parses `issue_key` into `campaign_id` and `automation_run_id`.
  - **SMS cost reads refs,** not raw tables. `int_cdp_sms_costs` reads `stg_cdp__sms_messages` and `stg_cdp__sms_deliveries` rather than `cdp_optional_source` directly, because dbt unit tests can only fixture `ref()` and `source()`.
  - **`int_cdp_outreach`** joins a Voucher Issue and a Broadcast for the same Campaign or run. Its `sent_on` is the earlier of the two, in the business timezone.
- **Every `raw_cdp` column loads as nullable** (`_nullable_columns` in `cdp/source.py`). dlt copied the CDP's `NOT NULL` onto `raw_cdp`, and adding `pos_orders.gross` then failed the load on the rows already there.
- **The backfill has a fallback.** `pos_events` are deleted 30 days after processing. An order with no stored completion gets `gross = collected + the confirmed Voucher discount` and no promotions. The migration also sets `updated_at` on every order, so the merge reloads them.
- **`sms_deliveries.updated_at` is kept by a trigger** (`touch_updated_at()`), since Deliveries change in bulk. The function is `create or replace` because `migrate:fresh` drops tables but not functions; the test suite found this.
- **Pages:**
  - The *Results* panel is on the Campaign page; Sales and ROI columns, with the as-of date, are on the list.
  - `GET /automations/{id}` is the new read-only Automation page, with its results by month. The edit form moved to `/automations/{id}/edit`.
  - *Results settings* is at `/results-settings`, next to *Messaging settings*.
  - The Campaign page's *View the Voucher* link shows only with `vouchers.manage`.
  - The nav shows Campaigns and Automations to everyone with `cdp.view`.

Checked:
- **The CDP's suite:** 541 pass, serially (532 before, plus 9). Pint, `types:check` and `lint:check` are clean.
- **dbt** `build --select tag:cdp`: PASS=93 (54 before), including 5 unit tests and the data test `assert_cdp_campaign_results_sum_their_orders`.
- **The `data-pipeline` pytest:** 226 pass, the same 5 failures (224 before, plus 2).
- **End to end on Hungry House:**
  - The food cost % was set to 32.
  - Campaign 8 sent a new RM5 Voucher and "Weekend noodles" to "Browser check: joined lately": 7 copies, and all 7 SMS were capped (Campaign 7 had messaged them today).
  - The fake mobile app's `use()` step had POS report an app order using one copy: RM21.90 gross, RM5 off.
  - `sync.cdp` ran, then the build as of 2026-10-29.
- **In the browser (Playwright), signed in as the owner:**
  - Campaign 8's page showed 1 order of 7 copies, sales RM16.90, food cost RM7.01 (32%), gross profit RM9.89, the RM5.00 discount, RM0.00 messaging cost and ROI 198%. The list showed RM16.90 and 198%.
  - The "Welcome" Automation's page showed October's RM0.16 of SMS and the SMS-only note.
  - Results settings showed 32.00 and refused 100.
- **Signed in as the analyst:** the Campaigns list had no *New Campaign* or *Results settings*, and `/results-settings` answered 403.
