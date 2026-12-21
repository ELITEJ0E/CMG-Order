# POS channel API: orders from other channels, and the menu that goes with them (draft)

**Status: draft v0.2, 2026-12-18, for review with genie-backoffice. Not built and not frozen:** slice B12b builds the
order side (docs/plans/pos/slice-B12.md, Part B), and its exported OpenAPI document will sit beside this file as
`openapi.json`. The menu side uses the admin API as built in B4 (`apps/pos/resources/contracts/catalog-import.schema.json`).
Both decisions of slice B12b are answered (below). Full-suite HITL 2 (which outlet ID the Mini Program sends) must still
be settled first.

How the Mini Program Backend (genie-backoffice `apps/api`) gives the POS its menu, sends an outlet the orders it must
make, and learns what the outlet did with them. Delivery platforms, the Mobile App and a kiosk are not callers yet.

## Decisions (the user, 2026-12-18)

1. **Who owns the order.** A Mini Program order **paid at the outlet** (a QR pay-later table's rounds, a pay-at-counter
   pickup) belongs to the POS once a Counter's Device accepts it. It shows in the Orders queue under the channel Mini
   Program. This needs an ADR amending ADR-029 (decision 1 and decision 5 for these orders); B12b writes it. An order
   **paid online** stays the Mini Program Backend's, as ADR-029 has it.
2. **The menu.** There is one menu, and the Back Office's is the source of truth. The Back Office sends it into the POS's
   catalogue import (`POST /api/admin/v1/catalog/import`: an upsert by `code`, idempotent, never deleting). A Mini
   Program item and its POS item share a `code`; order lines carry it; sold-out (86) and kitchen stations follow it.

## Who owns what

- **An order paid online is the channel's** (ADR-029): its prices, payment, refund and the customer. The POS shows it on
  every Device at the outlet (Incoming, the Queue), records what staff did with it, and tells the channel. It never
  counts it in its sales or Z-reports and never reports it to the CDP; the Mini Program Backend does (ADR-029 d5).
- **An order paid at the outlet is the POS's from Accept** (decision 1). The POS bills it, takes the payment, links the
  member, counts it in its sales and Z-report, and reports it to the CDP. The Mini Program Backend marks it handed over
  and never takes payment for it or reports it, so exactly one of the two reports each order (ADR-029's consequence).
- **The POS owns the outlet's answers:** accepted or rejected (with a reason), and the kitchen's progress.
- **The Back Office owns the menu** (decision 2): items, categories, modifiers, prices, and each item's `code`. The POS
  owns the 86 state per outlet and channel, and the kitchen `station` it prints to, as far as the Back Office does not
  send one (see "The menu").

## Calling the APIs

Two APIs, two Keycloak clients, one pattern: a client-credentials token from the realm's token endpoint, audience
`pos-api`, sent as `Authorization: Bearer`.

| | Channel API (orders) | Admin API (menu) |
|---|---|---|
| Base | `/api/channels/v1` | `/api/admin/v1` |
| Client | `genie-mini-program` (the one it uses for the CDP, given the `pos-api` audience). A client sends only its own channel's orders | `backoffice` (the Back Office's service client, ADR-047; audience mapper `pos-api`), as notes-B3a records |
| Tenant | `Genie-Tenant-Id`: the Tenant the business belongs to, active with the `pos` entitlement; else 403 `pos_not_entitled` | the same header, checked the same way |
| Idempotency | every `POST` sends an `Idempotency-Key` (answers kept 72 hours); an order is also unique by its `external_id` | `POST` sends an `Idempotency-Key` too (B3b's convention); the import is idempotent by code besides |
| Tracing | `Genie-Request-Id`, echoed | the same |
| Errors | RFC 9457 problem+json with a `code`: 400 `invalid_request`, 401 `invalid_token`, 403 `pos_not_entitled`, 404 `order_not_found`, 409 (below), 422 `invalid_request` with `errors` by field, 503 `issuer_unavailable` | 400 `invalid_request` (the header), 401 `invalid_token`, 403 `pos_not_entitled`, 422 with `errors` at JSON paths, 503 `service_unavailable` |
| Limits | | rate limit per Tenant |
| Amounts | integer sen; times UTC ISO 8601 with milliseconds | integer sen |

Tokens are short (5 minutes in staging): fetch a new one when the old nears its end; do not store the secret outside the
Mini Program Backend's server config. Which client the Mini Program Backend uses for the admin API (`backoffice`, or
`genie-mini-program` given the admin audience) is open question 2.

