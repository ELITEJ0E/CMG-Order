# Notes for B11: members through the CDP

Worker notes. Map: [slice-B11.md](./slice-B11.md). After a compaction read this and the map before any code.

## State

- Baseline before B11: `composer test` in apps/pos 1314 passed (93040 assertions).
- Order of work: genie-auth token → domain (record, commands, reducer, document) → contracts and cases → server (migration, stores, outbox, client, routes) → tests → exports.
- DONE (all of the map): genie-auth `Genie\Auth\Tokens\ClientCredentialsToken` + `TokenUnavailable` (`TenantDirectory` uses it; constructor unchanged); domain (`OrderMember`, `Order::$member`, `OrderDocument` `member`, `OrderStatus::isSold()`, `OrderContext::membersOffered()`, the 3 commands, 3 rejection codes, reducer `member()` + merge rule, `App\Domain\Cdp\PosEvents`); contracts (schemas, README, every case file widened, `members.json`, 2 merge cases); server (migration 000012, `MemberCapture`, `CdpOutboxRow`, `App\Cdp\*`: `CdpClient`, `CdpAnswer`, `CdpUnavailable`, `CdpRefused`, `CdpProblems`, `LoyaltyProgrammeCache`, `MemberCaptures`, `CdpOutbox`, `DeliverCdpEvents`, `OutboxStatus`; `config/cdp.php`; `RequireCdp`; `MembersController`; routes; `DeviceIdentityResource` `members`; `pos:cdp-outbox` every minute, `pos:cdp-outbox-retry`, daily prune of `CdpOutboxRow`; `CommandProcessor` hooks and redaction); tests; exports.
- Tests: `tests/Support/FakeCdp.php`, `tests/Support/CdpContract.php` (the CDP's schemas read in place), Pest helpers `fakeCdp()`, `memberLinked()`, `memberCaptured()`; `tests/Feature/Terminal/MembersTest.php` (26), `tests/Feature/Terminal/CdpOutboxTest.php` (19; every event sent is checked against the CDP's schemas in `afterEach`), `tests/Feature/Cdp/CdpContractTest.php` (23), `tests/Unit/Domain/Cdp/PosEventsTest.php` + `cases.json` (13 cases, generator kept out of the repo), SchemaTest 000012, ContractTest route lists.
- Checks at handoff: apps/pos `composer test` 1428 tests, 1427 passed + 1 skipped (pre-existing), 0 failed; `vendor/bin/pint --test` clean (also over genie-auth's src and tests); genie-auth `vendor/bin/pest` 102 passed; apps/cdp 1798 tests, 2 failures, both the known Arch failures on main (`CheckDemoTenant`); apps/dashboard `php artisan test --parallel` 603 passed (its `composer test` stops first at pint on `tests/Unit/AiEngineBearerTest.php`, a committed file not touched here); `scramble:export` (terminal changed) and `--api=admin` (unchanged) run.
- Migration 000012 is NOT run on the dev `genie_pos`: the coordinator does that after telling the user.

## Decisions

- **ADR-050's Conflicts line is not written in `docs/adr/050-*.md`**: the brief limits edits to apps/pos, packages/genie-auth and these notes. The line is under "For later slices" below, for the coordinator.
- **The CDP sends 400 `invalid_request` for a bad body, not 422 `validation_failed`** (its `ApiProblem`s). So 400 maps to 502 `cdp_error` (a POS bug, as the map says), and any 422 passes through with its status, code and `errors`.
- **§7 decision default built**: on 403 `cdp_not_entitled` the outbox parks; `pos:cdp-outbox` moves parked rows back to pending at most hourly when the Tenant has `cdp` again; a row first queued more than 7 days ago becomes `failed` with a critical log.
- **The member's payload fields are required and nullable** (`first_name`, `email` in `MemberCaptured`), as `ReceiptRequested`'s `email` is: the schema lists them in `required`.
- **The two merge cases are in `cases/merge.json`, not `members.json`**: a case file has one `record` kind, and a merge is `order_merge`.
- **`PosEvents::orderCompleted(Order, Charges)` takes no `MemberRef`**: the member comes from `Order::$member`; a capture is `{"capture": "<command_id>"}` in the payload, replaced at send.
- **What a payment holds** subtracts the `payment` refunds' parts' amount AND rounding (the map said `refundedFrom`, the amount only): a cash payment paid back whole at the checkout then holds 0, as B10 pays back exactly what was collected. The cap on `collected` likewise uses the sale payments' rounding less those parts' rounding.
- **A re-sent `OrderCompleted` whose capture is already gone is not queued** (logged as a warning): the CDP keeps its earlier version, which made the member. Sending `member: null` would unlink the member in the CDP (`ApplyPosEvent::orderCompleted` replaces `member_id` with the newer version's). See "Mismatches".
- **No FormRequests**: the codebase has none, so `MembersController` validates inline (`$request->validate`), not `LookupMemberRequest` / `SignUpMemberRequest`.
- **`give_up_at` column on `cdp_outbox`** (not `created_at`): set to queued + 7 days, and to now + 7 days by `pos:cdp-outbox-retry`, so a retried row gets a fresh 7 days without rewriting when it was queued. Parked rows count toward it; `pos:cdp-outbox` fails parked rows past it.
- **The fingerprint** is sha256 of the `OrderCompleted` data without `order_version`, keys sorted recursively, computed in PHP (jsonb reorders keys, so the stored payload cannot be compared as text). A reprint, a receipt or anything that leaves the data unchanged queues nothing.
- **Events' request ID**: each batch gets a fresh UUIDv7 (`Context` would otherwise carry the device's request ID into the job).
- **`DeliverCdpEvents` holds an order's later rows behind an earlier one** that is pending in backoff, parked or failed; a `rejected` earlier row does not hold them. One run sends at most 20 batches of 100; the sweep picks up the rest.
- **A 401 on the events after a fresh token** backs off like a 5xx (it is the POS's configuration, logged as an error), rather than failing the rows.
- **A Tenant the directory says lost `cdp`**: the job parks its pending rows without calling the CDP. `TenantDirectoryUnavailable` leaves them for the next sweep.
- **The sign-up's 200 and 201** are documented as two responses by inline `@status` / `@body` doc comments on the two returns (Scramble ignores `@status` on the method's own docblock).
- **The outbox's `afterCommit` dispatch with `ShouldBeUnique`** (per Tenant, 10 minutes): rows committed while a run is going are sent by that run if it loops again, else by the sweep within a minute.
- **`CDP_URL` empty in phpunit.xml**: tests that talk to the CDP use `FakeCdp` (which sets `cdp.url` and `cdp.token_url`); any other test that completes an order for a Tenant with `cdp` queues a row that backs off with "not configured" and never reaches a live CDP.

## For later slices

- **ADR-050 Conflicts line** (for the coordinator to add, `docs/adr/050-*.md`): "A member is one record on the order, linked by command, never personal data in the document. Linking after payment is allowed until the closing business day closes. Events to the CDP are built from the order after each command and queued in its transaction."
- **T11 (app):** routes `GET /members/lookup?phone=`, `POST /members` (Idempotency-Key, body `phone`, `first_name`, `email`, `consent{sms,email,whatsapp}`, `staff_id`), `GET /loyalty/programme` (ETag / If-None-Match → 304). Codes: 403 `cdp_not_entitled` (hide the UI), 404 `member_not_found` (offer sign-up), 422 `invalid_phone` (CDP's) or `validation_failed`, 409 `request_in_progress` (retry same key), 503 `cdp_unavailable` (fall back to `MemberCaptured`), 502 `cdp_error`. `members` on `GET /device`. Keep the member's name and tier in memory only; send `MemberLinked` after a sign-up; `member_window_closed` once the sale's business day is closed; `members_not_offered` for a Tenant without `cdp`. Points shown only when the programme is `active` and `pos` is in `earn.channels`.
- **B12:** mini-program orders are the CDP's own; the POS never sends `channel: mini_program` (`PosEvents` always sends `pos`).
- **B13:** `orders.member_id` for "orders by member"; `cdp_outbox.status` / `last_error` for an operations view.
- **B15:** training orders must queue nothing: add the check at the top of `CdpOutbox::record`.

## What the Dart side (`pos_rules`) must follow

- Three new commands with schemas: `resources/contracts/sync/commands/MemberLinked.schema.json` (`order_id`, `member_id` uuid), `MemberUnlinked.schema.json` (`order_id`), `MemberCaptured.schema.json` (`order_id`, `phone` E.164 `^\+[1-9][0-9]{7,14}$`, `first_name` and `email` required but nullable, `consent{sms,email,whatsapp}` all required booleans).
- Three rejection codes: `members_not_offered` (checked before `order_not_found`), `member_window_closed`, `member_not_linked`.
- `member` on the order document, required, `null` or `definitions.schema.json#/$defs/member` (`member_id` uuid|null, `captured`, `command_id` uuid7, `linked_at`, `linked_by`); `order.schema.json` lists it after `split`.
- **Every case file's documents widened with `"member": null`**: all of `resources/contracts/sync/cases/*.json` and `resources/contracts/receipts/cases/receipts.json`.
- New `cases/members.json` (20 cases; context = `complete.json`'s plus `cdp: true`; a case may set `cdp: false`). New context key `cdp` (bool) → `membersOffered()`.
- `cases/merge.json`: two new cases (the target keeps its own member and the source's is dropped; a target with no member takes the source's capture); merge rule: `into.member ?? from.member`, the source's member becomes `null`.
- Reducer rules: a member command needs an open, held or sold order (`order_closed` otherwise); on a sold order, refused `member_window_closed` once its closing business day is closed; `MemberUnlinked` with no member is `member_not_linked`; a capture or link replaces whatever member the order had.

## Mismatches with the CDP (its code or contract would have to change; apps/cdp not edited)

1-6 as the map lists them (§7 vs `SetApiTenant` 403 on events, built as the default: park; prototype features outside the contract; no `totals.rounding`; no lookup by `member_id`; the phone in the lookup's query string; the CDP's own processing failures invisible to the POS). And:

7. **A re-sent `OrderCompleted` cannot keep a member the CDP made from a capture.** The 202 gives no `member_id` back, and a later version with `member: null` unlinks (`ApplyPosEvent::orderCompleted` replaces `member_id` with the newest version's). The POS therefore does not queue a re-send whose capture is already delivered and forgotten (logged as a warning): e.g. an overpayment paid back after a captured sale is not re-sent, so the CDP keeps the earlier `collected`. Fixes on the CDP side: return the `member_id` in the 202 result, or keep the member when a newer version has `member: null` and the older one created it.
8. **The CDP answers a bad body with 400 `invalid_request`, not 422 `validation_failed`.** The POS maps 400 to 502 `cdp_error` (a POS bug) and passes any 422 through.
