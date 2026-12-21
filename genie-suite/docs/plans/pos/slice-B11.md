# Slice B11: members through the CDP

*The map for B11's worker. Work in `/Users/bx.chiew/dev/work/genie-suite-pos`, `apps/pos`. Plan: [plan.md](./plan.md), the B11 row and C3. Read first:*
- *`repo-context.md` §2.4 (the CDP's POS contract as it stands; constraint 4, no personal data on the till);*
- *the CDP's POS contract: `apps/cdp/resources/contracts/genie-pos-cdp/openapi.json` (v0.6.0) and `events/*.schema.json`, and its prose, `docs/plans/customer-data-platform/contracts/genie-pos-cdp.md` (draft v0.9: §3 the calls, §4 the events, §4.1 delivery, §7 the entitlement, §8 offline);*
- *how the CDP takes them (read only, never edit `apps/cdp`): `routes/api.php`, `app/Http/Middleware/SetApiTenant.php`, `app/Customer/Pos/AcceptPosEvents.php`, `ProcessPosEvent.php`, `ApplyPosEvent.php`, `app/Customer/Api/MemberResource.php`;*
- *`docs/adr/050-*.md` ("refuse only what cannot be applied", "the device's figures stand"), ADR-022 and ADR-023 (what the till may keep and show; consent at sign-up);*
- *`notes-B3a.md` (`PosTenants`, `TenantDirectory`, `FakeOrganizations`), `notes-B5.md` ("How a later slice adds a command"), `notes-B6.md` (completion, the receipt email and its PDPA redaction), `notes-B8.md` (refunds; "What later slices need": B11), `notes-B9.md` (merge), `notes-B10.md` ("For later slices": B11).*

*Keep notes in `notes-B11.md`. After a compaction, read it and this map before any code.*

## Goal

At the till a cashier finds a member by mobile number (d01), signs a new one up when none is found (d02), and links the member to the order (d03). The member earns on what the order collected: when the order completes, the POS tells the CDP (`OrderCompleted` v1), and later tells it of each refund (`OrderRefunded` v1). With no CDP to hand (the till offline, or the CDP down), the cashier still takes the number and consent on the order, and the CDP creates the member from the completed order (contract §8, `captured_offline: true`). A member may be linked after payment until the business day closes (contract §4).

The backend is the only thing that talks to the CDP: it calls with the `genie-pos` service token (client credentials, audience `cdp-api`), proxies the till's three calls, and delivers the events from a transactional outbox. A Tenant without the `cdp` entitlement gets none of it: no calls, no events, no member on any order, nothing stored.

This slice is the server side. The app side (the keypad, the sign-up sheet with its privacy notice and consent, the member chip on the ticket) is **T11**.

## Calls already made (with why)

- **Only what the contract has (C3).** Lookup by phone, sign-up, the loyalty labels, and the three events. Member QR, lookup by email or member number, vouchers, points-to-cash and points earned on the paid screen are not in the CDP's contract; staff meals and allowances (d04) have no CDP source at all. See "Not in B11".
- **A member attaches to an order by a sync command; the HTTP calls only find or create one.** The till may be offline when the order is taken, the order is the device's document (ADR-050), and the link has to reach the other devices and the outbox in the order's own transaction. So the lookup and the sign-up are proxies that store nothing, and `MemberLinked`, `MemberCaptured` and `MemberUnlinked` change the order.
- **The order's document never holds a phone, a name or an email** (PDPA, ADR-022, repo-context constraint 4). It holds the member's CDP id (a UUID, not personal on its own) or the fact of a capture. The member's name and tier live only in the memory of the device that looked them up; another device shows "Member linked" with no name (the CDP has no lookup by `member_id`, mismatch 4).
- **An offline capture's phone, name, email and consent are kept encrypted in their own table, `member_captures`, until the CDP has the order** (as B6 keeps a receipt email's address in `receipt_emails`, encrypted, cleared once sent). The stored command is redacted, accepted or rejected, as `ReceiptRequested::withoutAddress` does. The outbox row holds no personal data: the capture is merged into the event body only when it is sent.
- **`asked_by.pos_staff_id` is the staff member who asked**: the command envelope's `staff_id` for a capture; for an online sign-up, a `staff_id` in the request body, checked as one of the Tenant's active staff at the device's outlet. The device token names a device, not a person.
- **Linking after payment is allowed until the order's closing business day is closed** (contract §4: "until the end of the business day; the POS enforces the window"). That is `OutletContext::dayClosed(order.closedBusinessDate)`, which the reducer already has. After it, refused `member_window_closed`.
- **No permission is needed to link, capture or unlink.** The prototype asks none (d01–d03).
- **Refused, not flagged, for a Tenant without `cdp`** (`members_not_offered`). ADR-050 refuses what cannot be applied: such a link can never reach the CDP, and keeping the phone would be keeping personal data for nothing. The app hides the member UI (`members: false` on `GET /device`), so this only meets a till that captured just before the entitlement ended.
- **One member per order.** A split (B10) is one order to the CDP: its parts' payments are the order's. A merge keeps the target's member, else takes the source's (a capture moves with it).
- **The events are built from the order document after each accepted command, not from a list of commands.** After every accepted order command on a Tenant with `cdp`, in the same transaction: if the order is sold (completed, partially refunded or refunded), build its `OrderCompleted` data; if it differs from the last one queued for that order (a fingerprint), queue it with the new revision as `order_version`. Each new refund of kind `sale` queues an `OrderRefunded`. So completion, a member linked later, a late capture, or a payment paid back after completion all re-send `OrderCompleted` without a rule per command, and a no-op (a reprint, a receipt email) sends nothing. The CDP keeps the newest `order_version` and supersedes the rest (`ApplyPosEvent::orderCompleted`), and keeps refunds apart from it.
- **No `OrderVoided` is ever sent.** The POS voids only unpaid orders (B8), which never reached the CDP; the CDP's `OrderVoided` (a completed order voided) has no POS source. A test asserts a void queues nothing.
- **`OrderRefunded` only for refunds of kind `sale`** (notes-B8). A `payment` refund (an overpayment, or a split part paid back at the checkout, B10) changes what the payments hold, so it shows in `OrderCompleted`'s `collected` and `payments` instead.
- **The token: one client-credentials getter in genie-auth, reused.** `TenantDirectory::token()` (`packages/genie-auth/src/Tenants/TenantDirectory.php` 138–166) already does it (cached `expires_in − 30`, forgotten and retried once on a 401, 5 s timeouts) for `pos-admin`. Extract it to `Genie\Auth\Tokens\ClientCredentialsToken` and have `TenantDirectory` use it (its cache key `{prefix}:keycloak-admin-token` unchanged: `TenantDirectoryTest` line 146 asserts it), rather than copy it into the POS. Run genie-auth's own tests.
- **Timeouts: 3 s for the till's calls** (contract §3), **10 s for `POST /events`** (a batch of up to 100 from the queue, with nobody waiting at the till).
- **The labels are cached; the member is not.** `GET /loyalty/programme` is Tenant-wide and has an ETag (contract: cache with `If-None-Match`). A member's points change with every order, and are personal.
- **The sign-up proxy is exempt from the POS's `RequireIdempotencyKey`**: it stores the answer for 72 h, and the answer holds `first_name`. The device's `Idempotency-Key` is still required (`RequireIdempotencyKey::keyFrom`), and is forwarded to the CDP as `pos:` + sha256(device id + "\n" + key), so a retry hits the CDP's own idempotency (72 h) and creates no second member.
- **The figures:** the totals are the device's bill (ADR-050: the device's figures stand; they are on the receipt), the lines' `promotion_discount` and `net` are the server's `BillCalculator` per line (the device sends none per line; `BillLine`'s docblock already names them as the CDP's). On an order flagged `bill_differs` the lines may not add up to the totals; the CDP does not check that they do.