## The menu

### What the Back Office sends

`POST /api/admin/v1/catalog/import` with one JSON document, the whole menu every time. The schema is
`apps/pos/resources/contracts/catalog-import.schema.json`. Sections the Back Office sends: `categories`,
`modifier_groups` (with `options`) and `items` (with their `modifier_groups` links). Records are matched by `code`;
a record's place in its list is its sort order; a list given for an item's `modifier_groups` replaces the item's.

| Record | Needed (the schema's `required`) | Code |
|---|---|---|
| category | `code`, `name`; `group` is the menu rail's heading | `^[A-Z0-9][A-Z0-9-]*$`, up to 20 |
| modifier group | `code`, `name`, `full_name`, `min`, `max`, `slot` (1–4, the popup column), `options` | as above |
| option | `code` (unique within its group), `name`, `price` (sen); `is_default`, `takes_quantity` | as above |
| item | `code`, `category` (a category code), `name`, `price` (sen); optional `subcategory`, `description`, `size`, `station`, `daypart`, `badge`, `combo_contents`, `modifier_groups[{group, required, defaults}]`, `active` | as above |

- **Beyond items, the import needs categories and modifier groups.** Every item names a category, and every modifier
  link names a group, so a menu that sends items alone is refused. Groups need the POS's `full_name` and `slot`, which
  the Mini Program may not have (open question 5).
- **Stations.** `station` is a free string (up to 50) on the item: the kitchen station its tickets go to. The Back
  Office sends it if it holds one; an item without one prints at the Device's default station. Nothing else in the import
  sets a station, and the printer for a station is a Device setting (open question 6).
- **Availability per channel is not part of the menu.** The import's `outlets[].availability` is set exactly: sending a
  row for an item resets every channel left out of it to available, so a row naming only `mini_program` would switch
  the POS, Kiosk and Mobile App back on. **The Back Office does not send `availability`.** The 86 state is the POS's: staff
  set it per channel at the Counter, and it reaches the Mini Program through the feed ("Availability"). Changing one
  channel from the Back Office would use the admin API's `PATCH outlets/{outlet}/availability/{item}`, not the import
  (open question 7).
- **Not sent: outlets, discounts, reasons, tender options, floor.** They are the POS's own (settings, discounts,
  tables) or not the menu. Leaving a section out leaves its records untouched and unreported.
- **Retiring an item** is `"active": false` (the record stays, off every Device). Leaving it out of the document does
  not retire it (below).
- **Not carried today:** item images, outlet price tiers (one price per item per Tenant: the POS stores no per-outlet
  price), Popular (computed). Open question 4 asks whether the Mini Program needs per-store prices.
- Limits: 500 categories, 1000 modifier groups (100 options each), 10 000 items (20 modifier links each).

### The code

Each Back Office menu item gets a stable `code` (and each category, modifier group and option, which the import also
matches by code).

- Made once, kept once set: never recomputed from the name, never reused for another item, never changed by a rename.
  The POS matches by code, so a renamed code is a new item and the old one is reported `missing`.
