# Slice 7h notes: channels

Map: [slice-7h-channels.md](slice-7h-channels.md). After a compaction read this file and the map before any code.
Status: **phase 1 (plan) done; waiting for the build message.** Nothing but this file is edited yet.

Paths below are from the worktree root `/Users/bx.chiew/dev/work/genie-suite-tenant-sim`. `core/` is
`tools/tenant-generator/core/`, `dbt/` is `data-pipeline/dbt/dashboard/`. Line numbers are HEAD `cc09f387` + 7g's
uncommitted tree (7g doesn't touch any of them).

## Calls I'm making (flag to the coordinator)

1. **`open()` keeps the old comparison; `differencesFrom()` adds the hash.** `RegistryEntry::open()` (every seeder and
   both `demo-tenant:check`s: apps/cdp DemoTenantSeeder.php:152, apps/cdp/app/DemoTenants/CheckDemoTenant.php:46,
   apps/dashboard CheckDemoTenant.php:50) calls `differencesFrom()` too (RegistryEntry.php:123). The CDP's test fixture
   is an *edited* kopitiam (30 customers, `Archetype::fromFile`, DemoTenantSeederTest.php:40-56) behind a Registry that
   names `kopitiam` (`demoRegistryWithFixture`, 8 tests): its sha256 can never equal the bundled one's, so a hash check
   in `open()` fails those 8 tests, and no honest test-side fix exists. The hash only matters where new files are
   generated to extend loaded ones (`up`'s extend); seeders and checks read files that agree with themselves. So:
   `differencesFrom()` = the four parameters + the hash (map req. 3; used by `assertMatches` and the CLI for `up`);
   `open()` uses a private `parameterDifferences()` (the four), with a comment saying why. The CDP needs no change.
2. **`Generator::VERSION` stays `0.2.0`.** Bumping it changes every manifest.json, breaking byte-identity for the five
   bundled Archetypes; pos-only output is unchanged, and a multi-channel mix was refused before, so nothing 0.2.0 wrote
   means something else now.
3. **ai-gateway is left alone** (being retired, CLAUDE.md: add nothing): `ai-gateway/app/pages/dimensions.py:24,56`
   and its README:75 list channel `mobile` (Mini Program) as an accepted value, not `mobile_web` / `app`. A Hungry House
   or Demo question through the old gateway filtered on the Mini Program gets a 422. The Dashboard's `/api/ai/v1`
   (docs/ai-engine) lists each Tenant's own channels as enums from data: no fixed list, nothing to change.
4. **Files beyond the map's named ones**, all under its "find every other use" / "make it use the core's comparison"
   bullets: the CLI's RegistryCommand + its test; Hungry House's four seeds with channel lists; seeds/properties.yml and
   models/core/schema.yml descriptions; int_hh_synthetic_campaign_attribution.yml (fixture); a new singular dbt test;
   the Dashboard's MartRebuild.php and MembersPageTest.php; docs/plans/dashboard/deviations.md:13; new core test file
   and four new snapshot manifests.

## Generator core

### `core/src/Archetype/Archetype.php`
- New `public const CHANNELS = ['pos', 'mini_program', 'app'];` (doc: the channels a Demo's orders can come through,
  as the CDP's `LoyaltyChannel` names them).
- :206 `channelMix: $business->mix('channel_mix', self::CHANNELS)`. `Node::mix()` (Node.php:160-177) already refuses an
  unknown key ("business.channel_mix.kiosk is an unknown key"), a share outside 0–1 and a sum ≠ 1.
- `channelMix()` doc: pos / mini_program / app, in the file's order.

### `core/src/Generation/Channels.php` (new, `final`, `@internal` like Draw)
```php
final class Channels {
    /** @var non-empty-array<string, float> the mix's channels above 0, in the file's order */
    private readonly array $mix;
    public function __construct(Archetype $archetype)  // filters channelMix() to weight > 0
    /** Sets every order's channel, completed and voided, in order sequence: one Draw::weighted($faker, $mix) each.
        A mix with one channel above 0 draws nothing and writes that channel. */
    public function assign(array $orders, Faker $faker): array
}
```
- **Stream key: `channels:{outlet_ref}:{date}`** (`{date}` = business date Y-m-d, as `orders:` / `customers:`).
- **Draw:** for each order of the outlet-day in `placed_at` order (the array DayOrders returns, after
  `Customers::assign`), `Draw::weighted($faker, $this->mix)`, i.e. one `randomFloat(9, 0, 1)` per order, mapped over
  the cumulative shares in the file's order (kopitiam: pos [0, .85), mini_program [.85, .95), app [.95, 1)).
- When `count($this->mix) === 1`: `$order['channel'] = array_key_first($this->mix)` for each, no draw. (`{pos: 1.0,
  app: 0}` counts as single.)

### `core/src/Generation/DayOrders.php`
- Remove `CHANNEL` (:19). :114 becomes `'channel' => null,` with a comment: set by `Channels::assign`; the key stays
  here so the format's key order holds. Class doc unchanged otherwise.

### `core/src/Generation/Generator.php`
- `$channels = new Channels($archetype);` beside `$dayOrders`.
- Loop (:57-62):
  ```php
  $orders = $dayOrders->generate(..., $streams->stream("orders:{$ref}:{$date}"));
  $orders = $customers->assign($orders, $streams->stream("customers:{$ref}:{$date}"));
  foreach ($channels->assign($orders, $streams->stream("channels:{$ref}:{$date}")) as $order) { write; expected }
  ```
  Seeding a stream draws nothing, and each stream reseeds the one Faker, so a single-channel mix seeding `channels:`
  changes no byte. Class doc: "…given customers, then channels, from streams of their own".

### `core/src/Generation/RandomStreams.php`
- Doc's key list gains `"channels:{outlet_ref}:{Y-m-d}"` (which channel each order came through).

### `core/resources/archetypes/kopitiam.yaml`
- Line 10 only: `  channel_mix: { pos: 0.85, mini_program: 0.10, app: 0.05 }`. Nothing else moves, so the old file is
  exactly the new one with that line set back to `{ pos: 1.0 }` (the pos-only twin; byte-identical to HEAD's).

### `core/src/Registry/RegistryEntry.php`
- `differencesFrom()`: after the name check, when the names match,
  `$bundled = Archetype::named($this->archetype)->sha256()`; if `$manifest->archetypeSha256() !== $bundled`:
  `"archetype {$this->archetype} changed since the files were generated (sha256 ".substr(files,0,12)." in the files, "
  .substr(bundled,0,12)." bundled)"`. The Registry already refuses a non-bundled name (Registry.php:170-172), so
  `named()` can't fail for an entry it read.
- `open()`: `$this->parameterDifferences($reader->manifest())` (private; the four fields). `differencesFrom()` =
  `parameterDifferences()` + the hash line. Doc on both.
- **Hash stability:** `Archetype::fromFile` hashes the YAML file's bytes (`hash('sha256', $bytes)`, Archetype.php:200);
  nothing in this slice changes how, so only kopitiam's hash changes, and only kopitiam Demos turn stale (they must be
  reset anyway). Prove it: the four other bundled Archetypes' manifests are byte-identical before/after (below).

### CLI: `tools/tenant-generator/app/Commands/RegistryCommand.php`
- New option `{--differences= : A generated Demo Tenant's directory: print how its manifest differs from the entry, one
  line each, nothing when it matches}`. Reads `Reader::open($dir)->manifest()` (relative to the cwd, as `verify` reads
  it), prints `$entry->differencesFrom($manifest)` one per line, exit 0; exit 1 with the reason on stderr when the
  directory can't be read.

### `bin/demo-tenant` files() (:491-512)
- Replace the bash loop over `archetype.name`, `random_seed`, `period.days` and the anchor with:
  ```bash
  differences=$(in_dir . php "$GENERATOR" registry "$NAME" --differences="$DIRECTORY") \
      || fail "$DIRECTORY/manifest.json can't be read. Generate it again: $BY_HAND${GENERATE[*]}"
  [[ -z $differences ]] || fail "$DIRECTORY isn't the Demo the Registry names '$NAME': $(paste -sd ';' <<<"$differences" | sed 's/;/; /g'). …same tail…"
  ```
  Keep `MANIFEST` and `anchor=$(manifest_field anchor_date)` (extend uses them). The `differences=()` local becomes a
  string. Comment: the core compares (RegistryEntry::differencesFrom), so bash and PHP can't drift.

## Dashboard (dbt)

| File | Change |
|---|---|
| `dbt/seeds/seed_eios_value_displays.csv` | add `channel,mobile_web,Mini Program` and `channel,app,Mobile App`; `channel,mobile,Mini Program` stays (EIOS) |
| `dbt/macros/map_genie_value.sql` | channel map: `'pos': 'pos', 'mini_program': 'mobile_web', 'app': 'app'`; doc line: mini_program → `mobile_web` (Mini Program), app → `app` (Mobile App); EIOS's MOBILE stays `mobile` |
| `dbt/seeds/seed_eios_hh_value_maps.csv` :13 | `channel,Mini Program,mobile_web`; `Website,web` stays |
| `dbt/seeds/seed_eios_value_maps.csv` :6 | unchanged (`MOBILE → mobile`) |
| `dbt/seeds/seed_eios_hh_promo_campaigns.csv` (eligible_channels) | every `mobile` → `mobile_web`: matched against HH orders' channel in int_hh_synthetic_campaign_attribution.sql:44, so leaving it drops HH's Mini Program orders from campaign attribution |
| `dbt/seeds/seed_eios_hh_loyalty_rewards.csv` (redemption_channels) | `mobile` → `mobile_web`: matched in int_hh_synthetic_order_loyalty_points.sql:115 (points) |
| `dbt/seeds/seed_eios_hh_loyalty_tiers.csv` (enrolment_channels) | `mobile` → `mobile_web` (descriptive; dim_hh_loyalty_tiers passes it through) |
| `dbt/seeds/seed_eios_hh_customer_segments.csv` (channel list column) | `mobile` → `mobile_web` (HH's, descriptive) |
| `dbt/seeds/properties.yml` :526 | "(Mini Program and Mobile App both map to mobile)" → "(the Mini Program maps to mobile_web)" |
| `dbt/models/core/schema.yml` :58 | "Fine channel alias (store, grab, mobile)." → "(store, grab, mobile, mobile_web)" |
| `dbt/models/intermediate/int_hh_synthetic_campaign_attribution.yml` :85 | fixture `eligible_channels: …|mobile|…` → `mobile_web` (consistency; the test's orders are POS) |
| `dbt/models/staging/genie.yml` :74-105 | `genie_orders_unknown_values_and_voids`: channel `mini_program` → `whatsapp` (unmapped), `source_channel: whatsapp`; new unit test `genie_orders_channels`: three orders `pos`, `mini_program`, `app` → `pos`, `mobile_web`, `app` |
| `dbt/tests/assert_channel_aliases.sql` (new, singular) | fails on any missing row: HH `Mini Program → mobile_web`, EIOS `MOBILE → mobile`; displays `mobile`/`mobile_web` "Mini Program", `app` "Mobile App"; and every alias `genie_value_maps()['channel']` can give has a display row (Jinja loop over the macro), so a later genie channel without a label fails |

Every `mobile` use found (grep `'mobile'`, `"mobile"`, `mobile,`, `|mobile`, `Mini Program`, `MINI_PROGRAM` over
apps/dashboard, data-pipeline/dbt, docs/ai-engine, docs/, ai-gateway):
- **EIOS's, kept:** seed_eios_value_maps.csv:6; apps/dashboard/config/ingestion/eios.php:46 (`MOBILE => mobile`);
  seed_eios_value_displays.csv:4; MembersPageTest.php:66,68 (EIOS-shaped rows; kept, a `mobile_web` case added).
- **Hungry House's, changed:** seed_eios_hh_value_maps.csv:13 and the four HH seeds above, properties.yml:526, the
  HH unit-test fixture.
- **The suite's meaning "the Mini Program", widened to both:** MemberFunnel.php:28,49; deviations.md:13; MartRebuild.php.
- **CDP dbt (`mini_program`, `app`, `mobile_app`):** the CDP's own values, untouched (data-pipeline/dbt/cdp).
- **docs/ai-engine:** no fixed channel list (enums per Tenant from data): nothing.
- **ai-gateway:** `mobile` only; untouched (call 3).
- **Hungry House's channel charts change on its next build:** its Mini Program orders move from `mobile` to
  `mobile_web`, same label "Mini Program". Say so in the log.

## Dashboard (app)

- `apps/dashboard/app/Services/Members/MemberFunnel.php`: `MINI_PROGRAM_CHANNEL = 'mobile'` → `public const
  MINI_PROGRAM_CHANNELS = ['mobile_web', 'mobile'];` (doc: Genie's and Hungry House's Mini Program, and EIOS's), and
  :49 `BOOL_OR(channel = ANY(?::text[]))`… simpler and binding-safe: `BOOL_OR(channel IN (?, ?))` with
  `self::MINI_PROGRAM_CHANNELS` as bindings (built from the count). Grep for other readers of the constant first.
- `apps/dashboard/tests/Feature/MembersPageTest.php`: add a member whose only app order is `mobile_web` and assert App
  Users counts it with the EIOS `mobile` ones.
- `apps/dashboard/tests/Support/MartRebuild.php:1146,1173`: add `mobile_web` "Mini Program" and `app` "Mobile App" to
  the seed mirror and `martChannelDisplay`.
- `docs/plans/dashboard/deviations.md:13`: `channel = 'mobile'` → `channel` `mobile_web` (Genie, Hungry House) or
  `mobile` (EIOS).

## CDP: nothing (confirmed by reading)

`DemoTenantSeeder.php:338` copies `$order['channel']` (the map says :357); `pos_orders.channel` is `string(30)`
(create_pos_tables.php:63), no enum; `LoyaltyChannel` has `pos`, `mini_program`, `app` (:14-16), `ofOrder()` maps any
other to `pos`; the CDP's dbt passes it as text (stg_cdp__pos_orders.sql:28). The CDP's DemoTenant tests assert no
channel. The only CDP risk was call 1.

## Docs

- plan.md: Archetype example `channel_mix: { pos: 0.85, mini_program: 0.10, app: 0.05 }` + a line on the allowed
  channels; "Random streams": add `channels:{outlet_ref}:{date}` and "each order's channel is drawn from its own stream
  after its customer, so a mix changes no other field, and a one-channel mix draws nothing"; Log entry: built, the
  kopitiam Demo needs a reset on dev and staging (its files are stale: `up` now says so), HH's channel charts move
  `mobile` → `mobile_web` on its next build, ai-gateway untouched.
- tools/tenant-generator/README.md: the core's rules (stream keys), the Archetype's `channel_mix` values, `registry
  --differences`, and that `up` notices an Archetype change. (7g edits it too: wait for its commit.)
- staging.md :64-67: "Mini program orders" paragraph rewritten as built (aliases `mobile_web` / `app`, EIOS unchanged).

## Byte-identity proof (scratch: /private/tmp/claude-502/s/710157051063/scratchpad/7h)

1. **Before any edit**, with HEAD code: for each of bubble-tea, cafe, family-restaurant, kopitiam, mamak, seeds 42
   and 7: `php tools/tenant-generator/tenant-generator generate --archetype=$a --seed=$s --anchor=2026-11-30 --days=28
   --out=$S/before/$a-$s --force`; `(cd $S/before && shasum -a 256 */*) > $S/before.sha256`. Also copy HEAD's
   kopitiam.yaml to `$S/kopitiam-pos-only.yaml`, and capture the four new snapshots (seed 42, 2026-11-30, 7 days)
   into core/tests/snapshots/ (`<name>-42-2026-11-30-7.manifest.json`), and HEAD's kopitiam snapshot as
   `kopitiam-pos-only-42-2026-11-30-7.manifest.json`.
2. **After the code change, kopitiam.yaml still pos-only:** regenerate into `$S/after/`, shasum, `diff` with
   before.sha256: must be empty (all 50 files, manifests included).
3. **After kopitiam.yaml changes:** (a) `--archetype=$S/kopitiam-pos-only.yaml` → hashes equal `before/kopitiam-*`;
   (b) the new kopitiam vs before: outlets, menu_items, customers, expected.json byte-equal; orders.jsonl same line
   count and `jq -c 'del(.channel)'` line-for-line equal; channels only pos/mini_program/app with shares near the mix;
   manifests differ only in `archetype.sha256` and `files.orders.sha256` (jq diff).
All output to notes-slice-7h-output.txt.

## Tests

**Core** (`cd tools/tenant-generator/core && vendor/bin/pest`):
- SnapshotTest: kopitiam's snapshot regenerated (new mix); a dataset over bubble-tea, cafe, family-restaurant, mamak
  against their new snapshots, and the kopitiam pos-only twin (`editedArchetype('channel_mix: { pos: 0.85,
  mini_program: 0.10, app: 0.05 }', 'channel_mix: { pos: 1.0 }')`) against `kopitiam-pos-only-…` (= HEAD's snapshot).
- ChannelsTest.php (new): (1) kopitiam vs its pos-only twin, 7 days: outlets/menu/customers/expected.json identical
  bytes; same orders, each equal with `channel` removed; some non-pos; (2) `Channels::assign` over 20,000 orders: each
  share within ±0.01 of the mix; kopitiam over 28 days within ±0.02; voided orders get non-pos channels too;
  (3) a one-channel mix (`{pos: 1.0}` and `{pos: 1.0, app: 0}`) draws nothing: the Faker's next draw after `assign`
  equals a fresh stream's first, and the `{pos:1, app:0}` Tenant is byte-identical to pos-only.
- ArchetypeTest: kopitiam's channelMix; rejects `kiosk` ("business.channel_mix.kiosk is an unknown key") and a mix
  not summing to 1.
- RegistryTest: files of an edited kopitiam → `differencesFrom` names the changed Archetype (12-char hashes); the
  bundled one → `[]`; another name → only the name line; `open()` still opens edited-Archetype files (call 1).
- InvariantsTest:30 `channel` in `Archetype::CHANNELS`/the mix's keys; ReaderTest:164 regex `"channel":"(\w+)"`.
- BundledArchetypesTest: "writes only the channels its mix names" over every bundled Archetype.

**CLI** (`cd tools/tenant-generator && vendor/bin/pest`): RegistryCommandTest: `--differences` prints nothing for a
match, a line per difference (seed, changed Archetype), fails without a manifest. `bash -n bin/demo-tenant` (+
shellcheck if installed). Ask before `bin/demo-tenant up kopitiam --dry-run` (reads dev's databases; the worktree's
.demo-tenants/kopitiam is pre-change, so it should stop on "archetype kopitiam changed").

**dbt** (from data-pipeline/dbt/dashboard, `DBT_PROFILES_DIR=..`, `--target-path`/`--log-path` in scratch, only
against this worktree's test database `genie_testing_tenant_sim` as `postgres`, checked to exist with
`bin/test-databases list` first): `dbt parse`; `dbt test --select "test_type:unit,stg_genie_orders"` and the HH
attribution unit tests; `dbt seed --select` the seven seeds above, then `dbt test --select assert_channel_aliases
seed_eios_hh_value_maps seed_eios_value_displays`. Afterwards drop the schemas dbt created there unless the
Dashboard's suite resets them (check before).

**Pipeline:** `cd data-pipeline && uv run --extra dev pytest -q tests/test_genie_source.py` (it compares each
document's channel with the file's, so mixed channels pass through).

**Dashboard:** `php artisan test --filter='MembersPage|DemoTenant|MemberFunnel'`, then `composer test` (worktree's own
DBs). **CDP:** `php artisan test --filter=DemoTenant` (unchanged). **Portal:** `php artisan test --filter=DemoTenant`
(core changed).

## Build log

Built 2026-12-10, not committed. Calls made during the build:
- **The Archetype hash is compared in `differencesFrom()` only** (coordinator's (1)). `open()` keeps the four parameters
  (private `parameterDifferences()`): seeders and checks read files that agree with themselves, and the CDP's tests
  generate from an edited kopitiam. Only `up`'s extend needs the hash. Commented in RegistryEntry.
- **`registry <name> --differences=<dir>`** (coordinator's (2)); bin/demo-tenant's files() asks it in place of its own
  field loop. Two CLI tests.
- **Hungry House's four seeds moved `mobile` → `mobile_web`** in their channel columns only (coordinator's (3)): promo
  13, rewards 14, tiers 4, segments 17 tokens; every row is Hungry House's. Checked by the unit test
  `synthetic_campaign_attributes_a_mini_program_order` and the singular test `assert_hh_channel_lists_name_hh_channels`.
- **ai-gateway accepts `mobile_web` and `app`** (coordinator's (4)): `ChannelFilter`, `CHANNEL_LABELS`, README, and
  `test_genie_channels_are_accepted`, which reads map_genie_value.sql. The Dashboard's `/api/ai/v1` lists each
  Tenant's channels from its data (`DashboardFilterOptions::channels`), so nothing to change; docs/ai-engine names no
  channel list.
- **`Generator::VERSION` stays 0.2.0**: existing pos-only Demo Tenants don't change.
- **core/phpunit.xml memory_limit 512M**: HEAD's suite already peaked at 130 MiB against the CLI's 128M; the five
  snapshots tipped it over.
- **Extra files beyond the map**: core/phpunit.xml; snapshots for bubble-tea, cafe, family-restaurant, mamak and
  kopitiam-pos-only; dbt tests/assert_channel_aliases.sql and assert_hh_channel_lists_name_hh_channels.sql;
  seeds/properties.yml, models/core/schema.yml; apps/dashboard/tests/Support/MartRebuild.php;
  docs/plans/dashboard/deviations.md; ai-gateway README and tests; staging.md's paragraph.

Results (output in notes-slice-7h-output.txt):
- Byte-identity: the four pos-only Archetypes, seeds 42 and 7, 28 days: 48 files identical, manifests included; the
  kopitiam pos-only twin identical to HEAD's kopitiam. The new kopitiam differs only in `channel` (orders) and the two
  hashes (manifest). Seed 42: 3426 pos / 428 mini_program / 186 app of 4040.
- Core Pest 223 passed; CLI Pest 23 passed.
- dbt on genie_testing_tenant_sim (no connections first): parse ok; the touched models' unit tests 7/7; the seven seeds
  loaded, their tests and the two singular tests 63/63; a mutation (HH Mini Program back to `mobile`) fails both
  singular tests. The full unit run has 11 errors that need `stg_eios_hh_customers` and the seeds built (not built in
  the test DB; the touched ones pass once seeded). `staging` schema dropped after.
- Pipeline pytest: 433 passed, 8 failed: the 5 known on HEAD, plus test_cdp_source's build and 2 in test_sync that
  expect slice 7i's uncommitted `tag:demo` (another agent's work in this tree). data-pipeline/docs/*.json restored.
- Dashboard: Members, DemoTenant, AiData 71 passed; the channel and mix pages, Cards, mart and filter tests 193 passed.
- CDP `--filter=DemoTenant` 13 passed. The portal's can't run: `Genie\Testing\ParallelDatabases` missing since the
  portal was retired (ADR-047), unrelated.
- ai-gateway: 139 passed, 6 skipped, 6 failed, all `test_page_smoke` (it opens the warehouse pool from `.env`, which
  this worktree's ai-gateway doesn't have); the same 6 fail on HEAD's ai-gateway.
