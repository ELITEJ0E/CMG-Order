# Slice map: the Dart catch-up to B4b and B14c

*The coordinator's map, 2026-12-15. Work in `/Users/bx.chiew/dev/work/genie-suite-pos`, `apps/pos-terminal` only.
After a compaction, read your notes ([notes-catchup-B4b-B14c.md](./notes-catchup-B4b-B14c.md)) and this map before any code.*

## Goal

The app and `pos_rules` follow the backend's contracts at HEAD (B4b 58906301, B14c 91215bf7, B16 5bd96de0) instead
of the snapshot at 1187c728, so the tablet can talk to today's server. One batched catch-up (the 2026-12-14 usage
review): no per-slice catch-ups.

## Read, in this order

1. [slice-B4b.md](./slice-B4b.md) "The Dart side" (lines 144–156) and [notes-B4b.md](./notes-B4b.md) "For the Dart
   side" (lines 78–92): the B4b work, item by item.
2. [notes-B14c.md](./notes-B14c.md) "For later slices", its **T17** bullet only (line 142 on).
3. [notes-B16.md](./notes-B16.md) "For later slices", its last bullet: nothing changes on the Dart side.
4. [code-index.md](./code-index.md) §2 (pos-terminal: lib, pos_rules, terminal_api, codegen, tests) for places.

## Scope

**B4b (whole):** regenerate `terminal_api` from `apps/pos/resources/contracts/terminal/openapi.json`
(`CatalogTenderOptionResource`, `CatalogResource.tenderOptions`) and the Hungry House catalogue fixture;
`Catalog.tenderOptions` → `TenderOptions` replacing T6's built-in list (`features/checkout/domain/tender_options.dart`,
drop `_fixed`); payment drafts carry `providerName`; `PaymentTaken` and the payment document gain `provider_name`; the
Paid card shows `provider_name`; in `pos_rules`, `PaymentTaken.providerName` with its pairing rule (`invalid_command` at
`payload.provider_name`), the three flags (`provider_unknown`, `provider_inactive`, `provider_not_offered`) through
`ReducerContext.tenderOption(code)`, the case context's `tender_options` (`offered` defaults to true),
`tender-options.json` in the runner (after the existing files in `SyncCases`), and the receipt's `provider` from the
name. An outbox envelope stored before the change reads a missing name as null.

**B14c (storage only; display is T17's):** the app stores and reads without error what B14c's feed and snapshot now
carry: `tax_invoice` records with `status` `declined` (never numbered; a `problem` with its code, `errors: []`) and
`cancelled`; `credit_note` records (`CN-…`, `refund_id` null) referencing an invoice; several invoice records under one
`order_id` (a re-issue makes a new record). `TaxInvoiceStore` keys an order's documents by `order_id` and offers the
newest that is neither cancelled nor credited. No new screen and no new copy: T17 shows "Not issued", the RM 10,000
hint and the rest. `pos_rules`' schema test follows `sync/tax-invoice.schema.json` (status enum widened).

**Unpin:** `pos_rules` reads the contracts in place again (`../../../pos/resources/contracts`), with no
`POS_CONTRACTS`. The snapshot in the scratchpad stays for reference until this commits.

## Calls (with why)

1. **Drift:** if any stored shape changes (the payment document, tax-invoice records), raise the schema to v5 with a
   migration step and a schema dump, as T7a did for v4; an unchanged shape needs no new version. Record which.
2. **Tender options offline:** the catalogue is stored by ETag (T4), so tender options come from the stored catalogue
   offline; with no catalogue yet, the checkout shows no card or e-wallet choices rather than a built-in list (the
   Back Office owns the list, decided 2026-12-14).
3. **A provider the catalogue no longer offers** on a stored order still shows its `provider_name` (the name as sold),
   never a lookup that can fail.

## Tests

- `pos_rules`: `fvm dart test` in place (no `POS_CONTRACTS`), every case file passing including `tender-options.json`;
  `fvm dart analyze` clean. Record the new count (2414 pass, 12 skipped at the snapshot).
- The app: `fvm flutter analyze` clean, `fvm flutter test` passing (534 before). Tests for: tender options from the
  catalogue (and none without one), `provider_name` on a payment and on the Paid card, a stored pre-change envelope,
  a declined and a credited invoice stored and the order's current invoice chosen.
- Goldens: the checkout's tender tabs and the Paid card must not change unless a name changes; regenerate only those
  that do, and say which.

## Checks before handing back

The full runs above once at the end; `git status` lists only `apps/pos-terminal/**` and your notes file.