- The shape the POS takes: upper-case letters, digits and hyphens, starting with a letter or digit, up to 20
  (items and groups: `BUR-001`, `MOD-003`; an option's code is unique within its group only).
- Unique across the Tenant's menu (the POS rejects the whole document if two items share a code).
- Where the Tenant already has a POS menu (the demo seed, or items made in the POS's admin API), the Back Office's code
  for the same dish must equal the POS's: the import then updates that item instead of making a second one. Open
  question 3 asks how existing menus are matched.

### When it sends

The Back Office sends the **whole menu**, never a delta, so any import is the menu as it now stands and the newest one
wins.

- **On each change:** after a menu change is saved, one import is queued for the Tenant. Changes made close together are
  coalesced into one import of the latest menu. Imports for a Tenant go one at a time, in order.
- **On demand:** a "Publish to POS" action for staff (first set-up, or after an error), and it is the same call.
- Sending again is always safe: unchanged records are reported `unchanged`, change nothing, and do not make Devices
  re-read the catalogue.
- A menu change reaches every Device at the Tenant's outlets by the POS's catalogue version, so staff see it on their
  next sync, not instantly.
- Retry a 503 or a network failure with backoff; do not retry a 422 until the menu is fixed.

### What the POS answers

**200** (the import is applied in one transaction, or not at all), per section sent:

```json
{
  "categories": { "created": [], "updated": ["BUR"], "unchanged": ["PIZ"], "missing": ["DRK-OLD"] },
  "modifier_groups": { "created": [], "updated": [], "unchanged": ["MOD-001"], "missing": [] },
  "modifier_options": { "created": [], "updated": [], "unchanged": ["MOD-001/MOD-001-01"], "missing": [] },
  "items": { "created": ["BUR-014"], "updated": [], "unchanged": ["BUR-001"], "missing": ["PIZ-009"] }
}
```

(Keys are codes; `modifier_options` as `GROUP/OPTION`; `missing` is sorted.)

- **`missing`** is every record the POS holds for the Tenant that the document did not name. The POS deletes nothing and
  changes nothing about it: it stays on every Device. The Back Office must handle it:
  - a missing record that the Back Office retired or removed: send it again with `"active": false`, so it leaves the
    Devices;
  - a missing record the Back Office never had (an item made in the POS's admin API): it is the POS's only. The Back
    Office shows staff the list, and either adopts it into its menu (with the same code) or leaves it; it must not
    treat it as an error.
  - Neither case fails the import.
- **422** with `errors` by JSON path (for example `items.4.category`): the whole document was refused and nothing was
  written. The Back Office keeps the error, shows staff the paths, and holds the previous menu as the POS's.
- **403** `pos_not_entitled`: the Tenant has no POS. **503**: try again later.
- The answer does not say how long Devices take to see a change.

## Endpoints (the channel API)

### `POST /orders`: an order the outlet must make

Send it once placed: paid orders once the customer has paid; orders to be paid at the outlet (decision 1) at once, as
`unpaid`.

```json
{
  "external_id": "0193a8f2-5c1e-7b3a-9d40-3f2e1a0b9c77",
  "outlet_id": "9c1d4e2a-0000-4000-8000-000000000001",
  "display_number": "M-2291",
  "type": "pickup",
  "table_name": null,
  "placed_at": "2026-12-18T06:17:00.000Z",
  "due_at": "2026-12-18T06:45:00.000Z",
  "call_name": "Daniel L.",
  "note": "",
  "lines": [
    {
      "line_id": "1",
      "item_code": "BUR-001",
      "name": "Classic Burger Combo",
      "quantity": 2,
      "options": [
        { "group_code": "MOD-003", "option_code": "MOD-003-02", "name": "Onion Rings", "quantity": 1 },
        { "group_code": "MOD-004", "option_code": "MOD-004-01", "name": "Coca-Cola", "quantity": 1 }
      ],
      "note": "No pickles",
      "unit_price": 2470,
      "net": 4940
    }
  ],
  "totals": { "subtotal": 4940, "discount": 0, "service_charge": 0, "tax": 296, "total": 5236 },
  "payment": { "status": "paid", "method": "tng_ewallet", "label": "Touch 'n Go eWallet" }
}
```

| Field | |
|---|---|
| `external_id` | the channel's ID for the order (≤ 64), unique per channel and Tenant |
| `outlet_id` | the POS's outlet ID (HITL 2) |
| `display_number` | what staff and the customer call it (≤ 20) |
| `type` | `pickup` (the Mini Program's pick up and takeaway), `delivery`, `dine_in` (dine in and eat in) |
| `table_name` | for `dine_in`: the table as the QR names it; the POS links it to its table of that name, if any |
| `placed_at`, `due_at` | when it was placed; when it is wanted (pickup time, rider arrival), or null |
| `call_name` | the name to call out (≤ 30), or null. Never a phone number, an email or an address |
| `note` | the order's note (≤ 500) |
| `lines` | 1–100: `line_id` (the channel's, ≤ 64, unique in the order), `item_code` (the menu item's `code`, required), `name` (≤ 100), `quantity` (1–99), `options` (`group_code` and `option_code` as the menu import's, `name` ≤ 100, `quantity` 1–9), `note` (≤ 200), `unit_price` and `net` as the channel priced them |
| `totals` | as the channel priced the order; shown, never recomputed while the channel owns it |
| `payment` | `status` `paid` or `unpaid`; `method` and `label` as the channel names them (null for `unpaid`) |

- **201** with the order as the POS has it (below). It appears in Incoming on every Device at the outlet at once, or is
  accepted at once when the outlet has auto-accept on for the channel.
- **200** with the stored order, unchanged, for an `external_id` sent before (whatever the body says).
- **422** `outlet_not_found` (not the Tenant's outlet, or closed down).
- A line whose `item_code` the POS does not have (the menu not yet published, or the item retired) is not refused: it
  comes back `matched: false` and prints at the Device's default station. On an `unpaid` order, Accept needs every line
  matched (see "Paying at the outlet").

### `POST /orders/{external_id}/cancel`

`{ "reason": "Customer cancelled" }` (≤ 200). The channel gives up on an order it owns (the customer cancelled, nobody
accepted it in time) and refunds it itself. Applied while the order is `new` or `accepted`, whatever the kitchen has
done; the Devices take it off Incoming and the Queue. **200** with the order; again: 200 unchanged. **409**
`order_collected` once collected, `order_rejected` once rejected (nothing to cancel), `order_adopted` once the POS
owns it (decision 1: staff void it at the Counter).

### `GET /orders/{external_id}`, `GET /orders?open=1`

One order as the POS has it; or the channel's orders still open (`new`, or accepted and not collected) at every outlet
of the Tenant, to start the feed again.

### `GET /changes?cursor=&limit=`

What the outlets did, in order, numbered without gaps per Tenant and channel. No `cursor`: from the oldest kept.
`limit` 1–500, default 100.

```json
{
  "changes": [
    { "number": 41, "type": "channel_order", "order": { "...": "the order, as below" } },
    { "number": 42, "type": "availability", "availability": { "outlet_id": "…", "item_code": "BUR-001", "available": false } }
  ],
  "cursor": "…",
  "has_more": false
}
```

Changes are kept 14 days. A cursor older than that: **410** `cursor_expired`; start again from `GET orders?open=1` and each
outlet's availability. Poll every 5–15 seconds; the POS pushes nothing.

### `GET /outlets/{outlet_id}/availability`

Every item of the outlet and whether the outlet sells it on the Mini Program now:
`{ "data": [{ "item_code": "BUR-001", "available": true }] }`. The codes are the menu's.

## The order, as the POS answers it

The request's fields, plus:

| Field | |
|---|---|
| `id` | the POS's ID for it |
| `owner` | `channel` (paid online) or `pos` (adopted: decision 1) |
| `status` | `new` (in Incoming), `accepted`, `rejected`, `cancelled` (by the channel) |
| `kitchen_status` | null until accepted; then `new`, `preparing`, `ready`, `collected` |
| `kitchen_status_at` | when it reached its kitchen status |
| `reject_reason` | the reason staff picked: the outlet's list (Item sold out, Too busy to prepare, Closing soon, Other) |
| `accepted_at`, `rejected_at`, `cancelled_at`, `cancel_reason` | |
| `pos_order_id` | for an order the POS owns: its POS order |
| `lines[].matched` | whether `item_code` is one of the POS's items (it then goes to that item's kitchen station) |
| `revision` | rises with every change |

How it moves:

```
new ──accept──▶ accepted (kitchen: new ▶ preparing ▶ ready ▶ collected)
 │                 │            collected ▶ ready only by staff's Undo
 ├──reject──▶ rejected
 └──channel cancel (new or accepted, not collected, not adopted)──▶ cancelled
```

Staff accept or reject on any Device at the outlet; the first answer stands. **Ready** is when the channel tells the
customer the order is ready; **collected** closes it. A rejected order is the channel's to refund and explain (an
`unpaid` one has nothing to refund). The POS never times an order out.

## Items and 86

A line's `item_code` is the menu item's `code`, which is also the POS item's. The line goes to that item's kitchen
station. The POS's 86 for the Mini Program follows the same code: `availability` changes in the feed, and
`GET /outlets/{id}/availability`. The Mini Program hides or greys an item the POS has switched off for the Mini Program at
that outlet. The Mini Program has no switch of its own for it once the menus are one (open question 7).

## Paying at the outlet (decision 1)

An order the customer pays **at the outlet** (a QR pay-later table's rounds, a pay-at-counter pickup) is sent `unpaid`.
A Device's Accept adopts it:

- the POS opens its own order (a table's rounds join the table's bill; a pickup is a takeaway awaiting payment), with the
  lines matched by code and priced from the POS's catalogue, which is the Back Office's menu;
- it takes the Counter's usual way from there: bill, split, member, payment at the Counter, the Z-report, the report to
  the CDP, all as for any POS order;
- the order shows in the Orders queue under the channel Mini Program;
- the feed returns the order as `accepted` with `owner: pos` and its `pos_order_id`, and goes on carrying its kitchen
  status, so the Mini Program can tell the customer. The Mini Program Backend marks the order **handed over**: it never
  takes payment for it, never refunds it and never reports it to the CDP.
- a line whose code the POS does not have cannot be adopted: the Device rejects the order with a reason.

If the menu is published, an `unpaid` order's lines always match. If prices differ between what the customer saw and the
POS's catalogue (a menu published after the order was placed), the POS charges its own and staff see the difference at
Accept; B12b settles how it is shown.

## What genie-backoffice builds

Menu:
1. A stable `code` on each menu item, category, modifier group and option, kept once set (open questions 1 and 3).
2. A publisher of the whole menu to `POST /api/admin/v1/catalog/import`, on each change (coalesced) and on demand,
   with the `backoffice` client's token for audience `pos-api` and the Tenant's ID in `Genie-Tenant-Id`.
3. Handling of the answer: record `missing`, retire what it removed with `active: false`, keep a 422's paths for staff.
4. Hiding items the POS has switched off for the Mini Program, from the feed's `availability` changes.

Orders:
5. The `genie-mini-program` client's tokens for audience `pos-api`; the business's Tenant ID; each store's POS outlet ID.
6. An outbox to `POST /orders` (and the cancel), retried with backoff; a 200 on a repeat is done. `unpaid` orders are sent
   when placed.
7. A poller of `GET /changes`, a cursor per Tenant: accepted → the customer's progress; rejected → for a paid order void
   and refund through its gateway, then tell the customer the reason; ready → notify the customer; collected → close.
8. Its own acceptance window, cancelling (and refunding) paid orders not accepted in time.
9. For orders paid at the outlet: a handed-over state, never paid, refunded or reported by the Mini Program Backend.

## Open for genie-backoffice

1. How does a `menu_item` get its `code`: made by the Back Office at creation, typed by staff, or derived? Can it make
   one for every existing item and keep it unique across the Tenant?
2. Does the Back Office use the `backoffice` client for the admin API (the POS's plan), or the Mini Program Backend's
   `genie-mini-program` client? Where does each secret live?
3. A Tenant may already have POS items (the demo seed, items made in the POS's admin API). How are the two menus matched
   by code the first time, and who wins on a clash of name or price?
4. Does the Mini Program need prices that differ by store (the POS holds one price per item per Tenant)? How are
   `menu_item` store overrides used today?
5. What does the menu hold for a modifier group: `min`, `max`, a `full_name`, a column (`slot`, 1–4), required, defaults?
   If some are missing, who supplies them?
6. Does the Back Office know an item's kitchen station? If not, who sets it, and where?
7. With one menu, does the Back Office's per-store item switch stay (it would become a switch on the POS's `mini_program`
   availability via the admin API's availability PATCH) or go? Does its store `receive_order` switch matter to the POS?
8. Where does a menu change get saved so it can trigger a publish, and can it coalesce changes made together?
9. Can the Mini Program Backend send an `unpaid` order when placed, and later mark it handed over from the feed's
   `owner: pos`? Does `pay_at_counter` (off by default) become what sends `unpaid`?
10. Which outlet ID does the Mini Program send (HITL 2: recommended, the store's `store_id` set to the POS's outlet ID)?
