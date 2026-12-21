# Slice 1: the generator (slice map)

Builds `tools/tenant-generator`: a framework-free core (the format and generation) and a Laravel Zero CLI. Nothing outside `tools/tenant-generator/` changes. The format and the derivation rules are in [plan.md](plan.md), sections "Synthetic Tenant format v0.1" and "Archetype". They are the requirement: match them exactly.

## Files to create

```
tools/tenant-generator/
  README.md                         what it is, the two commands, how to run tests
  core/                             Composer package genie/tenant-generator-core
    composer.json
    phpunit.xml / tests/Pest.php
    resources/archetypes/casual-dining-kl.yaml
    resources/catalogues/malaysian-kopitiam.yaml   per category: more items than any Archetype asks for, each {name, price_min, price_max} in major units
    resources/areas/klang-valley.yaml              area name, 3-letter code, city, state, postcode
    src/Archetype/…                 loads and validates an Archetype (unknown keys and bad values fail with a clear message)
    src/Generation/…                streams, menu, outlets, day orders, basket, pricing
    src/Format/…                    Writer, Reader, Manifest, FormatVersion, InvalidSyntheticTenant
    tests/…                         Pest
  (Laravel Zero app at the root of tools/tenant-generator: app/Commands/GenerateCommand.php, VerifyCommand.php, composer.json requiring the core through a path repository "./core")
```

Templates:
- For the package's `composer.json`, follow `packages/genie-auth/composer.json`: `php ^8.3`, Pest `^4.7`, `sort-packages`.
- For the CLI, start from `composer create-project laravel-zero/laravel-zero tools/tenant-generator`, then rename the binary to `tenant-generator` (`php application app:rename tenant-generator`). Remove the example command.

## The core's public API

Slices 2–4 depend on it, so keep these names.

```php
namespace Genie\TenantGenerator\Core;

Archetype\Archetype::named(string $name): Archetype         // core/resources/archetypes/{name}.yaml
Archetype\Archetype::fromFile(string $path): Archetype
Archetype\Archetype->name(): string; ->sha256(): string; ->timezone(): string

Generation\GenerationRequest::__construct(Archetype $archetype, int $randomSeed, string $anchorDate /* Y-m-d */, int $days)
Generation\Generator->generate(GenerationRequest $request, string $directory): Format\Manifest   // writes the five files, streaming orders

Format\FormatVersion::CURRENT = '0.1'
Format\Reader::open(string $directory): Reader             // reads the manifest; throws InvalidSyntheticTenant on wrong format or unknown major version
Format\Reader->verify(): void                              // hashes, row counts, every order invariant, expected.json recomputed from orders
Format\Reader->manifest(): Manifest
Format\Reader->outlets(): iterable<array>                   // arrays exactly as the JSONL lines, in file order
Format\Reader->menuItems(): iterable<array>
Format\Reader->orders(): \Generator<array>                  // streamed; never loads the whole file
Format\Reader->expected(): array
Format\InvalidSyntheticTenant extends \RuntimeException
```

CLI:
- `tenant-generator generate --archetype=casual-dining-kl --seed=42 --anchor=yesterday|YYYY-MM-DD --days=7 --out=<dir> [--force]`
  - `--archetype` is a name or a path.
  - `yesterday` is resolved in the Archetype's timezone by the CLI, never by the core.
  - It refuses a non-empty `--out` unless `--force` is given.
  - The default `--out` is `<repo root>/.synthetic-tenants/<archetype>`.
  - It prints the manifest's summary.
- `tenant-generator verify <dir>`: exits 0 if valid; otherwise exits 1 with the reasons.

## Rules the code must keep

