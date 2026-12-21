# MR readiness: `feature/cdp` → `main`

Written 2026-10-29, when every slice in [`00-status.md`](./00-status.md) was ticked, for the PR that brought the CDP to `main`. `main` now has the work up to slice 9d (`dc50e4c`). **Updated 2026-11-04 for the next MR,** described first below. The decisions taken without the user are in [`decisions-for-review.md`](./decisions-for-review.md).

## This MR (2026-11-04)

25 commits after `dc50e4c`, touching 82 files. `feature/cdp` is not behind `main`.

| What | Commits |
|---|---|
| **Each CDP database keeps its tables in its own schema** (`cdp_app`, `cdp_customer`), not `public` (ADR-038). The warehouse load, the loader-role scripts and the staging README follow. | `c4de5a3`, `dad1b3f`, `77247f6`, `e2c028a` |
| **Slice 15: All Members and the Member profile, as the midfi** ([slice 15](./slices/15-members-catch-up.md), ADR-040). <br>• All Members runs live in the Customer API: KPI cards that filter, a filter and sort on each column, *Edit Columns*, an audited export, and Segment chips and filter through `SegmentMembers`. <br>• The profile shows KPI cards, grouped facts, every order with its running total, Top Items, Category Mix, the points reconciliation, Rewards Redeemed, the Member's Voucher copies and their messages. <br>• `member_rhythms` keeps each Member's Visits, Total Spent and first Visit. The Lifecycle Stage also lives in PHP (`StageRule`), tested against dbt's macro. | `1b12d0a`, `16fa882`, `a716446`, `3c51e98`, `1f54146`, `f9637ad`, `a6cf19d`, `c4ebe95`, `ad880bf`, docs |
| **All Transactions** counts no voided order and shows what each order kept (slice 12d). Its KPI card is now **Gross Sales**, with the average order over Orders. A Member's figure stays **Total Spent** (ADR-039; the glossary defines Orders, Net Orders, Gross Sales, Net Sales and Total Spent). | `a15e9aa`, `82a3ae9` |
| **`@genie/ui`:** a wide table scrolls in its own box rather than widening the page; a Panel's actions drop below its title when they do not fit (phones). The Dashboard uses both. | `9b1b921`, `cfdcc1e` |
| A Broadcast sends to the Segment as it is ready (open item 9, decided); `.gitignore` for Playwright's output and the CDP's reference folder | `27f878a`, `867962a` |

### How it was checked (2026-11-04, on the branch head)

| Check | Result |
|---|---|
| `apps/cdp`: `php artisan test` (serially: `--parallel` runs out of Postgres connections on this machine) | 822 pass, 2 skipped (the paused translation check; a check that runs only under `--parallel`) |
| `apps/cdp`: Pint, `types:check`, `lint:check`, build | Clean |
| `data-pipeline`: `uv run pytest` | 235 pass, with the same 5 old failures |
| `data-pipeline/dbt`: `dbt build --select tag:cdp` | PASS=151 |
| `backend-laravel` (uses `@genie/ui`): `types:check`, `lint:check`, build | Clean |
| `backend-laravel`: `pnpm test` | The same 2 old failures, in `periodPicker.test.ts` |
| `apps/tenant-portal`: `types:check`, `lint:check`, build | Clean |
| `@genie/ui`: lint and 24 tests; `@genie/i18n`: 4 tests | Pass |
| `fake_pos.py`, `fake_mini_program.py`, `fake_mobile_app.py` | Every step passes |
| Headless browser as Hungry House | All Members (a card as a filter, sort, *Edit Columns*, export), a profile and back with the view kept, All Transactions' Gross Sales; every CDP page's Panel headers at 1440 and 390 px, and the Dashboard's at both |
| All Members at 500,000 Members (a scratch Tenant, since deleted) | Cards 0.22–0.28 s; each page, sort, filter and search 0.12–0.23 s |

Not re-run, because this MR does not touch them: the Dashboard's and the portal's PHP suites, `genie-auth`, and `sso_smoke.py`.

### What staging needs for this MR

