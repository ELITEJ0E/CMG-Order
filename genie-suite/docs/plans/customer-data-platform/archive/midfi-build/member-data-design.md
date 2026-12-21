# Member data design: where All Members reads member data from

**Status:** **Decided: option C** (the user, 2026-11-03). All Members runs in the Customer API on its live state (section 11, *Decision*). Earlier the same day these notes recommended E, then D+; both are kept below as the options considered.

**Date:** 2026-11-03. Merges the research notes and the follow-up from the published page's chat. Every claim the follow-up added was re-checked against its source or the code on 2026-11-03.

**Published page:** [List or Lookup](https://claude.ai/artifact/DDdsMS5C2hsVMzX7g86Fp5), source `.claude/artifacts/ecosystem/members-list-or-lookup.html` (local only): the deep dive on D or E. The earlier Member Data Design page was deleted on 2026-11-03; this file keeps its findings.

**How to read it.** Each claim backed by a source carries a link. Lines starting **Inference:** are reasoning, not something a source says.

## Terms

| Term | What it is | Where | Source of truth? |
|---|---|---|---|
| **Member record** | Operational member data. Written only by the Customer API; checkout and sends act on it. Every field and the full history. | `genie_cdp_customer` | Yes |
| **Member read model** | Option E's narrow, read-only projection of the Member record, so staff can list, sort and search. Never used for sends; rebuildable at any time; hard-deleted with the Member. Table `member_read_model`. | `genie_cdp` | No, derived |
| **Member facts** | What Genie worked out: Lifecycle Stage, Visits, spend, tier, points. Table `member_facts`, copied from `cdp_member_profile`. | `genie_analytics` → `genie_cdp` | No, computed |
| **All Members** | The staff screen that lists every Member, as the midfi titles it. | Staff app | — |

Earlier drafts and slice 15 used "roster" for both the screen and the read model, and `roster_members` for the table. "Roster" appears in the midfi only in code comments; its page is titled "All Members". Those names are replaced.

## The question

All Members has to filter, sort and page over three kinds of data at once:

- **personal fields:** name, phone and email, in `genie_cdp_customer` (the Customer API);
- **computed facts:** Lifecycle Stage, Visits, spend, tier and points, in the warehouse's `cdp_member_profile`;
- **Segment Memberships,** in `genie_cdp`.

Postgres runs a query in one database only. So one of the three has to be copied next to the others, or the screen gives something up. Slice 15 currently says option D: copy the facts into `genie_cdp` each night and read names per page.

## Genie today (from the repo)

| | `genie_cdp_customer` | `genie_cdp` | `genie_analytics` (warehouse) |
|---|---|---|---|
| What | The Customer API: Members, Consent, POS Orders, points, tiers, Member Moments, SMS Deliveries | The staff app: Segments, `segment_memberships`, Campaigns, Broadcasts, Automations | dbt marts, schema `cdp`, rebuilt nightly |
| Personal data | Yes: name, phone, email, birthday, gender, notes | None about Members | None, apart from the birthday in `raw_cdp`; the marts carry the birth month only (ADR-022) |
| Who writes | Only the Customer API (ADR-025, decision 3) | The staff app | dbt |
| On the checkout path | Yes | No | No |

Points from the repo that matter here:

- **The boundary is already an API composition.** Segments find Member IDs in the warehouse and read names by ID through `MemberDirectory::summaries()` (`apps/cdp/app/Customer/Members/MemberDirectory.php`).
- **Broadcasting never sees a phone number.** It hands Member IDs to the Customer API, which reads each phone and checks Consent when the job runs (ADR-028, decisions 1 and 2).
- **The audience is fixed at send from last night's Segment.** The Audience Snapshot is "captured when it starts sending from its Segment version as of the last Closed Day, and never changed" (`apps/cdp/CONTEXT.md`). Membership is not recalculated at send; consent is, per message.
- **The tier and points are the Customer API's.** `MemberPoints` holds `tier`, `tier_reached_on` and `tier_review_on`. `PointsLedger` asks `MemberTiers::tierOf()` for the tier when an order earns and stores it on `pos_orders.tier`. `MemberTiers::moveUp()` moves a Member up on the order that crosses a threshold, and `ReviewTiers` runs the daily review. The multipliers are in `ProgrammeVersion` (`multiplier_bp`). `cdp_member_profile.tier` is a nightly copy, through `int_cdp_member_loyalty`.
- **Member Moments are minutes-fresh already.** The Customer API records `joined`, `first_visit`, `birthday` and `lapsed` (`app/Customer/Moments/MomentKind.php`); `Rhythms` recomputes a Member's rhythm "in the transaction that changed" their order. `automations:run` acts on new Moments every 5 minutes (slice 10).
- **The Customer API already has an outbox.** Its queue lives in its own database "so a job is stored in the same transaction as the rows it works on" (`apps/cdp/config/queue.php`, the `customer` connection). **Inference:** a job dispatched inside a Customer API transaction is a transactional outbox row in all but name.
- **The loop back is closed.** The pipeline loads `sms_deliveries`, `broadcasts`, `automation_runs`, `offer_issues`, `voucher_uses` and `pos_orders`; `cdp_campaign_orders` and `cdp_campaign_results` attribute orders to Campaigns.
- **Deletion is a soft delete.** `members.deleted_at`, with Eloquent's `SoftDeletes`. The warehouse drops deleted Members from every mart on the next build (slice 14, D6 and D8).
- **The scale to design for:** slice 15's check is a scratch Tenant of 500,000 Members, with each All Members page under half a second.

## 1. What a CDP is for

The CDP Institute defines a CDP as "software that creates and maintains a persistent, unified customer record that is accessible to other systems. The CDP assumes primary responsibility for defining and maintaining customer identity and customer record structure", and as "the system responsible for customer context, consistency, and downstream usability across analytics, engagement, and operational systems" ([CDP Institute: What is a CDP](https://www.cdpinstitute.org/learning-center/what-is-a-cdp/)).

**Inference:** the definition is about accuracy and reuse, not speed. For Genie the purpose is accurate Member data, which leads to better Segments, more efficient marketing and, later, suggested actions.

## 2. System of record and profile store in the leading CDPs

### Twilio Segment (Unify, Engage)

- **The profile holds traits, identifiers and events.** A profile is made of `external_ids`, `traits` and `events`, and can be enriched with computed traits, SQL traits and predictions ([Unify overview](https://www.twilio.com/docs/segment/unify.md)).
- **The profile store holds personal data.** Profiles Sync's raw table `profile_traits_updates` "Tracks changes to user profile traits (like names or emails)"; the materialized views `user_identifiers` and `user_traits` hold each profile's current identifiers and traits ([Profiles Sync tables](https://www.twilio.com/docs/segment/unify/profiles-sync/tables)).
- **Profiles Sync copies identity-resolved profiles into the customer's warehouse, hourly:** "Profiles Sync runs on an hourly schedule." Selective Sync can leave tables or columns out ([Profiles Sync setup](https://www.twilio.com/docs/segment/unify/profiles-sync/profiles-sync-setup)).
- **Computed traits are stored on the profile** "as a trait" ([Computed traits](https://www.twilio.com/docs/segment/unify/traits/computed-traits)).
- **Audience membership is a trait on the profile too.** It can be read from the Profile API's `/traits` endpoint and is sent to destinations "either as a boolean user-property or a user-list" ([Audiences](https://www.twilio.com/docs/segment/engage/audiences)).
- **Linked Audiences run in the warehouse:** "Segment runs the audience conditions on your data warehouse and sends events downstream," on a manual, interval or day-and-time schedule ([Linked Audiences](https://www.twilio.com/docs/segment/engage/audiences/linked-audiences)). The Data Graph "acts as a semantic layer" over warehouse tables ([Data Graph](https://www.twilio.com/docs/segment/unify/data-graph)).
- **Consent is stored on the profile** and is "the source of truth of an end user's consent preference" in Engage; missing categories count as `false` ([Consent in Unify](https://www.twilio.com/docs/segment/privacy/consent-management/consent-in-unify)).

### Adobe Real-Time CDP (Real-Time Customer Profile)

- **The profile store is a separate copy.** Profile "maintains its own data in the Profile data store", which "is separate from catalog data in the data lake". It runs on Azure Cosmos DB; the data lake on Azure Data Lake storage ([Profile overview](https://experienceleague.adobe.com/en/docs/experience-platform/profile/home)).
- **Profiles are merged from fragments.** Fragments, each with a primary identity, are "merged together in order to create a single profile", and a merge policy decides which values win. Identity Service builds the identity graph that links them (same page).
- **The profile carries personal data and audience membership.** Its Details tab shows email, phone, gender, date of birth, identities and audience memberships ([Profile UI guide](https://experienceleague.adobe.com/en/docs/experience-platform/profile/ui/user-guide)).
- **A privacy delete fans out to each application on its own:** requests "are processed asynchronously across Experience Cloud applications", and each "can take anywhere from minutes to weeks" ([Privacy Service](https://experienceleague.adobe.com/en/docs/experience-platform/privacy/home)).

### mParticle

- **The profile holds identities, attributes and audiences.** The Profile API returns device, user and partner identities, user attributes (calculated ones included), audience memberships, and `is_opted_out` ([Profile API](https://docs.mparticle.com/developers/apis/profile-api/)).
- **Lookup is by ID:** by the mParticle ID, or by an immutable identity (`customer_id` or `other`). The default rate limit is 15 requests a second (same page).

### Braze

- **The user profile holds contact identifiers.** Staff find a user by external ID, Braze ID, email, phone, push token or alias. The Engagement tab lists "Segments this user is included in", and viewing event properties needs the *View PII* permission ([User profiles](https://www.braze.com/docs/user_guide/engagement_tools/segments/user_profiles)).

### Microsoft Dynamics 365 Customer Insights – Data

- **The unified *Customer* table is derived from the sources.** "Profiles are generated dynamically based on source data. To modify generated profiles, you must modify the source" ([View customer profiles](https://learn.microsoft.com/en-us/dynamics365/customer-insights/data/customer-profiles)).
- **Staff search runs on a separate search index:** "Search uses Azure cognitive search (ACS)", over string columns that an admin chooses ([Search and filter index](https://learn.microsoft.com/en-us/dynamics365/customer-insights/data/search-filter-index)).

### Salesforce Data Cloud

- **Unified profiles come from identity resolution:** "When identity resolution runs a ruleset, it creates unified profiles that can be used for segmentation and in activations" ([Trailhead: Create Unified Individual Records](https://trailhead.salesforce.com/content/learn/modules/data-and-identity-in-salesforce-cdp/create-unified-individual-records)). The Help and developer pages were not reachable (see *Not verified*).

### Warehouse-native ("composable"): Hightouch, RudderStack Profiles

- **The warehouse is the profile store.** Hightouch's Customer Studio builds audiences "from your warehouse data" and "reevaluates audiences as your warehouse data changes" ([Customer Studio](https://hightouch.com/docs/customer-studio/overview)). RudderStack Profiles "generates warehouse-native SQL that handles identity resolution, incremental computation, and feature aggregation" ([Profiles overview](https://www.rudderstack.com/docs/profiles/overview/)).
- **Even here, sync state is a copy.** Hightouch's Lightning engine keeps previously synced data in a `hightouch_planner` schema in the customer's warehouse; changelog history "isn't cleared automatically" ([Lightning sync engine](https://hightouch.com/docs/syncs/lightning-sync-engine)).

### What this adds up to

| Product | Where identity and contact data live | Computed traits and audience membership | Personal data in the profile store? |
|---|---|---|---|
| Segment | Unify profile (identifiers, traits) | On the same profile, as traits | Yes; Profiles Sync copies names and emails to the warehouse hourly |
| Adobe RT-CDP | Profile store, separate from the data lake | On the profile | Yes: email, phone, birth date |
| mParticle | User profile (identities) | On the profile | Yes |
| Braze | User profile | Segments shown on the profile | Yes (email, phone); viewing PII is a permission |
| Dynamics 365 CI | Unified *Customer* table, derived | Measures and segments on it | Yes, plus a search index over chosen columns |
| Hightouch, RudderStack | The customer's warehouse | Warehouse tables | Yes, and sync state keeps a further copy |

**Inference:** none of the products reached keeps the profile store free of contact data. Each is itself a second copy of the systems of record, kept current by streaming or scheduled loads, with its own deletion path. Genie's warehouse is the exception: by ADR-018 and ADR-022 it holds facts without contact data. So it plays the part of a facts store, not a profile store, and the composable pattern doesn't apply as it stands.

## 3. How staff find customers in these products

| Product | Browse every profile? | Find one | Audience or segment view |
|---|---|---|---|
| Adobe RT-CDP | **No.** Browse shows "a sample of up to 20 profiles" | By identity namespace and value: "a single profile matching the value is returned" | The profile's Audience membership tab |
| Segment | Not documented in the pages reached | Profile explorer; the Profile API looks up by `id_type:value` and is "server-side only" | Preview shows "the total number of profiles that match your criteria and a sample list"; CSV of all members |
| Braze | **No** | Search by external ID, Braze ID, email, phone, push token or alias | Size estimated "by sampling only a portion of your segment" unless staff ask for exact numbers ([Measure segment size](https://www.braze.com/docs/user_guide/audience/segments/measuring_segment_size)) |
| Oracle Unity | Search results only | First name, last name, phone, email or zip code; masked attributes show as `*****` to all but admins ([Profile explorer](https://docs.oracle.com/en/cloud/saas/cx-unity/cx-unity-user/Help/Data/Profile_Explorer/Data_ProfileExplorerUsing.htm)) | — |
| Dynamics 365 CI | **Yes.** Tiles with pagination, search, filter and *Sort by* | String columns an admin picks; "The best searches use a unique term such as CustomerID" | *Save filters as segment* |
| Hightouch | — | — | "preview the customers who match" before saving |
| mParticle | Not verified | Profile API by MPID or immutable ID | — |

- **Lookup by identifier, plus audience counts and samples, is the norm.**
- **The one product with a sortable, filterable list over all profiles builds it on a search index.** In Dynamics 365 an admin chooses and indexes the fields; Microsoft advises indexing "Low cardinality" fields with "Short descriptive values".
- **Inference:** a list with a filter and sort on every column, over every Member with personal data, is closer to a CRM list view than a CDP feature. That does not make the midfi's All Members wrong at a few hundred thousand Members per Tenant, but no vendor sets a standard for it to follow.

## 4. Freshness: real time, batch, and where the exact checks happen

### Every product runs at more than one speed

| Product | Real time | Batch |
|---|---|---|
| Adobe | "Edge segmentation is the ability to evaluate segments in Experience Platform instantaneously"; streaming segmentation "updates your audiences in response to user activity" | "Batch audiences are automatically evaluated every 24 hours" ([Segmentation](https://experienceleague.adobe.com/en/docs/experience-platform/segmentation/home)) |
| Segment | "Computed traits that use session windows are always created as real-time computations"; audiences are real-time by default, funnel audiences batch only | Sliding-window traits "are created as batch-based computations and do not receive real-time updates"; "It is not possible to edit a trait to convert it from real-time to batch, or vice-versa" ([Computed traits](https://www.twilio.com/docs/segment/unify/traits/computed-traits)). Linked Audiences run on a schedule. |
| Braze | "Braze updates the user's segment membership as data is sent back to our servers and processed, typically instantaneously" | "exact statistics results are cached for 24 hours"; estimates for 15 minutes ([Measure segment size](https://www.braze.com/docs/user_guide/audience/segments/measuring_segment_size)) |
| Hightouch | Not documented | Scheduled syncs, diffed against the last run in the warehouse |

**Inference:** "Real-Time CDP" is Adobe's product name, not part of what a CDP is. Even Adobe evaluates batch audiences daily, and the warehouse-native products are mostly batch.

### Where consent and audiences are made exact

| Product | Audience at send | Consent and suppression |
|---|---|---|
| Segment | — | Stored on the profile; missing consent counts as `false`. Destinations don't enforce it unless the mapping sends it. |
| Adobe | — | **At activation:** profiles that fail consent "will be excluded", and the platform "proactively removes profiles from batch and streaming destinations as consent status changes". Needs Healthcare Shield or Privacy & Security Shield ([Automatic enforcement](https://experienceleague.adobe.com/en/docs/experience-platform/data-governance/enforcement/auto-enforcement)). |
| Braze | **Recalculated:** "The exact segment membership will always be calculated before a segment is affected by a message sent" | **At send:** counts fall short when "Users fail channel reachability checks at send time" ([Managing email subscriptions](https://www.braze.com/docs/user_guide/message_building_by_channel/email/managing_user_subscriptions)) |
| Genie | **Fixed at send from last night:** the Audience Snapshot is taken from the Segment version as of the last Closed Day and never changed | **Per message,** in the Customer API's delivery job, with quiet hours and the frequency cap (ADR-028) |

**Inference:** Genie is stricter than Segment on consent and matches Braze there. On membership it is a day behind Braze, by design: Segments are evaluated nightly over warehouse facts. Neither matters to All Members, which only displays consent and Segments; nothing sends from it.

### How the vendors balance freshness and performance

- **Separate stores for separate jobs.** Adobe's profile store is "separate from catalog data in the data lake". Analytics doesn't run on the store that serves lookups, and lookups don't run on the systems of record.
- **Compute ahead, check at the action.** Braze caches counts for a day but recalculates membership and reachability before a send. Stale is fine for planning and display; what must be exact is checked when acting.
- **Real time only where a use case needs it.** Segment fixes each trait as real-time or batch.

## 5. Read models across services: primary sources

### Transactional outbox

- "first store the message in the database as part of the transaction that updates the business entities." Messages are sent "if and only if the database transaction commits", and in order ([microservices.io: Transactional outbox](https://microservices.io/patterns/data/transactional-outbox.html)).
- **Its catch:** "The Message relay might publish a message more than once", so "a message consumer must be idempotent" (same page).
- **Debezium's outbox router** reads an insert-only outbox table through change data capture ([Outbox event router](https://debezium.io/documentation/reference/stable/transformations/outbox-event-router.html)), as a Kafka Connect connector over logical decoding and a replication slot ([Debezium PostgreSQL connector](https://debezium.io/documentation/reference/stable/connectors/postgresql.html)).
- **What a replication slot costs:** slots "will prevent removal of required resources even when there is no connection using them", and "In extreme cases this could cause the database to shut down to prevent transaction ID wraparound" ([PostgreSQL 18: Logical decoding concepts](https://www.postgresql.org/docs/current/logicaldecoding-explanation.html)).
- **Inference:** Genie needs neither Kafka nor Debezium. A job written on the `customer` queue inside the Customer API's transaction is the outbox, and the queue worker is its relay. Laravel's database queue retries failed jobs, so the consumer must be idempotent.

### CQRS read models and API composition

- **A view database** is "a read-only ‘replica’ that is designed specifically to support that query", kept current "by subscribing to" the owning services' events. Drawbacks: "Increased complexity", "Potential code duplication", "Replication lag/eventually consistent views" ([microservices.io: CQRS](https://microservices.io/patterns/data/cqrs.html)).
- **Fowler:** "for most systems CQRS adds risky complexity", and it "should only be used on specific portions of a system" ([Martin Fowler: CQRS](https://martinfowler.com/bliki/CQRS.html)).
- **API composition** invokes "the services that own the data" and "performs an in-memory join of the results"; "Some queries would result in inefficient, in-memory joins of large datasets" ([microservices.io: API composition](https://microservices.io/patterns/data/api-composition.html)).
- **Inference:** option D is API composition for the personal fields and a read model for the facts; its 5,000-ID search cap is the in-memory-join drawback in practice. Option E is a CQRS view on one portion of the system, the scope Fowler allows.

### Querying across Postgres databases

- "It is not possible to access more than one database per connection." Foreign data wrappers "allow for objects within one database to act as proxies for objects in other database or clusters" ([PostgreSQL 18: Databases overview](https://www.postgresql.org/docs/current/manage-ag-overview.html)).
- `postgres_fdw` sends `WHERE` clauses only with built-in `IMMUTABLE` operators and functions; "a join between foreign tables on the same foreign server" is sent whole, and the page describes no pushdown for a join between a local and a foreign table. ORDER BY and LIMIT were pushed "in more cases" from PostgreSQL 12 ([postgres_fdw](https://www.postgresql.org/docs/current/postgres-fdw.html), [release notes 12](https://www.postgresql.org/docs/release/12.0/)).
- `dblink`'s documentation points to `postgres_fdw` ([dblink](https://www.postgresql.org/docs/current/dblink.html)).
- **Inference:** sorting local `member_facts` by a name in a foreign `members` table, then taking 25 rows, needs every candidate's name across the wire, on every page.
- **Substring search in one database is solved.** `pg_trgm` GIN and GiST indexes "support index searches for LIKE and ILIKE", not left-anchored ([pg_trgm](https://www.postgresql.org/docs/current/pgtrgm.html)). The Customer API's `members` already has trigram indexes on name, email and phone (`database/migrations/customer/2026_10_21_000000_create_member_tables.php`, slice 4).

### Search engines as a read model

- **Meilisearch:** `maxTotalHits` defaults to 1000; sortable and filterable attributes must be declared ([Meilisearch settings](https://www.meilisearch.com/docs/reference/api/settings#pagination)).
- **OpenSearch:** rejects `from + size` past `index.max_result_window`, default `10000`; Point in Time with `search_after` is preferred ([OpenSearch: Paginate results](https://docs.opensearch.org/latest/search-plugins/searching-data/paginate/)).

## 6. Malaysia's PDPA

From the official English reprint of Act 709 "As at 15 September 2026" ([pdp.gov.my](https://www.pdp.gov.my/en/akta/personal-data-protection-act-2010-reprint/), [PDF](https://www.pdp.gov.my/wp-content/uploads/2026/10/Akta-709-cetakan-semula-2026-BI.pdf)). Act A1727 (the 2024 amendment) came into operation on 1 January 2025 (s. 7, 11, 13, 14), 1 April 2025 (s. 2, 3, 4, 5, 8, 10, 12) and 1 June 2025 (s. 6, 9).

| Provision | What it says |
|---|---|
| s. 4, "processing" | "collecting, recording, holding or storing the personal data or carrying out any operation or set of operations on the personal data", including "retrieval, consultation or use" and "alignment, combination" |
| s. 4, "data processor" | "any person, other than an employee of the data controller, who processes the personal data solely on behalf of the data controller, and does not process the personal data for any of his own purposes" |
| s. 5(1a), 5(2) | A data processor "shall comply with the Security Principle"; breach is an offence (up to RM1,000,000, three years, or both) |
| s. 6(3) | Processing for "a lawful purpose directly related to an activity of the data controller", "necessary for or directly related to that purpose", and "adequate but not excessive in relation to that purpose" |
| s. 9(1) Security | "take practical steps to protect the personal data from any loss, misuse, modification, unauthorized or accidental access or disclosure, alteration or destruction", having regard to "(b) the place or location where the personal data is stored" and "(d) … personnel having access" |
| s. 10 Retention | "shall not be kept longer than is necessary"; s. 10(2): "all personal data is destroyed or permanently deleted if it is no longer required" |
| s. 11 Integrity | "accurate, complete, not misleading and kept up-to-date" |
| s. 12a, 12b | Data protection officers; breach notification "as soon as practicable" |
| s. 35(1) | A justified correction "not later than twenty-one days" from the request |
| s. 43 | A data subject may require the controller "to cease or not to begin processing his personal data for purposes of direct marketing" |

**What the law says about a second copy inside the same system:**

- **Nothing specific.** No provision on internal copies, replicas, caches or read models.
- **Inference, from the general principles:** a copy is "processing"; it is another "place or location" to secure (s. 9(1)(b)); deletion must reach it (s. 10(2)); it must follow corrections within 21 days (s. 11, s. 35); and it must be "adequate but not excessive" (s. 6(3)(c)), so copy only the fields All Members sorts and filters on.
- **Inference: Genie is probably a data processor** for each Tenant, so directly bound by the Security Principle (s. 5(1a)) and the DPO duty (s. 12a). A legal question this file does not settle.
- The Act does not forbid a second copy or require registration of one.

## 7. Options for All Members

Fields it needs: name, phone and email (sort and search); birthday and gender (shown, not filtered); join date, Join Source, joined outlet and current Consent; the facts; Segment Memberships.

### D: facts copied nightly into `genie_cdp`, personal fields per page (slice 15 today)

- **How:** `member_facts` in `genie_cdp`, copied from `cdp_member_profile` after each refresh, joined with `segment_memberships`; `MemberDirectory` reads the 25 page rows' personal fields.
- **Gives up:** sort on name, email, phone, birthday and gender; a personal-field search becomes up to ~5,000 IDs from the Customer API, then a `whereIn`, so some searches can't complete; Members who joined since the refresh are missing ("N joined since …").
- **Keeps:** one copy of personal data. Every fact and Segment filter is exact as of the refresh.
- **Load on the Customer API:** a 25-row primary-key read per page and a trigram query per personal-field search. **Inference:** light, but staff load on the checkout database, and an HTTP call each once the Customer API is its own app.
- **Cost:** a nightly copy job with a rebuild path; an ADR for the warehouse → staff app flow.
- **Closest vendor:** Adobe and Braze (lookup by identifier).

### E: a member read model in `genie_cdp`, fed by the Customer API's outbox (recommended)

- **How:** the Customer API dispatches a job on its own queue, in the same transaction, whenever a Member is created or changed, has Consent recorded, or is deleted. A worker upserts a `member_read_model` row in `genie_cdp`: Tenant, Member ID, name, phone, email, join date, Join Source, joined outlet, current Consent. All Members joins it with `member_facts` and `segment_memberships` in one query.
- **Gives:** sort on every column; search without a cap (`pg_trgm` in `genie_cdp`); today's sign-ups at once, with empty facts until the refresh.
- **Freshness:** seconds for the personal fields and Consent; facts and Segments nightly, as in D. "Live" is about the screen only: nothing that sends or earns reads the read model, so it does not make Segments or Broadcast audiences real time.
- **PII and deletion:** a second copy of name, phone and email, on the same encrypted Postgres, behind the same Tenant scoping and `members.view_personal` (ADR-022's controls). The row is hard-deleted when the source is soft-deleted.
- **Load on the Customer API:** one small job per change; birthday and gender still read for the page's 25 rows.
- **Cost:** an event contract, a worker, a rebuild command and a nightly reconciliation. No new infrastructure.
- **ADRs:** narrows ADR-025's reason against a copy and ADR-028's "never sees a phone number" for this one screen, plus D's warehouse → staff app flow.
- **Closest vendor:** every profile store above, and the CQRS view, scoped to one screen.

### A: facts and memberships copied into `genie_cdp_customer` (rejected)

- **How:** All Members runs in the Customer API's database, where the personal data and Consent are live.
- **Its real strength:** one copy of name, phone and email with full sorting.
- **Why it stays rejected:**
  - Every All Members page, sort and search would run on the database checkout depends on.
  - Sorting by facts or Segments means copying `member_facts` and `segment_memberships` into it: hundreds of thousands of rows per Tenant written nightly on the checkout primary, and staff-app and warehouse data in the store only the Customer API owns (ADR-025). A later extraction of the Customer API would carry staff tables with it.
  - **A hot standby does not fix it.** A standby could take the reads, but it is read-only, so the nightly writes still land on the primary, and the ownership problem stays. ADR-025 says nothing about replicas.
- **Inference:** something is copied either way. A copies non-personal data into the checkout database; E copies a few personal fields out of it.

### F: `postgres_fdw` from `genie_cdp` (rejected)

- A sort or filter on a remote name joined to local facts is a local–remote join `postgres_fdw` does not push down; sort by name with LIMIT 25 pulls names for the Tenant's whole base, on the checkout database, per page.
- It breaks ADR-025, decision 3, word for word ("never with a query across the two databases"), and CDP_HANDOFF's own rule against cross-engine joins at query time. No vendor reached works this way.

### G: a search index (OpenSearch, Meilisearch, Typesense) (later)

- Each Member one document with personal fields, facts and Segment IDs; fuzzy search and declared sorts.
- Pagination caps by default (1,000 and 10,000) need care for deep pages; it needs E's feed anyway; a third copy of personal data in a system with its own backups and access model; a new system in every deployment.
- **Inference:** worth it when Tenants reach millions of Members or need typo-tolerant, multilingual name search. Dynamics 365 works this way.

### Side by side

| | D | E | A | F | G |
|---|---|---|---|---|---|
| Sort by name, email, phone | No | Yes | Yes | Slow | Yes |
| Search a personal field | Capped (~5,000 IDs) | No cap | No cap | No cap, slow | Fuzzy |
| Members joined today | Next day | At once | At once | At once | At once |
| Consent on screen | As of the refresh | Live | Live | Live | Live (E's feed) |
| Facts and Segments | As of the refresh | As of the refresh | As of the refresh | As of the refresh | As of the refresh |
| Copies of name, phone, email | 1 | 2 | 1 | 1, read across | 2–3 |
| Deletion must reach | Source, facts row, warehouse | + the read model | + copied facts | Source, warehouse | + the index |
| Staff load on the checkout DB | Every page and search | None, small writes only | All of it | Heavy | None, small writes only |
| New infrastructure | None | None | None | Extension + role | A search engine |
| ADRs touched | New flow (warehouse → app) | That flow + narrow ADR-025's copy point and ADR-028's phone rule | Against ADR-025's direction | Breaks ADR-025 decision 3 | As E, plus a new system |
| Closest vendor | Adobe, Braze (lookup) | Segment, Adobe, Braze (profile store) | — | — | Dynamics 365 |
| Verdict | Fine if lookup is enough | Recommended | Rejected | Rejected | Later |

### The two new tables

| | `member_read_model` (E only) | `member_facts` (D and E) |
|---|---|---|
| Holds | Who the Member is: name, phone, email, join date, Join Source, joined outlet, current consent | What Genie worked out: Lifecycle Stage, Visits, spend, tier, points |
| Comes from | The Member record in `genie_cdp_customer` | `cdp_member_profile` in `genie_analytics` |
| Kept current by | A job in the same transaction as each Member change; the worker re-reads the Member and upserts | A copy after each nightly refresh (reverse ELT) |
| Freshness | Live | As of the last refresh, labelled "Facts as of …" |
| Personal data | Yes, under PDPA s. 9 and s. 10(2) | None |
| Deletion | Hard-deleted with the Member | Removed by the delete action (slice 14) |
| Used for sends or earning | Never | Never |

**What is acted on is never read from either.** Earning reads the tier from `MemberPoints` inside the Customer API's transaction; redeeming reads the balance there; sends read phone and consent there (ADR-028). A copy a day behind can show an old value, but no points or messages come out wrong. Example: a Member who reaches Gold at lunch earns at Gold on their next order; All Members (D6: facts and tier as of the refresh) shows Silver until tonight, and the profile, read live, shows Gold.

## 8. Three speeds for Genie

| Speed | What | Where it lives | Genie today |
|---|---|---|---|
| **Exact, at the action** | Consent, phone, quiet hours, frequency cap; tier and balance when earning and redeeming | `genie_cdp_customer`, read by the Customer API | Done (ADR-028; the loyalty slices) |
| **Minutes** | Member Moments: joined, first visit, birthday, lapsed | Recorded by the Customer API as they happen; `automations:run` every 5 minutes | Done (slice 10) |
| **Nightly, maybe hourly** | Facts, Segments, later identity links, scores and suggestions | `genie_analytics`, then into `genie_cdp` | Nightly dbt; `member_facts` would be the first copy into `genie_cdp` |

- **Don't build streaming segmentation.** Most loyalty Segments (tier, lapsed visitors, birthday month) barely change within a day, and the exact checks already happen at the action.
- **New minutes-level triggers are new Moment kinds** (an order completed, points about to expire), recorded in the Customer API's transaction, not a stream.
- **Speed up the warehouse only when a use case asks:** run dbt every few hours before adding infrastructure.
- **Label freshness everywhere,** as All Members plans with "Facts as of …".
- **One idea, one rule, at every speed.** Lapsing is worked out at two speeds, and already shares one rule: `Rhythm` mirrors dbt's `cdp_lifecycle_stage` (the Usual Gap held between 7 and 45 days, Lapsing past 2× it), and `MomentsTest` checks it "as dbt has it". The one difference is deliberate and documented: with one day visited, the Lifecycle Stage uses a stand-in gap of 14 days, but "the lapsed trigger needs a gap of the Member's own" (`Rhythm.php`). Any new idea computed at two speeds needs the same: one rule, and a test that the two agree.
- **Inference:** this model is a reading of the vendor docs, checked against ADR-025, ADR-028 and the code on 2026-11-03; it is not a vendor standard.

## 9. The data loop

The Customer API's database holds what a Member or POS did and said. The warehouse holds what Genie worked out. Results from the warehouse go to `genie_cdp`, never into `genie_cdp_customer`.

1. The Customer API and POS record what happened.
2. A nightly load brings it into the warehouse (`raw_cdp`).
3. dbt computes facts (later: identity links, scores, suggested actions).
4. Segments are evaluated over the warehouse's facts and their memberships kept in `genie_cdp`; `member_facts` would copy the facts there for All Members.
5. Broadcasts and Automations send through the Customer API, which checks consent per message.
6. Deliveries, offers and orders flow back to the warehouse, and `cdp_campaign_orders` and `cdp_campaign_results` measure which Campaigns paid off. Already built.

Rules for what comes later:

- **Anything checkout acts on stays the Customer API's.** The tier is the example: worked out in the Customer API on the order that crosses a threshold, copied by the warehouse. A warehouse result checkout ever needs, such as a score that unlocks a POS offer, reaches the Customer API through its own interface, never as a database write.
- **Identity resolution: link, don't merge.** If it comes, the warehouse maps Member IDs to a resolved profile ID and that mapping is copied to `genie_cdp`; Segments and facts can work on the profile while both Member records stay as they are. Safe for fuzzy matches and easy to undo; Segment and Adobe keep source records unmerged the same way.
- **True merges are a request.** When two Members really are one (staff-confirmed, or an exact phone match), the staff app asks the Customer API to merge, and the Customer API decides how consent, points and orders combine. No merge exists today.
- **Suggested actions** are computed from warehouse facts, shown in `genie_cdp` for staff to approve, and sent through the normal path, so they can't skip the consent check.

## 10. CDP_HANDOFF.md: what still applies

The proposal at `65049c3` (removed in `fd5d4d2`, which kept its later-phase ideas in `handoff.md`): a Customer Core app, a `customer.changes` outbox to Kafka, read-only copies in the CDP, ClickHouse and Redis.

| Its idea | Genie today | Why |
|---|---|---|
| A Customer Core app and a separate CDP app | **Diverged.** One app, the Customer API as modules with its own database | ADR-025: a separate app means "an HTTP API for every read, or a copy of personal data" |
| The CDP holds read-only copies | **Not adopted.** Reads go through PHP classes; option E brings it back for one screen | ADR-025 decision 3, ADR-028 |
| Transactional outbox | **Adopted where needed:** POS `OrderCompleted`; the Customer API's queue in its own database | ADR-018 decision 4; no Kafka in v1 (ADR-025 decision 5) |
| Consumers idempotent on `event_id` | **Adopted** for POS Events | ADR-036; E's worker needs the same |
| Consent enforced at send | **Adopted, stricter:** per message against the source, with quiet hours and the frequency cap | ADR-028 |
| Segment membership history | **Adopted** in Postgres, loaded into the warehouse | Slice 8, D8 |
| Current membership in Redis | **Diverged:** `segment_memberships` in Postgres | No Redis in v1 |
| ClickHouse for facts and traits | **Deferred:** dbt marts in the Postgres warehouse | Until behavioural events arrive |
| Every derived table rebuildable | **Applies:** `member_facts` and the member read model each need a rebuild path | `handoff.md`, *Later phases* |
| Deletion fan-out from day one | **Partly:** soft delete reaches the marts; each new copy adds a target | Slice 14 |
| Hashed PII in analytics | **Stricter:** no contact data in the warehouse at all | ADR-018, ADR-022 |
| Deterministic identity only | **Later:** a Member is Tenant + phone; no anonymous events yet | `handoff.md`, *Later phases* |
| No cross-engine joins; copy in first | **Applies,** within Postgres too | Argues against F, for D or E |

## 11. List or lookup: the deep dive (2026-11-03)

The first pass recommended E on what slice 15 describes. A second pass checked who uses All Members, what they do there, and how D and E measure. Vendor details, name statistics and phone arithmetic are in [`all-members-list-vs-lookup-research.md`](all-members-list-vs-lookup-research.md).

**Who sees rows with names.** Only Admin and Support have `members.view_personal`; Marketer and Analyst see counts only (slice 4, D1), and only Admin exports (`packages/genie-auth/src/Access/Role.php`, lines 46–68). Support works on one Member at a time (a call, a points fix, an edit). The product requirement is search: "Staff can search for a Member and see their profile…" (`01-product.md`, M4).

**D as specified is a step back from today's page.** Today's All Members searches the Customer API live with no cap (`MembersController::index`, `Member::scopeSearch`). D's search filters `member_facts`, so:
- a Member who joined since the refresh is not found, which is the Member most likely to call Support about points;
- a common name token trips the 5,000 cap.

**Measured** on a throwaway database of 500,000 Members, with names drawn from the Dashboard's 500-customer development sample (`core.dim_customers`) and random facts, on the local Postgres, warm, without the network hop:

| Name contains | Matches |
|---|---|
| nur | 24,059 |
| mohd | 17,055 |
| tan | 13,856 |
| lim | 12,117 |
| lee | 11,861 |
| muhammad | 9,093 |
| wong | 5,004 |

| Query | Time |
|---|---|
| D step 1: the Customer API finds 24,059 "nur" | 10 ms |
| D step 2: those IDs as one `uuid[]`, Active, by spend, page 1 | 15 ms |
| E: the same in one query, by spend / by name | 19 ms / 5 ms |
| E: everyone by name, middle page (deferred join) | 18 ms |
| D: a cohort by spend, no search | 0.2 ms |

An estimate from DOSM's 2020 census mix and Forebears' name rates (secondary, sources undisclosed) lands close: about 20,400 for "nur", 15,600 "muhammad", 13,100 "ahmad", 6,800–8,400 for the surname Tan. **Inference:** the 5,000 cap was a guess, not a limit, and speed does not decide between D and E.

**All Transactions already runs on the Customer API.** Slice 12d's list over 2,000,000 orders runs "on the Customer API's connection", with every column sortable, because the values it sorts on are stored on `pos_orders`. The Customer API also keeps `member_rhythms` and `member_points` live. So staff load on the checkout database was already accepted, and does not decide D against E either. *This paragraph first said running All Members there would need `segment_memberships` in the Customer API's database (option A). It does not: the Segment filter can pass the Segment's Member IDs into the query (option C, below), which the user chose.*

**Restaurant products look like D.** Toast's Guestbook sorts only by "Last order, Number of orders, Avg spend, Avg Tip", searches by prefix, and refreshes in "24–48 hours"; TouchBistro updates "every six hours"; StoreHub "by midnight". Commerce tools (Shopify, Square) sort by name. The documented staff jobs are finding one guest by phone, name or card, and finding a group by behaviour; no source describes browsing an A–Z list. Even CRMs limit search: HubSpot "matches complete words only"; Salesforce searches "only the first 2,000 records" of a list view.

### Option C: All Members runs in the Customer API, on its own live state (raised by the user, 2026-11-03)

Not option A: nothing is copied into `genie_cdp_customer`. The list runs in the Customer API's class, on its connection, like All Transactions (slice 12d), over state it already keeps:

| Default column | Live source |
|---|---|
| Member ID, Phone, Name, Email, Joined, Joined Through, Joined Outlet | `members` |
| Consent | `member_consents` |
| Tier, Points | `member_points` |
| Last Visit, Visits | `member_rhythms` (`last_visit_on`, `days_visited`) |
| Lifecycle Stage | Derived from `member_rhythms`: dbt's `cdp_lifecycle_stage` is days quiet against the Usual Gap held between 7 and 45, cut at 2×, 3×, 4×, Dormant after 180 (`macros/cdp.sql`); a PHP mirror with a parity test, as `MomentsTest` does for Lapsing |
| Total Spent | **New:** a running total on `member_rhythms`, kept by `Rhythms::follow` in the order's transaction and by `Rhythms::rebuild` |
| Segments | Chips for the page's 25 rows from `genie_cdp`; a Segment filter passes its IDs as one `uuid[]`, so up to about 50,000 Members; larger Segments are reached from their own page |
| Favourite Outlet, Main Channel, Main Order Type (off by default) | Read from the warehouse for the 25 rows; no sort or filter |

- **Gives:** one copy of personal data; every default column live and sortable, names included; no `member_facts` copy and no ADR for it; no "joined since" gap.
- **Gives up:** filtering by a Segment larger than about 50,000; the row is live while the Lifecycle page and Segment chips are as of last night.
- **Scaling:** a read replica takes this list and All Transactions, since neither writes (the reason a replica did not help A was A's nightly writes). If the Customer API becomes its own app, the list becomes one of its endpoints, called once per page. Per-Tenant sharding follows the Tenant.
- **Inference:** with the user's priorities (simplicity, robustness, one copy), C is the leading option, if the Segment filter can be limited as above. D+ remains the choice if All Members must filter by any Segment; E if it must also sort by name.

**Where `member_rhythms` lives: in `genie_cdp_customer`, as now** (asked by the user, 2026-11-03, with C chosen). It could move to `genie_cdp` only by giving up what C is for:
- **C needs it beside `members`.** Last Visit, Visits, Total Spent and the Lifecycle Stage (and so the Active and Lapsing cards) all come from it. In `genie_cdp` the busiest filter and sort would cross two databases again, which is D's two-step query.
- **It is written in the order's transaction.** `ApplyPosEvent` calls `Rhythms::follow` (`app/Customer/Pos/ApplyPosEvent.php:351`), so a Visit and the Member's rhythm change together. In `genie_cdp` it would need a queued job from the Customer API and a reconciliation: E's machinery for one table.
- **It is computed from `pos_orders`,** and `Rhythms::rebuild` reads them. Both stay in the Customer API.
- **Its other reader is there too.** `Moments::lapses` turns `lapses_on` into the `lapsed` Moment in one statement joined with `members` (`app/Customer/Moments/Moments.php:66`). Automations read rhythms only through `MemberMoments::rhythms`.
- **It is not analytics.** It is the Customer API's live state about one Member, like `member_points`. The warehouse's `cdp_member_profile` is the as-of copy for the Lifecycle page and Segments. If the Customer API becomes its own app, `member_rhythms` goes with it.

## Decision (2026-11-03): option C

**The user chose C** ("Go with C", 2026-11-03). All Members runs in the Customer API's class, on its connection, as All Transactions does, over `members`, `member_consents`, `member_points` and `member_rhythms`:
- **No copy.** No `member_facts`, no `member_read_model`, nothing written into `genie_cdp_customer` from outside. One copy of personal data.
- **Live and sortable.** Every default column, names included. No "joined since" gap.
- **New on `member_rhythms`:** a running total spent, kept by `Rhythms::follow` and `Rhythms::rebuild`.
- **The Lifecycle Stage in PHP,** mirroring dbt's `cdp_lifecycle_stage`, with a parity test against the macro, as `MomentsTest` does for Lapsing. The row is live, and the Lifecycle page is as of last night.
- **Segments:** the page's chips are read from `genie_cdp`. The Segment filter passes the Segment's Member IDs as one `uuid[]`, up to 50,000; a larger Segment is reached from its own page.
- **Warehouse-only columns** (Favourite Outlet, Main Channel, Main Order Type), off by default, are read for the page's rows; they don't sort or filter.
- **Scaling:** a read replica, then an endpoint if the Customer API is split out.
- **ADRs:** one for C (the staff list runs in the Customer API; the Lifecycle Stage has a second, tested implementation). Open item 4 (a warehouse → `genie_cdp` contract) is no longer needed for this screen.

## Earlier recommendation (superseded by C)

**D+: option D, with three fixes.**

1. **Search finds everyone.** The Customer API's matches are joined to `member_facts`; a match with no facts row (joined since the refresh) is still listed, with empty facts and "facts after tonight". With a facts filter set it is left out, as it can't meet the filter yet.
2. **The cap goes to 50,000,** with the IDs passed as one `uuid[]` parameter (`= any(?)`), not a `whereIn`. About 1.8 MB of IDs once the Customer API is its own app. Above it the page asks to narrow the search.
3. **"N joined since …" opens a list** of those Members, read live from the Customer API by join time.

Everything else stays as slice 15 has it: no sort on name, phone, email, birthday or gender; facts, tier, points, consent and Segments as of the refresh; the profile live; one copy of personal data; one ADR, for the facts copy.

Why D+ over E:
- It does every job Admin and Support have, except sorting by name, phone or email.
- One copy of personal data, and no event contract, worker, rebuild or reconciliation to keep in step.
- It touches no ADR beyond the facts copy; E narrows ADR-025 and ADR-028.
- Moving to E later is additive: `member_facts` and the page stay.

**Choose E instead if** Marketers will get personal data on All Members, Tenants expect a list sorted by name across the whole base, or the list must keep working while the Customer API is down. If E is chosen, keep it narrow:

- **Copy only what All Members sorts or filters on:** name, phone, email, join date, Join Source, joined outlet, current Consent. Birthday, gender and notes stay in the Customer API, read for the page's rows.
- **Thin jobs, then re-read.** The job carries the Member ID; the worker reads the Member's current state and upserts. Retries and reordering can't write stale data.
- **Hard-delete the row** in the same job when the Member is deleted.
- **A rebuild command and a nightly reconciliation** of counts and checksums per Tenant.
- **Only All Members reads it.** A Pest architecture test keeps Broadcasting, Automations, Segments and the loyalty code off it.

**Related, for later:** Marketers see counts only. A table of Member IDs with facts and Segments, without names, would give them cohorts without personal data. That reopens slice 4's D1.

**Decided:** neither; the user chose C (above).

## Open items, checked against the code (2026-11-03)

The follow-up chat could not see the repo and left eight items. Where they stand:

| # | Item | Status |
|---|---|---|
| 1 | Does All Members list Members or resolved profiles? | **Members.** A Member is Tenant + phone, there are no anonymous events, and identity resolution is deferred (`handoff.md`). Profiles would add a `profile_id` column to the read model and the facts later; nothing to decide before slice 15. |
| 2 | Option A on a read replica | **Closed; A stays rejected.** A standby takes reads, not the nightly writes, and the ownership problem stays (section 7). |
| 3 | Three speeds against ADR-025, ADR-028 and the queue | **Checked.** Fits both ADRs; minutes-level triggers already run as Member Moments on the Customer API's side (section 8). |
| 4 | One warehouse → `genie_cdp` contract | **Not needed for slice 15** (option C copies nothing). Worth an ADR when the first copy from the warehouse into `genie_cdp` is designed: what is copied, the as-of date, rebuild, deletion target. |
| 5 | A Customer API merge request | **Later.** No merge exists; specify it with identity resolution. |
| 6 | Deliveries and orders back in the warehouse | **Done:** loaded, and attributed by `cdp_campaign_orders` and `cdp_campaign_results`. |
| 7 | Rename | **Done** in this file, the page and slice 15. The midfi's comments are left as they are: the midfi files are the designers' reference. |
| 8 | Write it down; ADRs for three speeds and identity resolution | **This file.** Three speeds needs no ADR of its own (it describes what is built); identity resolution gets one when it is designed. |
| 9 | A Broadcast's audience is a day old (raised 2026-11-03, not from the chat) | **Decided 2026-11-04 (the user): accepted as it is.** A Broadcast sends to the Segment as it is ready, from the last Closed Day; the delivery job re-checks nothing about it beyond consent, quiet hours and the frequency cap. *Was:* The Audience Snapshot comes from the Segment as of the last Closed Day, and only consent, quiet hours and the frequency cap are checked per message. A "we miss you" Broadcast to Lapsing Members can reach a Member who visited this morning. Braze recalculates membership before a send. Options: accept and label it, re-check a cheap condition in the delivery job (such as a visit since the Closed Day), or send from Automations on Member Moments for time-sensitive cases. |

## Not verified

- **Salesforce Data Cloud:** Help and developer pages returned HTTP 403 or did not render; only the Trailhead unit was read.
- **mParticle:** the IDSync guide and the User Activity article could not be reached.
- **Segment:** how Profile explorer searches, and whether it lists profiles.
- **Census** was not checked; the **PDPA Standard 2015's** own text was not reached.
- **Whether Genie is a data processor or a data controller** is a legal reading.
- No vendor gives latency figures for streaming or edge evaluation.

## Sources

**Genie**
- [ADR-018](../../../../adr/018-cdp-data-ownership-and-flow.md), [ADR-022](../../../../adr/022-cdp-personal-data-at-rest.md), [ADR-025](../../../../adr/025-cdp-customer-api.md), [ADR-028](../../../../adr/028-sms-delivery-in-the-customer-api.md), [ADR-036](../../../../adr/036-the-cdp-keeps-every-order-event.md)
- [Slice 10](slices/10-campaigns.md), [slice 14](slices/14-pdpa-deletion.md), [slice 15](slices/15-members-catch-up.md), [`handoff.md`](handoff.md) (*Later phases*), `apps/cdp/CONTEXT.md` (Audience Snapshot, Automation)
- `apps/cdp/app/Customer/Members/MemberDirectory.php`, `app/Customer/Loyalty/` (`MemberPoints`, `MemberTiers`, `PointsLedger`, `ProgrammeVersion`), `app/Customer/Moments/` (`MomentKind`, `Rhythm`, `Rhythms`), `app/Automations/RunAutomations.php`, `config/queue.php`, `tests/Feature/Moments/MomentsTest.php`
- `data-pipeline/dbt/models/cdp/marts/` (`cdp_member_profile`, `cdp_campaign_orders`, `cdp_campaign_results`), `data-pipeline/dbt/macros/cdp.sql`, `data-pipeline/cdp/`
- `CDP_HANDOFF.md` at `65049c3`; its removal in `fd5d4d2`

**What a CDP is**
- [CDP Institute: What is a CDP](https://www.cdpinstitute.org/learning-center/what-is-a-cdp/)

**Twilio Segment**
- [Unify overview](https://www.twilio.com/docs/segment/unify.md), [Profile API](https://www.twilio.com/docs/segment/unify/profile-api), [Identity Resolution](https://www.twilio.com/docs/segment/unify/identity-resolution), [Computed traits](https://www.twilio.com/docs/segment/unify/traits/computed-traits)
- [Profiles Sync overview](https://www.twilio.com/docs/segment/unify/profiles-sync/overview), [tables](https://www.twilio.com/docs/segment/unify/profiles-sync/tables), [setup](https://www.twilio.com/docs/segment/unify/profiles-sync/profiles-sync-setup)
- [Audiences](https://www.twilio.com/docs/segment/engage/audiences), [Linked Audiences](https://www.twilio.com/docs/segment/engage/audiences/linked-audiences), [Data Graph](https://www.twilio.com/docs/segment/unify/data-graph), [Consent in Unify](https://www.twilio.com/docs/segment/privacy/consent-management/consent-in-unify)

**Adobe Experience Platform**
- [Real-Time Customer Profile](https://experienceleague.adobe.com/en/docs/experience-platform/profile/home), [Profile UI guide](https://experienceleague.adobe.com/en/docs/experience-platform/profile/ui/user-guide), [Segmentation](https://experienceleague.adobe.com/en/docs/experience-platform/segmentation/home), [Automatic policy enforcement](https://experienceleague.adobe.com/en/docs/experience-platform/data-governance/enforcement/auto-enforcement), [Privacy Service](https://experienceleague.adobe.com/en/docs/experience-platform/privacy/home)

**Other CDPs**
- mParticle: [Profile API](https://docs.mparticle.com/developers/apis/profile-api/)
- Braze: [User profiles](https://www.braze.com/docs/user_guide/engagement_tools/segments/user_profiles), [Measure segment size](https://www.braze.com/docs/user_guide/audience/segments/measuring_segment_size), [Managing email subscriptions](https://www.braze.com/docs/user_guide/message_building_by_channel/email/managing_user_subscriptions)
- Microsoft: [View customer profiles](https://learn.microsoft.com/en-us/dynamics365/customer-insights/data/customer-profiles), [Search and filter index](https://learn.microsoft.com/en-us/dynamics365/customer-insights/data/search-filter-index)
- Oracle Unity: [Profile explorer](https://docs.oracle.com/en/cloud/saas/cx-unity/cx-unity-user/Help/Data/Profile_Explorer/Data_ProfileExplorerUsing.htm)
- Salesforce: [Trailhead: Create Unified Individual Records](https://trailhead.salesforce.com/content/learn/modules/data-and-identity-in-salesforce-cdp/create-unified-individual-records)
- Hightouch: [Customer Studio](https://hightouch.com/docs/customer-studio/overview), [Lightning sync engine](https://hightouch.com/docs/syncs/lightning-sync-engine); RudderStack: [Profiles overview](https://www.rudderstack.com/docs/profiles/overview/)

**Patterns and Postgres**
- microservices.io: [Transactional outbox](https://microservices.io/patterns/data/transactional-outbox.html), [CQRS](https://microservices.io/patterns/data/cqrs.html), [API composition](https://microservices.io/patterns/data/api-composition.html); [Martin Fowler: CQRS](https://martinfowler.com/bliki/CQRS.html)
- Debezium: [Outbox event router](https://debezium.io/documentation/reference/stable/transformations/outbox-event-router.html), [PostgreSQL connector](https://debezium.io/documentation/reference/stable/connectors/postgresql.html)
- PostgreSQL 18: [Databases overview](https://www.postgresql.org/docs/current/manage-ag-overview.html), [postgres_fdw](https://www.postgresql.org/docs/current/postgres-fdw.html), [dblink](https://www.postgresql.org/docs/current/dblink.html), [Logical decoding concepts](https://www.postgresql.org/docs/current/logicaldecoding-explanation.html), [pg_trgm](https://www.postgresql.org/docs/current/pgtrgm.html); release notes [10](https://www.postgresql.org/docs/release/10.0/), [12](https://www.postgresql.org/docs/release/12.0/)
- [Meilisearch settings](https://www.meilisearch.com/docs/reference/api/settings#pagination), [OpenSearch: Paginate results](https://docs.opensearch.org/latest/search-plugins/searching-data/paginate/)

**Malaysia**
- [Act 709, reprint as at 15 September 2026 (English)](https://www.pdp.gov.my/wp-content/uploads/2026/10/Akta-709-cetakan-semula-2026-BI.pdf), from [pdp.gov.my](https://www.pdp.gov.my/en/akta/personal-data-protection-act-2010-reprint/)
- [Personal Data Protection (Amendment) Act 2024, Act A1727](https://christopherleeong.com/wp-content/uploads/2024/12/PDPA-Amendment-Act-A1727.pdf) (the gazetted text, hosted by a law firm)
- pdp.gov.my: [Principles of Personal Data Protection](https://www.pdp.gov.my/en/principles-of-personal-data-protection/), [Personal Data Protection Standard 2015](https://www.pdp.gov.my/en/personal-data-protection-standard-2015/)