## The till's calls (terminal API)

Three routes in `routes/terminal.php`, in the `device` group, behind a new middleware `RequireCdp` (403 `cdp_not_entitled` when `PosTenants::entitled($tenantId)->isEntitledTo(Entitlement::Cdp)` is false; `Genie\Auth\Access\Entitlement`). `POST members` takes `->withoutMiddleware(RequireIdempotencyKey::class)`, as `sync/commands` does (`routes/terminal.php` 33–35), and its controller requires the key itself through `RequireIdempotencyKey::keyFrom` (see "Calls").

| Route | Body / query | Forwarded to the CDP | Answer |
|---|---|---|---|
| `GET /api/terminal/v1/members/lookup` | `phone` (required, max 30) | `GET {cdp}/members/lookup?phone=&outlet_id=` (the device's outlet) | the CDP's `MemberResource` as it is (200) |
| `POST /api/terminal/v1/members` | `phone`, `first_name?` (max 100), `email?` (email, max 255), `consent{sms,email,whatsapp}` (booleans, all required), `staff_id` (uuid, an active staff member of the Tenant at the outlet) | `POST {cdp}/members` with `outlet_id` and `asked_by.pos_staff_id`; `Idempotency-Key` as above | the CDP's 201 (new) or 200 (existing, consent unchanged) and its body |
| `GET /api/terminal/v1/loyalty/programme` | `If-None-Match?` | `GET {cdp}/loyalty/programme` with `If-None-Match` from the cache | the cached body, with the CDP's `ETag`; 304 when the device's matches |

Every call to the CDP sends `Authorization: Bearer <genie-pos token>`, `Genie-Tenant-Id: <tenant id>`, `Genie-Request-Id: <this request's id>` (the CDP adopts it, `AssignRequestId`), `Accept: application/json`. Base URL `config('cdp.url')`, e.g. `http://localhost:8002/api/v1` (the OpenAPI's server).

**Errors** (all `ApiProblem`, `app/Http/Api/Problems.php`):

| From the CDP | To the device |
|---|---|
| a timeout, a connection error, a 5xx, a 503 | 503 `cdp_unavailable` (the device falls back to a capture) |
| 429 | retry once after `Retry-After` (at most 3 s), then 503 `cdp_unavailable` |
| 401 | forget the token, retry once; then 503 `cdp_unavailable`, logged as an error |
| 403 `cdp_not_entitled` | 403 `cdp_not_entitled` |
| 404 `member_not_found` | 404 `member_not_found` |
| 422 `invalid_phone`, 422 `validation_failed` | the same status, code and `errors` |
| 409 `request_in_progress` | 409 `request_in_progress` (the device retries with the same key) |
| anything else (400 `invalid_request`, 409 `idempotency_conflict`) | 502 `cdp_error`, logged as an error (a POS bug) |

**The labels' cache:** per Tenant in the app cache (`cdp:programme:{tenant}`: body and ETag). Fresh for 5 minutes; then revalidated with `If-None-Match` (a 304 refreshes it). When the CDP is unreachable the last copy is served, for up to 7 days; with none, 503. A 403 forgets it.

**Never logged:** the phone, the name, the email, the request or response bodies. Log the route, the CDP's status and code, and the request id.

**`GET /device`** (`app/Http/Terminal/DeviceIdentityResource.php`) gains `members: bool` (the Tenant has `cdp`), so the app shows or hides the member UI. `PairedDeviceResource` spreads it, so pairing answers it too.

**Config:** `config/cdp.php`: `url` (`CDP_URL`), `client_id` (`CDP_CLIENT_ID`, `genie-pos`), `client_secret` (`CDP_CLIENT_SECRET`), `timeout` (3), `events_timeout` (10), `token_url` (from `genie-auth.issuer` + `/protocol/openid-connect/token`). `.env.example` gains `CDP_URL=http://localhost:8002/api/v1`, `CDP_CLIENT_ID=genie-pos`, `CDP_CLIENT_SECRET=dev-genie-pos-secret` (the realm's dev client, `infra/keycloak/realm-genie.json`, which needs no change). `env()` only in config (ArchTest).

**New code** (`app/Cdp/`): `CdpClient` (the HTTP calls, the headers, the token, the error mapping above, one method per CDP route), `CdpUnavailable` / `CdpRefused` exceptions, `LoyaltyProgrammeCache`, and `app/Http/Terminal/MembersController.php` with `LookupMemberRequest`, `SignUpMemberRequest`. `App\Domain` stays free of Laravel (ArchTest).

## Commands (the B5 recipe; ADR-050's rule: refuse only what can't apply, flag what the till did)

Each follows `notes-B5.md`'s recipe: a class in `app/Domain/Order/Commands/`; an entry in `CommandTypes::COMMANDS` (`app/Domain/Sync/CommandTypes.php`, after `SplitCleared`); `resources/contracts/sync/commands/<Type>.schema.json`; a branch in `OrderReducer`; codes in `RejectionCode` / `FlagCode` with README rows. None is dated.

| Command | Payload | Effect |
|---|---|---|
| `MemberLinked` | `order_id`, `member_id` (uuid) | `member` = `{member_id, captured: false, command_id, linked_at, linked_by}`; replaces any member or capture |
| `MemberCaptured` | `order_id`, `phone` (`^\+[1-9][0-9]{7,14}$`), `first_name` (string 1–100 or null), `email` (email, max 255, or null), `consent` (`sms`, `email`, `whatsapp`, booleans, all required) | `member` = `{member_id: null, captured: true, command_id, ...}`; replaces any member or capture |
| `MemberUnlinked` | `order_id` | `member` = null |

`linked_at` is the envelope's `occurred_at`, `linked_by` its `staff_id`.

**Refused, in this order:**
1. `members_not_offered` (new): the Tenant has no `cdp` (`OrderContext::membersOffered()`).
2. `order_not_found`.
3. `order_closed`: cancelled, voided or merged.
4. `member_window_closed` (new): the order is sold (completed, partially refunded, refunded) and `dayClosed(order.closedBusinessDate)`.
5. `member_not_linked` (new), `MemberUnlinked` only: the order has no member (as B10 refuses `split_not_found` for a split the order does not have, `OrderReducer` 516).
6. `invalid_command`: the schema.

Allowed on open, held, completed, partially refunded and refunded orders. No flags. A bad phone is the schema's (`invalid_command`); a number the CDP thinks is no Malaysian mobile is the CDP's call (it treats the order as a walk-in, `ApplyPosEvent`).

**Where in `OrderReducer`** (`app/Domain/Order/OrderReducer.php`): a branch in `apply()`'s match (116–124) to a private `member()` that checks 3–5 and returns `$order->with(member: ...)`, without `billed()`; the bill is unchanged. Check 1 first, before `order_not_found`. **`merge()`** (1029–1108): the target's `member` stays, or becomes the source's when it has none; the source's is cleared.

**Redaction:** `MemberCaptured::withoutPersonalData(array $command): array` nulls `phone`, `first_name` and `email` in the payload (keeps `consent`). `CommandProcessor::record()` (353–389) chains it after `ReceiptRequested::withoutAddress` at line 375, so the stored command holds no phone, accepted or rejected. A rejected command's `problems` must not echo the phone (check `PayloadReader`'s messages).

**New codes:** `RejectionCode::MembersNotOffered`, `MemberWindowClosed`, `MemberNotLinked` (after `SplitNotFound`, line 95; and `message()`); README rows.

## The order document and storage

**`App\Domain\Order\OrderMember`** (readonly record): `?string $memberId`, `bool $captured`, `string $commandId`, `DateTimeImmutable $linkedAt`, `string $linkedBy`.

**`Order`** (`app/Domain/Order/Order.php`, constructor from 52, `with`): `?OrderMember $member = null`, after `split`.

**`OrderContext`** (`app/Domain/Order/OrderContext.php`) gains `membersOffered(): bool`. `DatabaseContext` answers it from `PosTenants::entitled($this->device->tenant_id)->isEntitledTo(Entitlement::Cdp)` (already cached, 5 + 5 min); `CaseContext` from the context key `cdp` (bool, default false).

**`OrderDocument`** (`app/Domain/Order/OrderDocument.php`, `toArray` 30–155): `member` after `split`: `null` or `{member_id, captured, command_id, linked_at, linked_by}`. `fromArray` reads it strictly. `order.schema.json` / `definitions.schema.json` gain it (required, nullable).

**Migration `2026_12_10_000012_create_members.php`** (schema `pos`):
- `UPDATE orders SET document = document || '{"member": null}'` (`down` removes the key), as 000011 does for `split`.
- `member_captures`: `order_id` uuid PK, `tenant_id` (indexed, the global scope), `command_id` uuid, `phone` text, `first_name` text null, `email` text null (all three `encrypted` casts, `$hidden`), `consent` jsonb, `asked_by` uuid, `captured_at` timestamptz, timestamps.
- `cdp_outbox`: see below.
- `orders.member_id` uuid null (indexed): for B13's history and for finding a member's orders without reading documents. `OrderStore::save` (47+) writes it.

**`member_captures`, written and cleared in the same transaction as the order** (in `CommandProcessor::order()`'s write closure, 206–219, and `merged()`'s, 244–251), through an `App\Cdp\MemberCaptures` store:
- `MemberCaptured` accepted → upsert the row from the parsed command (the only place the phone is read).
- The order's member no longer the capture (`MemberLinked`, `MemberUnlinked`, another `MemberCaptured` replaced it), or the order cancelled, voided or merged away → delete it.
- A merge whose target takes the source's capture → re-key the row to the target order.
- The `OrderCompleted` carrying it accepted or rejected by the CDP → delete it (the dispatcher). Kept while the event waits, is parked or failed; deleted when a failed row is given up (7 days).

## The outbox

**Table `cdp_outbox`:** `id` bigserial (the delivery order), `tenant_id` (indexed), `event_id` uuid unique (UUIDv7, made when queued), `event_type` (`OrderCompleted`, `OrderRefunded`), `order_id` uuid, `order_version` int, `refund_id` uuid null, `occurred_at` timestamptz, `payload` jsonb (the event's `data` with no personal data: a capture's `member` is `{"capture": "<command_id>"}`), `fingerprint` char(64) (`OrderCompleted` only: sha256 of the payload without `order_version`), `status` (`pending`, `delivered`, `rejected`, `parked`, `failed`), `attempts` int, `next_attempt_at` timestamptz, `last_error` text null (a code and a status, never a body), `delivered_at` null, timestamps. Index (`status`, `next_attempt_at`), (`order_id`, `id`).

**Queued** in the same transaction as the order, by `App\Cdp\CdpOutbox::record(int $tenantId, ?Order $before, Order $after, CommandEnvelope $envelope, OrderContext $context)`, called in `CommandProcessor::order()`'s write closure after `$this->orders->save(...)`, and for the target in `merged()`. Only when `membersOffered()`. As in "Calls": an `OrderCompleted` when the sold order's data differs from its last queued fingerprint (`occurred_at`: the envelope's `occurred_at`), then an `OrderRefunded` per refund of kind `sale` in `$after` and not in `$before` (`occurred_at`: the refund's `refundedAt`). Then `DeliverCdpEvents::dispatch($tenantId)->afterCommit()`.

**Delivered** by `App\Cdp\DeliverCdpEvents` (queued job, `ShouldBeUnique` per Tenant, `uniqueFor` 10 min, `$tries = 1`: it retries by rows, not by job):
1. If the Tenant no longer has `cdp`: its `pending` rows → `parked`; stop.
2. Take up to 100 (`AcceptPosEvents::MAX_BATCH`) `pending` rows with `next_attempt_at <= now()`, oldest `id` first, skipping any row whose order has an earlier row still `pending` (in backoff), `parked` or `failed` (per order, by `order_version`: contract §4.1). An earlier `rejected` row does not hold the rest.
3. Build each envelope: `event_id`, `event_type`, `event_version: 1`, `tenant_id` (string), `occurred_at` (UTC, `Z`), `producer: "genie-pos"`, `data` = the payload with a capture's `member` replaced by `{phone, first_name?, email?, consent, asked_by: {pos_staff_id}}` from `member_captures` (a missing row: `member: null`, logged).
4. `POST {cdp}/events` with `Idempotency-Key: pos-events:` + sha256(body), timeout 10 s.
5. 202: per result by `index`: `accepted` or `duplicate` → `delivered`; `rejected` → `rejected`, logged as an error with its `code` and `errors` (a producer bug, never retried: §4.1). For each `OrderCompleted` delivered or rejected, its capture is deleted unless a later row of the order still needs it.
6. A timeout, a connection error, a 5xx, a 429 (after its `Retry-After`), a 401 after one token refresh: every row in the batch `attempts + 1`, `next_attempt_at` = now + min(1 min × 2^(attempts − 1), 1 h); a row first queued more than 7 days ago → `failed`, `Log::critical` (§4.1: "then alert POS operations").
7. 403 `cdp_not_entitled` → the batch `parked`. 400 / 409 → `failed` at once, logged as an error.
8. If due rows remain, dispatch itself again.

**Swept** every minute (`routes/console.php`): `pos:cdp-outbox` dispatches `DeliverCdpEvents` for each Tenant with due `pending` rows, and, at most hourly, moves a Tenant's `parked` rows back to `pending` when it has `cdp` again. Parked rows count toward the 7 days. **`pos:cdp-outbox-retry {--tenant=}`** puts `failed` rows back to `pending` with a fresh 7 days (for after an incident). Both listed in `bootstrap/app.php`. `CdpOutboxRow` is `Prunable`: `delivered` and `rejected` rows after 30 days, added to the daily `PruneCommand` list.

**While the CDP is down:** the till keeps selling; rows wait in backoff, an order's later events behind its first; nothing is lost for 7 days. A member found while the CDP is down cannot be: the till captures instead.

## The mapping to the CDP's v1 events

A pure `App\Domain\Cdp\PosEvents` (no Laravel): `orderCompleted(Order $order, Charges $charges, ?MemberRef $member): array` and `orderRefunded(Order $order, Refund $refund): array`, returning `data`.

**`OrderCompleted` v1:**

| Field | From |
|---|---|
| `pos_order_id` | `order.id` |
| `order_version` | `order.revision` (after the command) |
| `outlet_id` | `order.outletId` |
| `business_date` | `order.closedBusinessDate` |
| `completed_at` | `order.closedAt`, UTC |
| `captured_offline` | the member is a capture |
| `channel` | `"pos"` |
| `order_type` | `order.type` (`dine_in`, `takeaway`, `delivery`) |
| `member` | `{member_id}`, the capture (merged at send), or `null` |
| `lines[]` | the lines not voided: `line_id`, `item_id`, `category_id` (when known), `qty` = `quantity`, `unit_price` = `unitPrice()`, `promotion_discount` and `net` = the server's `BillCalculator(charges)->calculate(type, lines, discounts)->line(id)`. No `combo_id`, no `voucher_discount` |
| `totals.gross`, `promotion_discount`, `service_charge`, `tax` | the device's `order.bill` (`gross`, `discount`, `serviceCharge`, `tax`) |
| `totals.collected` | min(Σ held, `bill.total` + Σ the rounding of the sale payments) |
| `totals.currency` | `"MYR"` |
| `payments[]` | each sale payment holding more than nothing: `method` = tender (`cash`, `card`, `duitnow`, `ewallet`, all in the CDP's enum), `provider` (or null), `amount` = what it holds |

A **sale payment** is one not named by a `payment_after_completion` flag (`Flag.detail.payment_id`). What it **holds** is `collected()` (amount plus rounding) less what `payment`-kind refunds paid back from it (`refundedFrom(paymentId)`). This is notes-B10's `settledNet` plus rounding, per payment. A split changes nothing else. There is no `totals.rounding` in the contract: rounding is in `collected`.

**`OrderRefunded` v1:** `pos_order_id`; `order_version` = the revision after the refund; `refund_total` = `refund.paidBack()` (amount plus rounding); `lines[]` = each refunded line with `qty` = `refund.quantityOf(lineId)` and `amount` = `refund_total` allocated by `unitPrice() × qty` with `Money::allocate` (largest remainder; the refund does not keep amounts per line, notes-B8).

## Contracts and shared cases

**`resources/contracts/sync/`:**
- `commands/MemberLinked.schema.json`, `MemberCaptured.schema.json`, `MemberUnlinked.schema.json`.
- `order.schema.json` / `definitions.schema.json`: `member`.
- `README.md` (303 lines): the command table (49–85) gains the three; a "Members" paragraph after "Split bills" (128): the document holds no personal data, the window, one member per order, the merge rule; the refusal table (163+) gains the three codes; the context list (266–281) gains `cdp`; the file table (286–303) gains `members.json`.
- **`cases/members.json`**, added to `SyncCases::FILES` (`tests/Unit/Domain/Sync/SyncCases.php` line 40), context `cdp: true` unless the case says otherwise:
  - link on an open order; link on a completed order the same day; replace a link with a capture and back; unlink;
  - refused: `members_not_offered` (`cdp: false`), `order_closed` (cancelled; merged), `member_window_closed` (completed, its day closed), `member_not_linked`;
  - a bad phone → `invalid_command` (and in `SyncContractsTest`'s `BEYOND_SCHEMA` only if the schema cannot say it);
  - merge: the target keeps its member; the target takes the source's capture.
- **`cases/merge.json`**: the existing documents gain `member: null` (widen with a throwaway script, not kept). Every case file's documents do.

**The CDP's schemas, read in place:** `tests/Feature/Cdp/CdpContractTest.php` loads `base_path('../cdp/resources/contracts/genie-pos-cdp/events/*.schema.json')` with opis/json-schema (already required; the schemas have no `$id`, so register each under a file URI and resolve the envelope's `data` per `event_type`). It validates:
- every envelope `DeliverCdpEvents` sent in the feature tests (collected from `Http::recorded()`), with its `data`;
- every expected output of the mapping cases (below);
- the POS's sign-up body against `openapi.json`'s `SignUpMemberRequest`, and each `FakeCdp` canned answer against `MemberResource`, `LoyaltyProgrammeResource` and `Problem`, so the fakes cannot drift from the CDP.
It fails with a clear message when `apps/cdp` is not beside `apps/pos` (it always is in this repo).

**Mapping cases:** `tests/Unit/Domain/Cdp/cases.json` (server-only, so not under `resources/contracts`): an order document, `charges`, the member, and the expected `data`. Figures from a scratchpad generator, never from PHP's output. At least:
- T1 takeaway, one cash payment with rounding: `collected` includes it;
- a dine-in with service charge and a discount on one line;
- B10's equal split by 3, one part paid back at the checkout and paid again: three `payments[]`, held amounts;
- an overpayment paid back (a `payment` refund) after completion;
- a late payment flagged `payment_after_completion`: not in `payments[]`, not in `collected`;
- a voided line: not in `lines[]`;
- a line refund of 2 of 3 units with rounding: `amount`s allocated, largest remainder;
- a whole refund: every line, `refund_total` = `paidBack()`.

## Tests

- **Shared cases:** through `ReducerCasesTest.php` and `SyncContractsTest.php` (the README lists exactly the files and command types).
- **`tests/Unit/Domain/Cdp/PosEventsTest.php`:** the mapping cases.
- **`tests/Feature/Terminal/MembersTest.php`** (`FakeCdp`):
  - lookup found (d03's member) / not found (404 `member_not_found`) / `invalid_phone`; the device's `outlet_id` and the headers were sent; nothing stored;
  - sign-up 201 and 200; `asked_by` is the body's staff; an unknown or inactive staff → 422; the forwarded `Idempotency-Key` is the derived one; no `idempotency_keys` row;
  - the CDP unreachable (`Http::fake` a `ConnectionException`), a 500, a 429 twice → 503 `cdp_unavailable`; a 401 then 200 → one token refresh;
  - the labels: cached, revalidated after 5 min (304), served stale when the CDP is down, 304 to a matching `If-None-Match`;
  - a Tenant with `pos` and no `cdp` (a `FakeOrganizations` organization with only `pos`): 403 `cdp_not_entitled` on all three, no HTTP call; `GET /device` says `members: false`; Hungry House says `true`.
- **`tests/Feature/Terminal/CdpOutboxTest.php`** (`sendCommands`, `FakeCdp`, `QUEUE_CONNECTION=sync` already):
  - a takeaway sale with a linked member → one `OrderCompleted` delivered; the order document and the change feed hold `member_id`, no phone;
  - a capture → the event carries the phone and consent, `captured_offline: true`; after delivery `member_captures` is empty; `device_commands` holds no phone (accepted, and a rejected one);
  - a member linked after completion → a second `OrderCompleted`, `order_version` higher; after the day closes → `member_window_closed`;
  - a receipt reprint after completion queues nothing;
  - a line refund → `OrderRefunded`; a `payment` refund after completion → a re-sent `OrderCompleted`;
  - a void (unpaid) and a cancel queue nothing, and delete a capture;
  - the CDP down: rows back off (1, 2, 4 min…), an order's refund waits behind its completion; after 7 days `failed` and a critical log; `pos:cdp-outbox-retry` sends them;
  - a `rejected` result → `rejected`, not retried, the capture deleted;
  - 403 → `parked`; the Tenant regains `cdp` → delivered;
  - a Tenant without `cdp`: no rows at all;
  - the two-device merge of B9 with a capture on the source → re-keyed to the target.
- **`tests/Feature/Cdp/CdpContractTest.php`:** above.
- **`tests/Pest.php` helpers:** `fakeCdp(): FakeCdp` (a class in `tests/Support/FakeCdp.php`: `Http::fake` for `{cdp}/members/lookup*`, `{cdp}/members`, `{cdp}/loyalty/programme`, `{cdp}/events`, with `member()`, `notFound()`, `unreachable()`, `refuse(status, code)`, `results([...])`; the token through `FakeOrganizations`' existing `*/protocol/openid-connect/token` fake, or its own when installed alone). `memberLinked(int $sequence, string $orderId, string $memberId)`, `memberCaptured(int $sequence, string $orderId, string $phone, array $consent = [...all true])`.
- **`tests/Feature/SchemaTest.php`:** the new tables and column; 000012's `down` and `up`; an order saved before 000012 reads back.
- **genie-auth:** `ClientCredentialsTokenTest` beside `packages/genie-auth/tests/Feature/Tenants/TenantDirectoryTest.php`; genie-auth's suite passes.

## Inventory items to match

| Screen | What the server must give |
|---|---|
| d01 | Lookup by a +60 mobile through `GET members/lookup`; "Scan member QR" is not served (C3) |
| d02 | "No member found": 404 `member_not_found`; "Create and link member": `POST members` then `MemberLinked`. Name, email and consent are taken by the app (T11; ADR-023 asks for the privacy notice and consent the prototype lacks) |
| d03 | "Farah Z. Gold", "2,480 pts": the CDP's `first_name`, `tier.name`, `points_balance`, passed through and kept on that device only. "5 vouchers" is not served (C3) |
| d04 | Staff meal and allowance: no CDP source; not served |

**Also:** inventory §4.10 (search by phone only of its three; no points earned on the paid screen); repo-context §2.4.

## Not in B11

- **The app (T11):** the keypad, the not-found and sign-up sheets (privacy notice, consent ticked by default, ADR-023), the member chip, the offline capture form, hiding everything when `members` is false, showing points only when the programme is `active` and the channel is in `earn.channels`, and that the till never computes or prints points.
- **Member QR, lookup by email or member number, vouchers at the counter, points-to-cash, points earned on the paid screen** (C3: they wait for the CDP's contract v0.10 and an ADR).
- **Staff meals and allowances** (d04).
- **The `MemberErased` webhook** (contract §5; the CDP does not send it yet). The POS keeps no personal data after delivery, so it would only need to clear `orders.member_id`.
- **App and mini-program orders** (B12), **training mode** (B15: a training order must queue nothing), **reports by member** (B13).
- **The Dart `pos_rules`:** the three commands and codes, `member` on the document, `members.json` (T11 or the next catch-up).

## For later slices (put in `notes-B11.md`)

- **T11:** the routes, the problem codes and when to fall back to `MemberCaptured`; `members` on `GET /device`; the name only in memory; send `MemberLinked` after a sign-up; the window refusal.
- **B12:** mini-program orders are the CDP's own (`producer: genie-mini-program`); the POS must not send `channel: mini_program` (`Producer::dataErrors`).
- **B13:** `orders.member_id` for "orders by member"; the outbox's status for an operations view.
- **B15:** training orders queue nothing in `CdpOutbox::record`.
- **ADR-050:** a Conflicts line: "A member is one record on the order, linked by command, never personal data in the document. Linking after payment is allowed until the closing business day closes. Events to the CDP are built from the order after each command and queued in its transaction."

## Mismatches that need the CDP (or its contract) to change

1. **§7 says events already in the outbox are still delivered after `cdp` ends; `SetApiTenant` answers 403 `cdp_not_entitled` to `POST /events` too.** B11 parks them (see the decision).
2. **The prototype offers what the contract does not** (member QR, lookup by email or member number, vouchers, points earned on the paid screen, a staff allowance). C3 already leaves them out; any of them needs contract v0.10.
3. **No `totals.rounding`.** Not blocking: rounding is in `collected`, and `payments[].amount` includes it. If the CDP wants it apart, it is a v1 addition.
4. **No lookup by `member_id`.** A second device, a merged table or a reprint cannot show a linked member's name or tier, only "Member linked". Not blocking; a `GET /members/{id}` would fix it.
5. **The phone goes in the lookup's query string** (`GET /members/lookup?phone=`), so it lands in access logs on both sides. The POS route mirrors it for now; a `POST /members/lookup` in the CDP would keep it out of URLs.
6. **The CDP's own processing failures are invisible to the POS.** An event accepted (202) that later fails in `ProcessPosEvent` (e.g. `member_not_found` for an erased member) is the CDP's to alert on; the POS counts it delivered.

Not mismatches: `OrderVoided` v1 has no POS source (POS voids only unpaid orders), and the Keycloak client `genie-pos` already has the `cdp-api` audience.

## Decision for the user

- **Decision:** when a Tenant loses `cdp`, should the events it queued while entitled still reach the CDP, as contract §7 says?
- **Options:**
  - **(a)** Yes: the CDP lets `POST /events` through without `cdp` (a change to `SetApiTenant`).
  - **(b)** No: amend §7; the POS parks them, and drops them after 7 days.
- **Recommendation:** (a): those sales happened while the Tenant paid for the CDP, and members expect their points.
- **If you don't answer:** B11 parks them, retries hourly while parked, and gives up after 7 days with a critical log.
- **Details:** this map, "The outbox" and "Mismatches" 1.

## Checks before handing back

- `composer test` passes in `apps/pos`; `vendor/bin/pint --test` is clean. genie-auth's tests pass (`packages/genie-auth`). If `TenantDirectory` changed, the CDP's and the Dashboard's suites still pass (both use genie-auth): ask the coordinator before running them in a checkout another agent uses.
- The OpenAPI exports are refreshed (three new terminal routes, `members` on the device).
- `git status` lists only:
  - `apps/pos/**`;
  - `packages/genie-auth/**` (the token extraction);
  - `docs/plans/pos/notes-B11.md`;
  - `docs/adr/050-*.md` (the line above).
- **Never edit `apps/cdp`**; the tests read its contract in place.
- **The test database may be shared.** If the coordinator says a T-slice worker is running the backend on `genie_pos_testing_pos`, message the coordinator before your **first** test run ("B11: ready to run tests") and wait for the go-ahead.
- Don't touch `apps/pos-terminal` or `docs/plans/pos/plan.md`. Leave the untracked `apps/pos/CONTEXT.md` alone.
- **Migration 000012 reaches the dev `genie_pos` only through the coordinator,** after telling the user. No calls to the dev CDP from tests (`Http::preventStrayRequests()` in the new tests).
- Commit message for the coordinator: `feat(pos): B11, members through the CDP`.