1. **The one deploy that moves the CDP out of schema `public`** (ADR-038). Follow *Once: the deploy that moves the CDP out of schema `public`* in [`infra/staging/README.md`](../../../../../infra/staging/README.md): back up both databases, stop `cdp`, both queues, `cdp-scheduler` and `sync`, deploy, check `cdp-migrate`'s log, then re-run the loader role.
2. **Migrations,** run by `cdp-migrate`, in `genie_cdp_customer`:
   - `2026_11_11_000000_add_totals_to_member_rhythms`, which fills each Member's Visits, Total Spent and first Visit from the stored orders;
   - `2026_11_11_000001_create_all_members_tables`: each Member's current consent per channel (`member_current_consents`, filled from the consent history and kept by a trigger), the sort indexes, and the export log (`member_list_exports`, which refuses changes).
   
   Nothing to run by hand after them.
3. **The Dashboard's image** carries the data pipeline, so the warehouse load picks up the new schemas once it is rebuilt with this commit.
4. **Staging must be redeployed before about 27 November in any case.** The version there may still prune POS events after 30 days, and `dfb66cd`, already on `main`, stops it. If staging is older than `dc50e4c`, *What staging needed for the first PR* below applies first.

## The first PR (up to `dc50e4c`, on `main`)

### The build

The Customer Data Platform (`apps/cdp`) is Genie's own app for a Tenant's customers, signed in through Keycloak (SaaS only). It keeps Members, their orders from POS, their loyalty points and their Vouchers. Staff build Segments of Members and reach them with Campaigns and Automations by SMS and Voucher. Each Campaign's ROI and the customer analytics are worked out in the warehouse. The Mini Program Backend and the Mobile App Backend sign Members in and serve their accounts through the consumer API.

| Slice | What it gave | On `main` before the first PR |
|---|---|---|
| 1, 2a, 2b, 3, 3b | Monorepo, Keycloak SSO and `genie/auth`, the Tenant Portal, the CDP's skeleton, the shared app shell | Yes |
| 4, 5, 5b | Members, POS's orders and the POS contract, the Customer API on its own database | Yes |
| 6 | Loyalty: the Points Ledger, earning, Tiers, expiry, Reservations | Yes |
| 8a, 8b, 8c | Segments on the warehouse's marts, the builder, membership history | Yes |
| 9 | SMS Broadcasting through iSMS, with consent and STOP | Yes |
| 13a, 13b | The Mini Program Backend owns its orders (ADR-029); Sign-in with a code and a Member Token (ADR-030); Points-to-cash in one call (ADR-031) | Yes |
| Staging | The CDP and Keycloak on the staging host | Yes |
| **14** | PDPA deletion as a soft delete | **This PR** |
| **7** | Vouchers: staff issue them to a Segment, and the mobile app uses them | **This PR** |
| **10** | Campaigns and Automations, with quiet hours and a frequency cap | **This PR** |
| **11** | Campaign ROI by direct attribution | **This PR** |
| **9b** | No opt-out line in SMS and no STOP; the opt-out page, opened from the mini program with the Member Token (ADR-033, contract v0.12) | **This PR** |
| **10b** | Broadcasts belong to Campaigns: many per Campaign, each reviewed before it is sent or scheduled; results per Broadcast | **This PR** |
| **12a, 12b, 12c** | Lifecycle and Recency; Loyalty analytics; Compare. The Dashboard's generic charts and KPI cards moved to `@genie/ui` | **This PR** |
| **13c** | The Member's own account in the consumer API (contract v0.8) | **This PR** |
| **13d** | The reward shop: a Voucher sold for points in the app (contract v0.9, ADR-032) | **This PR** |
| **13e** | Several copies of a Voucher in a Wallet, and Rewards by Tier (review-log group C without R8; contract v0.13) | **This PR** |
| **13f** | The CDP picks the copy a hold uses, and the Wallet lists each Voucher once (ADR-034; contract v0.14) | **This PR** |
| **13g** | Points offers: points for a complete profile, for Campaigns and Automations; the Offer Issue; results that fit each offer (contract v0.15) | **This PR** |
| **9d** | An opt-out link in every marketing SMS, each Member's own, and *Opt in again* on the opt-out page (ADR-037, contract v0.18) | **This PR** |
| **Follow-ups** | The warehouse load's lookback, what the end-to-end walk found, and the slices' open bugs (below) | **This PR** |

