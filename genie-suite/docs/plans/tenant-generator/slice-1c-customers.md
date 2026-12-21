# Slice 1c: the Demo Tenant name, and customers (slice map)

Why: the user narrowed the goal to the peak-hour graphs (plan.md, decision 8). The CDP's Ordering Habits graph counts only Members' orders, so the Demo Tenant needs customers. The user also renamed Synthetic Tenant to Demo Tenant (decision 6).

Scope: work only in `tools/tenant-generator/`, the root `.gitignore` (one line) and this folder's docs. Slice 1's and 1b's maps still hold for everything not changed here. They are history, so don't edit them, `findings.md` or the notes files of earlier slices.

Keep the data **plausible, not exact** (decision 8). The aim is the fewest new knobs that give a believable Members' hour graph.

## 1. Rename Synthetic Tenant to Demo Tenant

- **Format name:** `genie.synthetic-tenant` becomes `genie.demo-tenant`. `format_version` stays `0.1`, since nothing reads the format yet.
- **Output folder:** the default `--out` becomes `<repo root>/.demo-tenants/<archetype>`. In the root `.gitignore`, `/.synthetic-tenants/` becomes `/.demo-tenants/`.
- **Code:** every class, message, docblock, test name and README line in `tools/tenant-generator` uses "Demo Tenant", for example `InvalidSyntheticTenant` → `InvalidDemoTenant`. The core's public API keeps its other names; record each renamed one in your notes, since slices 2–4 will call them.
- **Check:** `grep -rniE "synthetic" tools/tenant-generator --exclude-dir=vendor` is empty.

## 2. Customers

**Archetype.** Add a required block at the top level, after `business`:

```yaml
customers:
  count: 400          # how many customers the Tenant has, across its outlets
  order_share: 0.30   # the share of completed orders that carry a customer_ref
```

- `count` is an integer of at least 1.
- `order_share` is from 0 to 1.
- Validation follows the same style as the other blocks.
- Getters: `customerCount()` and `customerOrderShare()`.
- Values for the five Archetypes:

| Archetype | count | order_share |
|---|---|---|
| kopitiam | 400 | 0.30 |
| cafe | 300 | 0.40 |
| bubble-tea | 600 | 0.45 |
| family-restaurant | 1500 | 0.35 |
| mamak | 300 | 0.15 |

The plan's Archetype example gets the block too.

**`customers.jsonl`.** One customer per line, in `customer_ref` order:

```json
{"customer_ref":"cus-0001","name":"Nur Aisyah binti Rahman","phone":"+60123456789","joined_on":"2024-05-17"}
```

- `customer_ref` is `cus-` plus 4 digits, or more when the count needs them.
- `name` and `phone` come from Faker `ms_MY`, reseeded per customer from the stream `customer:{customer_ref}`. The phone is a Malaysian mobile in E.164 form, and phones are unique within the file: redraw on a clash, deterministically.
- `joined_on` is drawn from the same stream, uniformly between the earliest outlet's `opened_on` and **2024-12-31**. It must not depend on the period, so the stream-independence test still holds.
- `generate` fails with a clear message when `period.from` is on or before 2024-12-31, because the customers would join after ordering. Note this in the README.

**Orders.**
- A **completed** order gets a `customer_ref` with probability `order_share`. A voided order keeps `null`.
- The draw uses a **separate stream**, `customers:{outlet_ref}:{business_date}`, consumed in order sequence. Every other field of every order then stays byte-identical to slice 1b's output. Check this: compare 1b's orders with the new `customer_ref` set back to `null`.
- **Picking a customer:** Zipf with `s = 0.8` over a fixed shuffle of all customers. Draw the shuffle once per generation from the stream `customers`, so a few regulars order often. Put the constant in the core with a comment. It is not an Archetype key.

**`expected.json`.** Each row gains `customer_orders`: completed orders with a `customer_ref`. Put it after `voided`.

**Manifest.** `files` gains `customers` (`path`, `rows`, `sha256`), placed after `menu_items`. Update `Schema`, the Writer, the Reader (`->customers(): iterable<array>`) and the plan's manifest example.

**Verification.** Add these checks:
- `customers.jsonl` key order;
- unique `customer_ref` and unique `phone`;
- `joined_on` is a date;
- every order's `customer_ref` is `null` or names a customer;
- a voided order has `null`;
- `business_date` ≥ the customer's `joined_on`;
- `customer_orders` is recomputed.

**Plan.** In `plan.md`'s format section, add a **customers.jsonl** part, `customer_orders` in the expected.json example, and the manifest's `customers` entry. The orders bullet on `customer_ref` was already updated by the coordinator. Add one Log line for this slice.

**`archetypes` command.** Add a row `Customers`, showing for example `400 · 30% of orders`.

## Tests

- **Existing tests:** they keep passing. Regenerate the snapshot, renamed if needed to stay `kopitiam-42-2026-11-30-7.manifest.json`, and check that only the orders, customers and expected hashes and the archetype sha256 move.
- **Determinism and stream independence:** both now include `customers.jsonl`.
- **Every bundled Archetype** (the existing dataset), 28 days:
  - the share of completed orders with a customer is within ±0.03 of `order_share`;
  - the top 10% of customers by order count place at least 25% of customer orders;
  - every `customer_ref` used exists.
- **Verify rejects:**
  - an order naming an unknown customer;
  - a duplicate phone;
  - a customer order dated before its customer's `joined_on`.
  
  Re-hash the file for each, so only the new check catches it.
- **Archetype validation:**
  - `customers` missing;
  - `order_share` above 1;
  - `count` of 0.
- **`generate`:** refuses a period that starts on or before 2024-12-31.

## Done when

- `cd tools/tenant-generator/core && vendor/bin/pest` and `cd tools/tenant-generator && vendor/bin/pest` both pass, with no deprecation output.
- For each Archetype, 7 days ending 2026-11-30: `generate` and `verify` pass. Note each run's summary line in `notes-slice-1c.md`.
- The `synthetic` grep from section 1 is empty.
- 20 outlets × 365 days still runs with flat memory. Note the time.
