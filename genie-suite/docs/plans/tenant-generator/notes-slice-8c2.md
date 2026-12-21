# Slice 8c2 notes: payments by order type

Plan: [plan.md](plan.md), row 8c2. Follows [notes-slice-8c.md](notes-slice-8c.md). **State: built, uncommitted** (2026-12-16, on
`8046ff36`, slice 8d). Test output: [notes-slice-8c2-output.txt](notes-slice-8c2-output.txt). `core/` is `tools/tenant-generator/core/`.

## Results

- **Other Archetypes byte-identical:** 72 of 72 hashes match. With the core changed and the YAML not yet, hungry-house's 12 matched too.
- **Suites:** core 315 passed (42 s, 220 MiB resident), CLI 24, the extractor's file 38, the CDP's `DemoTenantSeederTest` 14.
- **Extractor:** run twice, the second changed nothing; only `payment_mix` moved in `hungry-house.yaml`, and the catalogue has no diff.

**hungry-house against its baseline**, 28 days at seed 42. Each run's `orders.jsonl` was read line by line side by side, every field of every order
compared, then the same for `expected.json`'s outlet-days; the other three data files were compared byte by byte (`cmp`). The script is
`/private/tmp/claude-502/s/451156139277/scratchpad/cmp8c2.py`, the two runs `hh-full-before` and `hh-full-after` in `slice-8c2-before/`.

- **`orders.jsonl`:** 282,591 orders, 208,512 of them identical. In the rest only the payment's `method` (74,079), and its `amount`, `rounding` and
  `collected` (the same 19,389 each) differ, by 2 sen at most.
- **`expected.json`:** only `rounding` and `collected` differ, on 1,972 of 2,184 outlet-days, by 17 sen at most; `collected − rounding` is equal on each.
- Outlets, menu and customers: the same bytes. `verify` passes.

| Completed orders, %: card / e-wallet / cash | Generated | EIOS |
|---|---|---|
| **`dine_in`** | **40.0 / 40.2 / 19.8** | **40.3 / 39.4 / 20.3** |
| pos | 40.1 / 40.1 / 19.8 | 40.3 / 39.4 / 20.3 |
| qr | 39.5 / 40.5 / 19.9 | 40.0 / 38.8 / 21.2 |
| mini_program | 40.6 / 39.8 / 19.7 | 40.3 / 40.3 / 19.5 |
| kiosk | 39.6 / 40.4 / 20.0 | 41.4 / 38.8 / 19.8 |
| **`takeaway`** | **39.1 / 42.0 / 18.9** | **39.0 / 41.8 / 19.2** |
| pos | 39.1 / 41.8 / 19.1 | 39.2 / 42.0 / 18.9 |
| qr | 39.8 / 41.7 / 18.5 | 36.8 / 42.3 / 20.9 |
| mini_program | 38.4 / 43.4 / 18.3 | 40.6 / 41.0 / 18.3 |
| kiosk | 38.6 / 42.2 / 19.2 | 39.9 / 41.0 / 19.1 |
| **`delivery`**, and each platform | **0 / 100 / 0** | **0 / 100 / 0** |

- **Rounding:** 0 on all 170,065 e-wallet and 73,466 card orders. The 36,261 cash orders follow the 5-sen rule, −2 to +2, with no exception. Voided
  orders have none.
- **Average ticket** RM 82.1553 (was 82.1554). **Completed orders a day** 9,992.6, unchanged. **Collected a day** RM 820,943.15 (was 820,943.30),
  from RM 654,406.97 to 1,071,382.59. Rounding in all: −346 sen (was 74).