That PR had 21 commits and touched 369 files. Each slice is its own commit, and so is each group of fixes.

### The user's answers

The user went through [`decisions-for-review.md`](./decisions-for-review.md) on 2026-10-29. Each *Change* there says *Built* once it is.

**Built:**
- **Group A** (`5717f43`): the account is the mobile app's only (R1, R5); Visits are gone (R7); email consent needs no address (R4). Consumer contract v0.10, POS contract v0.6.
- **Group D** (`ac8da1f`): a deleted Member's late order is linked to them and earns nothing (R15). The Dashboard's staging image carries the data pipeline, with a `sync` worker and a `scheduler`, so staging builds the warehouse.
- **Group B** (R9): a `mobile_app` entitlement. Consumer contract v0.11.
- **Group F,** changed again by the user on 2026-10-30 (slice 9b, ADR-033): no opt-out line and no STOP; Members opt out on the CDP's opt-out page, which the mini program opens. Consumer contract v0.12.
- **Group C, without R8** (slice 13e): a Member may hold several unused copies of a Voucher (R12), and a Campaign or Automation gives a copy whatever the Member holds; several Rewards may sell one Voucher, each limited to Tiers (R14). Consumer contract v0.13.
- **Group E** (`a6403de`, slice 06b): a void or refund gives back what the order spent, as well as taking back what it earned: points in the refund's share, to the lots they came from with their dates, and the Voucher copy on a void or a full refund, whose Campaign then loses the credit. POS contract v0.7, consumer contract v0.16.
- **Group H** (`6968857`, slice 9c, ADR-035): push (K6) as a fourth marketing channel. The Mobile App Backend registers each phone's FCM or APNs token; Broadcasts and Automations go by SMS, push, or push with SMS for those push cannot reach; one Frequency Cap over both; tests go to Test Accounts. A weekly job sets phones not heard from for 60 days inactive. Consumer contract v0.17. The Firebase and APNs credentials wait on the Mobile App Backend's team: `PUSH_GATEWAYS=fake` until then.

**Not built yet.** The wrap-up stopped here. Each is a decided change for v1, so it must land before production, not before this PR:
- **Group C's free-item Voucher type (R8):** deferred to a slice of its own (slice 13e, D1). The item list waits on the backoffice's menu API, which does not exist yet, and POS must add the item and report its discount.
- **Group G:** *skipped by the user (2026-11-02).* No holdouts in v1; Campaigns report direct attribution only (ADR-020).

### Fixed after the slices

- **The warehouse load skipped rows** whose transaction committed after a later id was loaded (`09f38d9`). The CDP's never-updated tables now merge on `id` and re-read the last hour, as the updated tables do. A Member signed up by a late offline capture is no longer skipped either.
- **New Vouchers could not be saved,** nor Loyalty settings with a tier or redemption unit typed in (`66b7276`). Several staff pages also scrolled sideways at 390 px.
- **An SMS left *sending* by a dead worker** capped its Member for ever; `sms:fail-stuck` fails it after an hour (`dafe300`, R16).
- **An order reported for a Member deleted since** was lost; it is kept as a Walk-in's (`dafe300`, R15).
- **The Dashboard kept a Tenant's first name;** it now takes the portal's on each sign-in (`dafe300`).

### How it was checked

On 2026-10-29, after the last fix:

- **Every row of the baseline** in [`handoff.md`](./handoff.md) (*Record the baseline*) is unchanged or better:
  - CDP: 628 pass, 1 skipped.
  - data-pipeline: 228 pass, with the same 5 old failures.
  - `dbt build --select tag:cdp`: PASS=126.
  - Dashboard: 296 tests, with the same 4 old failures. Pint now flags 1 file, not 4.
  - genie-auth: 76 pass. Tenant Portal: 51 pass.
  - Every type and lint check is clean.