- **No clock and no global randomness in the core.** Not `time()`, `date()` without a timestamp, `now()`, `new DateTime()` without an explicit time, `rand`, `mt_rand` or `random_int`. Add a Pest `arch()` test for it. Faker is the one exception, and it is reseeded per entity.
- **Streams:** use `new Random\Randomizer(new Random\Engine\Xoshiro256StarStar(hash('sha256', "{$randomSeed}|{$key}", true)))`, with keys `menu`, `outlet:{ref}` and `orders:{outlet_ref}:{Y-m-d}`. Faker (`ms_MY`): seed it from the same derivation immediately before each entity it fills. Check that Faker 1.24's seeding raises no deprecation on PHP 8.5. If it does, find a deterministic way that doesn't.
- **Integer money only.**
  - Rates are whole percents.
  - Tax and service charge round half up: `intdiv(x * p + 50, 100)`.
  - Cash rounding to 5 sen follows Malaysia's rule (last digit 1–2 → 0, 3–4 → 5, 6–7 → 5, 8–9 → 10).
  - Menu prices are drawn in sen within the catalogue's band, then rounded to 10 sen.
- **JSON:** keys in the plan's order; `JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR`; no pretty print in JSONL. `manifest.json` and `expected.json` are pretty-printed with a final newline.
- **Memory stays bounded.** Orders are written one outlet-day at a time; there is no array of all orders. 20 outlets × 365 days must run with flat memory (check it by hand once; no test needed).
- **Order details:**
  - `order_ref` is `ord-{outlet_ref}-{Ymd}-{nnnn}`, numbered per outlet-day in time order.
  - `completed_at` is `placed_at` + 20–55 min for dine-in, 5–15 min for takeaway.
  - `channel` is `pos`.
  - Times have second precision, `Y-m-d\TH:i:sP`, in the outlet's timezone.
- **Basket λ:** solved analytically once per generation from the menu's Zipf-weighted mean price, the quantity weights, the order-type mix (service charge) and tax. The expected `collected` then equals `average_ticket`. Rounding is ignored in the solve.

## Tests (Pest, in `core/tests`)

| Test | Passes when |
|---|---|
| Snapshot | `casual-dining-kl`, seed 42, anchor 2026-11-30, 7 days: `manifest.json` equals the committed `tests/snapshots/casual-dining-kl-42-2026-11-30-7.manifest.json` |
| Determinism | Two runs into two directories give byte-identical files |
| Stream independence | A 7-day run ending 2026-11-29 (23–29 Nov) and an 8-day run ending 2026-11-30 (23–30 Nov) give identical order lines for 23–29 Nov, and identical `outlets.jsonl` and `menu_items.jsonl` |
| Invariants | Every order meets the plan's invariants; `expected.json` equals the sums recomputed from `orders.jsonl`; `Reader->verify()` passes |
| Distributions (28 days) | Orders placed in 12:00–14:00 plus 18:30–20:30 make up ≥ 45% of the day; mean Saturday count > mean Monday-to-Wednesday count; the top 3 items are ≥ 40% of lines; at least 16 of 20 items appear; the mean collected ticket is within ±10% of `average_ticket`; mean monthly revenue is within ±10% of the Archetype's |
| Reader | Rejects an edited `orders.jsonl` (hash), a manifest with `format_version` 1.0, and a wrong `format` |
| Archetype | Rejects an unknown key, a mix that doesn't sum to 1, and a category count the catalogue can't fill |
| Arch | The core uses no clock or global random functions |

The CLI gets one feature test per command: `generate` into a temp dir, then `verify` passes; `verify` on a tampered dir fails.

## Done when

- `cd tools/tenant-generator/core && vendor/bin/pest` and `cd tools/tenant-generator && vendor/bin/pest` both pass, with no deprecation output.
- `php tools/tenant-generator/tenant-generator generate --seed=42 --anchor=2026-11-30 --days=7` writes `.synthetic-tenants/casual-dining-kl/`, and `verify` passes on it.
- Run by hand once for 20 outlets × 365 days (a temporary Archetype copy): memory stays flat, and the time is noted in the notes file.