**Different from the plan below:** the flat-against-nested payment test is in `DeliveryTest`, not `ChannelsTest`. `plan.md`'s log has no 8c2
entry: it is the coordinator's. **Not done:** the Python isn't linted (no ruff in data-pipeline's environment).

## What EIOS has

Queried on dev, read-only, over the same 84,093 food orders as every other measured field. Each has one payment line.

| | Card | E-wallet | Cash | To be written |
|---|---|---|---|---|
| `DINE_IN` (44,440) | 40.34% | 39.36% | 20.30% | `{ card: 0.40, ewallet: 0.40, cash: 0.20 }` |
| `TAKEAWAY` (11,337) | 38.98% | 41.85% | 19.18% | `{ card: 0.39, ewallet: 0.42, cash: 0.19 }` |
| `DELIVERY` (28,316) | 0 | 100% | 0 | `{ ewallet: 1.00 }` |

By channel, each figure is within 2.2 points of its order type's, so a mix per channel would add nothing. Weighed by `order_type_mix`,
the three give card 26.3, e-wallet 60.7, cash 13.1: today's 27 / 60 / 13 is the same mix, rounded once.

## What the draws do

`DayOrders::order()` draws each order's type, basket, void, **payment method** and completion time, in that order, from the
outlet-day's one `orders:` stream. So how many draws the method takes matters to every later order of the day.

- **`Draw::weighted` takes exactly one draw whatever the mix, one method included. Keep it so.** The method of a delivery is still drawn,
  and is always `ewallet`. This differs on purpose from `Channels`, which skips a one-channel mix: that has a stream of its own.
- Skipping it would move every later draw of the outlet-day by one after each delivery: other order types, baskets, voids and
  channels, for no gain.
- **A flat mix** gives the same array to the same single draw, so the other six Archetypes' files can't change.
- **hungry-house:** the same random number meets a different mix, so only an order's method changes, and with it `rounding`, `collected` and the
  payment's `amount`. Its type, lines, void, times, channel and customer stay as they are. Inferred from the code; step 5 proves it.

## Baselines

**8c's still apply.** Generated again at `cd8680bb`: all 72 hashes of the other six (seeds 42 and 7, 28 days) equal 8c's. The commits since
8c don't touch the generator or the extractor. hungry-house is new since 8c's YAML, so it has its own:

```sh
B=/private/tmp/claude-502/s/451156139277/scratchpad/slice-8c-before      # generate.sh, and before/SHA256SUMS for the six
N=/private/tmp/claude-502/s/451156139277/scratchpad/slice-8c2-before     # before/ (equal to the above), before-hungry-house/
$B/generate.sh $N/after && diff $B/before/SHA256SUMS $N/after/SHA256SUMS | head -n 20        # must print nothing
$B/generate.sh $N/after-hungry-house hungry-house                        # then compare expected.json, as below
```

hungry-house's manifests now: `fd468e6cd298d958` (seed 42), `3cc01311152ddbb4` (seed 7).

**What should stay close**, 28 days:

| | Seed 42 | Seed 7 | After |
|---|---|---|---|
| Completed orders (a day), voided | 279,792 (9,993), 2,799 | 279,453 (9,981), 2,811 | equal |
| Orders with a customer | 55,117 | 55,355 | equal |
| Net, service charge, tax (sen) | 2,021,390,840, 106,984,262, 170,266,064 | 2,014,326,510, 106,524,262, 169,661,457 | equal |
| Rounding, all orders (sen) | 74 | 3,103 | changes, still within a few thousand |
| Average ticket | RM 82.1554 | RM 81.9642 | within 0.1 sen |
| Collected a day: mean | RM 820,943.30 | RM 818,041.19 | within RM 5 |
| Collected a day: lowest, highest | RM 654,406.66, 1,071,382.37 | RM 651,647.75, 1,068,424.36 | within RM 5 |

The test to pass: over the 2,184 outlet-days of `expected.json`, only `rounding` and `collected` differ, and `collected − rounding` is
equal on each.

## Order of the edits

1. Core tests, failing first.
2. `Archetype`: `PAYMENT_METHODS`; `readChannelMixes` becomes `readMixes`, for both keys; `paymentMixOf()`; the docblocks.
3. `DayOrders`: `paymentMixOf($orderType)`, with a comment on why it always draws.
4. `generate.sh` and the diff, before the YAML changes: the six, and hungry-house, must match.
5. Extractor tests, failing first; then `archetype.py` and the script. Write twice: the second run changes nothing, the catalogue has no diff,
   and only `payment_mix` moves in `hungry-house.yaml`. Regenerate hungry-house's snapshot only, then compare `expected.json`.
6. Docs: the README, `plan.md`'s Archetype section, `hh-eios-map.md` :79.
7. The hashes again; the core and CLI suites and the extractor's tests, into `notes-slice-8c2-output.txt`.

`ArchetypesCommand` needs no change: it prints `paymentMix()`, which becomes the mix of all orders. `Verification` checks rounding
order by order, so it needs none either. `Generator::VERSION` stays 0.2.0: no registered Demo's files change.

## Signatures

```php
public const PAYMENT_METHODS = ['card', 'ewallet', 'cash'];
/**
 * A mix for every order type, or one for each, told apart by its keys.
 * @param  list<string>  $allowed
 * @param  list<string>  $deliveryOnly  allowed under delivery as well
 * @return array{array<string, float>, array<string, array<string, float>>} of all orders, and by order type
 */
private static function readMixes(Node $business, string $key, array $orderTypeMix, array $allowed, array $deliveryOnly = []): array
public function paymentMix(): array                        // overall; a flat mix exactly as the file has it
public function paymentMixOf(string $orderType): array     // one of order_type_mix's, else LogicException
```

Sharing stays simple: `readChannelMixes`' body with the key and the two lists as parameters, called twice.

```python
Measures.payments: dict[str, dict[str, int]]               # EIOS service_type_id -> method_code -> payment lines
def payment_mixes(measures: Measures) -> dict[str, dict[str, Decimal]]
def _by_order_type(counts, mapping, what) -> dict[str, dict[str, int]]   # shared with channel_mixes, which keeps its platform check
```

The script's payments query adds `service_type_id` to its `select` and `group by`. `render_archetype` writes the block as it does `channel_mix`, for
the order types `order_type_mix` kept.

## Tests written first

- **`ArchetypeTest`:** a flat `payment_mix` is the same for each order type; a nested one loads, with `paymentMixOf` and the overall `paymentMix`.
  Refused, each with its path: a missing order type, one `order_type_mix` lacks, an unknown method, a mix that misses 1, a method beside the
  order types. The channel cases stay as they are, which checks the shared reader.
- **`DeliveryTest`**, with deliveries paid by e-wallet only: every completed delivery is paid by `ewallet` with no rounding, while the others
  still have cash; against the same Archetype with the flat mix, every order is equal but for payments, `rounding` and `collected`. That pins the
  one draw.
- **`ChannelsTest`' twin, for payments:** a flat mix and the same mix written for each order type give the same files.
- **`BundledArchetypesTest`:** each method within 4 standard deviations of its share of each order type's completed orders. A fixed ±0.02 is
  under 2 for the kopitiam's takeaway cash.
- **`ArchetypesCommandTest`:** hungry-house's payments, `ewallet 60.7 · card 26.3 · cash 13.1`.
- **`test_eios_hh_archetype.py`:** the mixes from EIOS's real counts; an unmapped method or service type stops; the rendered block; an order
  type that rounds to 0 gets no payment mix either.

## Open

Nothing blocks the build. For 8e: this must land before Tenant 9003's first load, since it changes payments and collected amounts already generated.