- **`fake_pos.py`, `fake_mini_program.py`, `fake_mobile_app.py` and `sso_smoke.py`** pass every step. The smoke ran against a second Dashboard in SSO mode on :8010.
- **The end-to-end walk as Hungry House** (Tenant 3) worked, recorded in the handoff:
  1. A Member signs up in the mini program.
  2. Their orders earn points.
  3. They enter *New Joiners*.
  4. Staff send a Campaign with a new Voucher.
  5. The app holds it, and POS reports the order that used it.
  6. Campaign 9's ROI and the Loyalty and Lifecycle pages show it.

### What staging needed for the first PR

Staging already runs the CDP and Keycloak ([`infra/staging/README.md`](../../../../../infra/staging/README.md)). After this PR is deployed there:

1. **Migrations,** run on every `up` by `cdp-migrate` (`composer run migrate`).
   - `genie_cdp`:
     - `2026_10_31_000000_create_campaign_tables`
     - `2026_11_01_000000_create_cost_settings`
     - `2026_11_02_000000_add_compare_figures_to_segment_runs`
     - `2026_11_03_000000_broadcasts_belong_to_campaigns` (slice 10b; forward only: take a backup of `genie_cdp` first)
     - `2026_11_04_000000_drop_the_sms_opt_out_line` (slice 9b; forward only: cuts "Reply STOP to opt out" from scheduled Broadcasts' text)
   - `genie_cdp_customer`:
     - `2026_10_28_000003_soft_delete_members`
     - `2026_10_28_000004_create_voucher_tables`
     - `2026_10_29_000000_create_messaging_rules`
     - `2026_10_29_000001_create_member_moments`
     - `2026_10_29_000002_voucher_issues_from_campaigns`
     - `2026_10_29_000003_add_sales_to_pos_orders`
     - `2026_10_29_000004_self_service_member_audits`
     - `2026_10_29_000005_create_rewards`
     - `2026_10_29_000006_add_claimed_at_to_sms_deliveries`

   The same script then syncs the Prebuilt Segments.
2. **Keycloak clients in realm `genie`:**
   - `cdp`: staff sign-in.
   - `cdp-admin`: the read-only Admin API account.
   - `genie-pos`, `genie-mini-program` and `genie-mobile-app`: service clients, each with an audience mapper adding `cdp-api`.

   A realm imported before slice 7 lacks `genie-mobile-app`: create it by hand, as the README says. Staff who send Campaigns need the `cdp` client role `marketer` or `admin`.
3. **Secrets:**
   - In `infra/staging/.env.staging`: `GENIE_MOBILE_APP_CLIENT_SECRET`, which deploys fail without, alongside the existing client secrets.
   - In `apps/cdp/.env.staging`: the existing `MEMBER_TOKEN_PRIVATE_KEY` and `APP_KEY`, kept as they are.
   - Send the Mobile App Backend team its secret privately.
4. **One-off commands** (`php artisan …` in the `cdp` container):
   - `rhythms:rebuild`: each Member's Rhythm from the orders already stored before slice 10. Automations' first-visit and lapse Moments read it.
   - Then turn on Hungry House's loyalty programme (Loyalty), if it is not on yet.
5. **The scheduler** (`cdp-scheduler`, `schedule:work`) picks up the new commands itself:
   - `broadcasts:dispatch` and `sms:release-held`, every minute;
   - `automations:run` and `sms:fail-stuck`, every 5 minutes;
   - `moments:record`, daily;
   - `rhythms:check`, hourly.
6. **The warehouse.** Segments, Campaigns to a Segment, ROI and the analytics read the `cdp` marts. The Dashboard's staging image now carries the data pipeline, and its `sync` and `scheduler` services build them (`ac8da1f`). Follow *The warehouse load* in [`infra/staging/README.md`](../../../../../infra/staging/README.md): create `cdp_loader`, write `data-pipeline/.dlt/secrets.staging.toml` before `up`, then run the load once by hand.

   `cdp_reader`'s grants are already in the README's step 4. Slice 10b loads two more `broadcasts` columns (`voucher_issue_id`, `updated_at`): re-run `cdp_loader`'s grants (`data-pipeline/cdp/sql/loader_role_cdp.sql`) before the first load after the deploy.
7. **The `mobile_app` entitlement** (R9). The staging realm gives it to Hungry House on import. On a Keycloak already imported, tick *Mobile App* on each Tenant with the app in the Tenant Portal, or the app's backend gets `403 mobile_app_not_entitled` and staff see no Vouchers.
8. **SMS** stays `SMS_GATEWAYS=fake` until there is an iSMS account (see *Known gaps*).
9. **The opt-out link** (slice 9d): run the migrations, which give every Member a code. `OPT_OUT_LINK_BASE` sets the link's address and so how much of an SMS staff get; left empty it is `APP_URL`, which on staging is a long `http://{host}:8082`. The `genie_cdp` migration lists any scheduled Broadcast or template that no longer fits; tell its Tenant before it is due, since it is refused rather than sent.

## Known gaps

**Needed before production, not before this PR:**
- **iSMS:** whitelist the IP, register the sender ID and report URL, confirm the `trx_id` mapping (`IsmsGateway`), and make one real send.
- **A short domain for the opt-out link** (slice 9d, D4): with `gnie.my`-length domains staff get about 119 characters; with the CDP's own address, about 100. Register one that serves the CDP's `/o`, and set `OPT_OUT_LINK_BASE`.
- **The privacy notice** should say that every marketing SMS carries an opt-out link. Its wording is the product and legal team's (ADR-023).
- **Production Keycloak:** high availability, TLS, a hostname and an email provider. Staging runs it in production mode over plain HTTP, and the Tenant Portal is not deployed there.
- **The production warehouse load.** Staging's is built (above).

**Deferred or later, by design:**
- **Translations:** paused. New strings since slice 12 have no Malay or Chinese, and `AppTest`'s catalogue check is skipped.
- **Members:** erasure and anonymisation, `MemberErased`, and a retention period (slice 14 is a soft delete).
- **Campaigns:**
  - recurring Campaigns;
  - Member fields in templates;
  - ROI for slice 7 and 9 sends;
  - points as a cost;
  - item-level food cost.
- **Analytics:** RFM, outlet filters, other periods, and Lifecycle in the Dashboard.
- **Segments:**
  - Lifecycle thresholds per Tenant;
  - the refresh time per Tenant;
  - names for POS's outlet, channel and order-type IDs (contract Q3).
- **POS:** linking a Walk-in's order to a Member later, and a staff page for failed POS events.
- **Identity:**
  - rechecking entitlements on token refresh;
  - custom roles per Tenant;
  - a language switcher in the portal.
- **Test tooling:**
  - a refund step in `fake_pos.py`;
  - a loyalty-enabled `MemberSeeder`.
- **Cleanup:**
  - the Hanken Grotesk link in the Dashboard's `app.blade.php`;
  - `LocaleId` and `LocaleCookie` duplicated;
  - the Dashboard's 2 `periodPicker` vitest failures;
  - Pint on the Dashboard's `tests/Pest.php`.
- **Pages that scroll sideways at 390 px** (seen 2026-11-04, not fixed): the CDP's `/lifecycle/recency` by 133 px, and every Dashboard page by 163 px.
- **Dev only:**
  - a portal reset reuses Tenant IDs;
  - every checkout shares the dev databases;
  - after a CDP database reset, `raw_cdp` must be dropped and loaded again (handoff, *Environment gotchas*).

**Waiting on other teams:**
- The POS contract is a draft: Q1, Q3, Q7 and loyalty item 9 are open, and Q2 is partly answered.
- That the app's orders reach POS through the Mini Program Backend (slice 7, D10) is assumed.

## Open product questions

[`decisions-for-review.md`](./decisions-for-review.md) has every decision made without the user (R1–R16, D6′), and the questions carried from earlier slices, including how the warehouse should run on staging. None is confirmed yet.
