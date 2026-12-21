# Full suite: decisions for you

*Only decisions waiting on you, each at most 80 words (AGENTS.md, "Asking the user for a decision"). What is behind them is in [`hitl-details.md`](./hitl-details.md). Last updated 2026-12-03.*

## 1. How a Business names its Tenant

- **Decision:** how does the Mini Program Backend know which Tenant a Business is?
- **Options:**
  1. A `tenant_id` on `businesses`, set by hand for each Tenant on the CDP.
  2. Onboarding creates the Tenant in Keycloak (the Back Office's job, ADR-047) and stores its ID.
  3. Wait for one staff identity (backlog).
- **Recommendation:** 1, since it unblocks sign-in now and 2 replaces it later without changing the column.
- **If you don't answer:** step 2 doesn't start.
- **Details:** [HITL 1](./hitl-details.md#1-how-a-business-names-its-tenant)

## 2. Which ID the Mini Program sends as the outlet

- **Decision:** what does the Mini Program Backend send the CDP as `outlet_id`?
- **Options:**
  1. The store's `store_id`, which staff set to POS's outlet ID.
  2. A new `pos_outlet_id` on the store, beside `store_id`.
- **Recommendation:** 1, if `store_id` is already meant to be POS's ID; one ID per outlet keeps a Member's outlets the same across POS and the mini program.
- **If you don't answer:** I ask the mini-program team what `store_id` holds today.
- **Details:** [HITL 2](./hitl-details.md#2-which-id-the-mini-program-sends-as-the-outlet)

## 3. Whose points rules

- **Decision:** which earning rules apply to a mini program order?
- **Options:**
  1. The CDP's Loyalty Programme only; the Back Office's Rewards settings are removed.
  2. The CDP's for its Tenants; the Back Office's stay for Tenants without the CDP.
- **Recommendation:** 1, since without the CDP there are no Members to hold points (ADR-018).
- **If you don't answer:** the Back Office's settings stay, and are ignored for the CDP's Tenants.
- **Details:** [HITL 3](./hitl-details.md#3-whose-points-rules)

## 4. Who writes the genie-backoffice side

- **Decision:** who builds steps 2 to 4 in genie-backoffice?
- **Options:**
  1. The mini-program team, against the contract; I answer questions and fix the CDP's side.
  2. I do, as MRs to their repo for them to review.
  3. They build orders; I build the CDP calls.
- **Recommendation:** 3, since orders are theirs (ADR-029) and the CDP calls sit behind a seam they already cut.
- **If you don't answer:** I prepare step 2 as a write-up for them, and change nothing in their repo.
- **Details:** [HITL 4](./hitl-details.md#4-who-writes-the-genie-backoffice-side)

## 5. What a store's opening hour decides

- **Decision:** does a store's opening hour (the Back Office's service hours) decide only how hours are shown, or also which date a late order counts towards?
- **Options:**
  1. Only the hourly charts' first hour and the day parts.
  2. The business date as well.
- **Recommendation:** 1, since a till's own business date already records its day close, and moving the date cutover changes every daily figure.
- **If you don't answer:** business dates stay as they are.
- **Details:** [HITL 5](./hitl-details.md#5-what-a-stores-opening-hour-decides)

## 6. Per outlet or per Tenant

- **Decision:** at what level is the trading day's first hour set, and which does a chart of several outlets use?
- **Options:**
  1. Per outlet: its earliest opening across service types and weekdays; a chart starts at the earliest of its outlets.
  2. One per Tenant.
- **Recommendation:** 1, since it follows the Back Office's own data.
- **If you don't answer:** both apps take one first hour, 06:00.
- **Details:** [HITL 6](./hitl-details.md#6-per-outlet-or-per-tenant)

## 7. Tenants without the Back Office

- **Decision:** where do Tenants not on the Back Office (MK, Hungry House) get their first hour and time zone?
- **Options:**
  1. A Tenant default on its Keycloak Organization (ADR-047), which store hours override per outlet.
  2. A value in each Tenant's pipeline file.
- **Recommendation:** 1, since the time zone belongs to the Tenant, replacing three hard-coded `Asia/Kuala_Lumpur`.
- **If you don't answer:** 06:00 and `Asia/Kuala_Lumpur`.
- **Details:** [HITL 7](./hitl-details.md#7-tenants-without-the-back-office)
