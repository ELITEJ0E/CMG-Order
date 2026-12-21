# Full suite: what is behind the decisions

One section per number in [`hitl.md`](./hitl.md), then what is deferred and what the plan has already settled. genie-backoffice was read at its commit `e6846b3` on 2026-11-27.

## 1. How a Business names its Tenant

- The consumer API takes the Tenant from a `Genie-Tenant-Id` header on every request, as the POS API does ([POS contract §2](../customer-data-platform/contracts/genie-pos-cdp.md#2-transport-and-conventions)), and checks that Tenant's CDP entitlement. The ID is the Tenant's Keycloak Organization's `tenant_id` (ADR-047).
- `businesses` has `owner_id`, `name`, `slug`, `status` and profile fields: nothing that names a Tenant. The Mini Program's URLs carry the Business's public ID.
- The Keycloak client `genie-mini-program` is one client for every Tenant, so the header is the only thing that says which Tenant a call is for. A wrong value on a Business would sign its customers up as another Tenant's Members: the column should be writable only by Genie's staff, not by the Business's owner.
- Option 2 is where this ends up: the hi-fi's sign-up with a plan, and the merge proposal's "a Business is a Tenant". It needs the Back Office to create Tenants in Keycloak, which waits on it signing in through Keycloak (ADR-047).
- Option 3 has no date: one staff identity follows the repo move, and both are in the backlog.

## 2. Which ID the Mini Program sends as the outlet

- The CDP keeps no list of outlets. `outlet_id` is an opaque string POS sends ("OUT-12" in the contract's examples), stable for the life of the outlet. A Member's Join Source, their Visits and a Voucher's daily cap per outlet all group by it.
- `stores.store_id` is a string, unique within a Business, apart from the row's own `id`. That is the shape of an ID given by another system, but nothing in the repo says whose. **Not checked:** what staff type there today.
- If the mini program sent a different ID from POS for the same outlet, the CDP would show one outlet as two. Names for outlet IDs are already an open item in the CDP ([README](../customer-data-platform/README.md), item 9).
- A Tenant with the Mini Program and no POS has no POS outlet ID. Under option 1 its `store_id` is then simply its own.

## 3. Whose points rules

- The Back Office keeps two settings per Business: `points_earn_rate` (points per 1 currency unit) and `points_earn_when_redeeming` (`PointsEarnRule`: `full`, `paid`, `none`). The Mini Program's checkout repeats the sum to show the points an order will earn. It keeps no balance and no ledger.
- The CDP's Loyalty Programme has the base rate, tiers and their multipliers, versions, where Members earn (`earn.channels`) and where points are spent as money off. It credits points itself when an `OrderCompleted` arrives, so a rule kept in the Back Office would change what the customer is shown, never what they get.
- **The CDP has one of the Back Office's three rules.** It earns on the amount collected, after everything ([POS contract §7](../customer-data-platform/contracts/genie-pos-cdp.md), "Points base", decided), which is `paid`. The Back Office's default is `full`, and `none` has no match either. Under option 1 a Business on `full` or `none` moves to `paid`; if a Tenant needs the others, that is a change to ask of the CDP, not a reason to keep two rule sets.
- The Mini Program should show the points to earn from what the CDP answers. The consumer API has no call that answers the programme's rate to the Mini Program Backend today; POS has `GET /loyalty/programme`. This is the first gap the contract is likely to need filled.

## 4. Who writes the genie-backoffice side

- Orders are a stub: `OrderController::store` validates and answers `pending`, and no migration creates an orders table. Step 3 cannot start until orders are stored, with a UUID the CDP can key on.
- Sign-in is small and isolated: one class, `ExternalCustomerAuthProvider`, behind an interface the mini-program team wrote for this purpose.
- **Where the calls are made from is theirs to choose, with one constraint:** `docs/ARCHITECTURE.md` has `apps/mini` reach data only through `apps/api`, but the sign-in seam is in `apps/mini`. The client secret for `genie-mini-program` and the Business-to-Tenant lookup should be in one app. `apps/api` is the natural one: it will also send the order events.

## 5. What a store's opening hour decides

Found on 2026-12-01 while reviewing architecture debt: the Dashboard and the CDP disagree on when the trading day starts. The user: "for opening hour, it is depends on backoffice store setting, and we need to standardize this."

Three ideas are mixed today, each set in several places:

| Idea | Dashboard | CDP | dbt |
|---|---|---|---|
| **Business date**: the day an order counts towards | MK: the till's `ORT_DATE` (`stg_eios_orders.sql`); Hungry House: the calendar date of `submitted_at` (`stg_eios_hh_orders.sql`) | Midnight in `Asia/Kuala_Lumpur`, hard-coded (`app/Customer/BusinessDay.php`) | Midnight in `business_timezone()` (`dbt/shared/macros/current_business_date.sql`) |
| **First hour** of the hourly charts | 06:00 (`resources/js/lib/hours.ts`, `DAY_START`) | 05:00 (`resources/js/hours.ts`, `DAY_START`) | — |
| **Day parts** | Breakfast from 06:00, Lunch 11, Tea 15, Dinner 18, "Late" from 22 (`DAYPARTS`) | Breakfast from 05:00, the same middle three, "Supper" from 22:00 to 05:00 (`DAY_PARTS`) | The CDP's, from 05:00 (`dbt/cdp/macros/cdp.sql`, `cdp_day_part`) |

The Back Office's setting is `store_service_hours` (genie-backoffice `apps/api`, migration `2026_10_09_190300`): per store, per service type (dine-in, takeaway…), per weekday with public holidays as an eighth, a `start_time`, an `end_time` and `closed`. Stores have no time zone, and nothing in the Back Office sets a day cutover.

- **Option 1** changes only presentation: the hour axis and day parts, in the apps and in `cdp_day_part`. Totals don't move; the CDP's warehouse rebuilds its day parts once.
- **Option 2** re-dates every order between midnight and the opening hour, in every daily mart of both products, and past days' totals change. A till with its own business date (MK's EIOS) would then disagree with the Dashboard unless the till's date wins anyway.
- A store open past midnight (closing at 02:00) is the case that separates them: under option 1 its 01:00 orders show after Dinner on the next calendar day's row; under option 2 they count towards the day before.

Whichever is chosen, the day parts' names and boundaries other than the first become one list (the Dashboard says "Late", the CDP "Supper").

## 6. Per outlet or per Tenant

- An outlet's service hours can differ by service type and weekday; option 1 takes the earliest `start_time` across all of them, so one outlet has one first hour.
- A chart of a whole Tenant spans outlets that open at different hours; starting at the earliest keeps every outlet's hours after the axis start, with empty hours before a late opener's first.
- The CDP keeps no outlet list (the ownership map's Outlet row, HITL 2). Under option 1 each product loads the outlets' hours from the Back Office in its own pipeline source, as ADR-019 has each product read only what it builds.
- Option 2 is simpler and needs no Back Office data, but a Tenant with a breakfast outlet and a late-night outlet then has one axis that fits neither.

## 7. Tenants without the Back Office

- MK (EIOS, MP API) and Hungry House (HH) have no Back Office stores, so they need a value that is not the Back Office's.
- The Tenant's record is its Keycloak Organization until the Back Office takes it over (ADR-047); a first hour and a time zone there reach both products the way the Tenant's other attributes (`tenant_name`, `entitlements`) do.
- The time zone is hard-coded in three places today: the CDP's `BusinessDay::TIMEZONE`, the Dashboard's `config('dashboard.business_timezone')`, and dbt's `business_timezone()` default. All Tenants are Malaysian today, so this is a debt, not a bug.
- Option 2 keeps it in the pipeline's Tenant files, which the Dashboard already reads (ADR-019, note) but the CDP does not.

## Deferred, not waiting on you

| What | Why it can wait | Settle before |
|---|---|---|
| Who owns the Menu: POS (the glossary) or the Back Office (the hi-fi) | ADR-029 gives the Mini Program Backend its own menu; the item IDs on its order events are its own | A Voucher limited to menu items is used in the mini program; the hi-fi Back Office's Menu screens |
| Vouchers and the reward shop in the Mini Program | Mobile app only in the contract | The product asks for them |
| The Back Office's staff signing in through Keycloak | The merge proposal's step 2; backlog | The repo move is taken up |
| The landing site's onboarding creating the Tenant in Keycloak | The same | The same |
| Where the Mini Program's privacy notice and consent ticks come from | Needed for sign-up; the Back Office has `business_policies` | Step 2 goes to production |

## Settled by the plan, for the record

- **The ownership map comes first, then sign-in, then orders.** Agreed with the user on 2026-11-27.
- **The repo move is in the backlog** (the user, 2026-11-27), with one staff identity and the hi-fi Back Office, which follow it. The two repos integrate over HTTP meanwhile.
- **The plans live here, in `docs/plans/full-suite/`;** the merge proposal is in `docs/backlog/backoffice/`.
- **Rows of the ownership map with an ADR as their basis are not reopened here.** A row marked "proposed" becomes an ADR once its decision is answered.
