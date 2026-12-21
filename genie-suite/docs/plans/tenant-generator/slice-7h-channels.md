# Slice 7h: channels

Part of [staging.md](staging.md) ("Mini program orders"). Facts are in [staging-map-pipeline.md](staging-map-pipeline.md)
§4 and §0 ("Archetype changes are not detected"). The user's answers (2026-12-10): **the kopitiam
becomes `pos` 0.85, `mini_program` 0.10, `app` 0.05**; **the Mini Program gets a Dashboard channel of its own,
`mobile_web` ("Mini Program"), suite-wide except EIOS**, and **Genie's `app` maps to a new `app` ("Mobile App")**;
`android` and `ios` wait for a source that sends them. The plan's "Random streams" and "Demo Tenant format v0.1"
sections are the rules the generator keeps.

## Requirement

1. **The Archetype's `channel_mix`** allows `pos`, `mini_program` and `app` (`core/src/Archetype/Archetype.php:206`, only
   `pos` today; `Node::mix()` checks keys, ranges and the sum). `channelMix()` (:278-281) is read by the generator.
2. **The channel is drawn from a stream of its own,** `channels:{outlet_ref}:{date}`, after the day's orders and their
   customers (`core/src/Generation/Generator.php:57-59`), one `Draw::weighted` per order in order sequence, for every
   order (completed and voided). An Archetype whose mix has one channel draws nothing and writes that channel, so all
   five bundled Archetypes (all `pos: 1.0`) give **byte-identical files**, and for a multi-channel mix only the `channel`
   field differs from the pos-only output: every other byte of every file stays. `DayOrders::CHANNEL` (:19, :114) goes.
   The stream key joins the plan's list of keys ("Random streams"), and the README's.
3. **The Registry notices an Archetype change:** `RegistryEntry::differencesFrom()` (`core/src/Registry/RegistryEntry.php:73-90`)
   also compares the manifest's `archetype.sha256` with the bundled Archetype's, so `bin/demo-tenant up` on a Demo whose
   Archetype changed offers the reset and regeneration (as for a changed seed or days) instead of extending with days
   that differ. Check `bin/demo-tenant`'s `files()` (it compares the same fields, in bash, through the CLI's `registry`
   command): make it use the core's comparison, or add the hash, so the two can't drift. Note that this is a one-time
   "stale" for every existing Demo only if the hash of an unchanged Archetype changes: it must not (the hash is of the
   YAML file's bytes; check).
4. **The kopitiam's `channel_mix`** becomes `{ pos: 0.85, mini_program: 0.10, app: 0.05 }`
   (`core/resources/archetypes/kopitiam.yaml`); its snapshot test's hashes are updated; the log says the Demo needs a
   reset on dev and staging.
5. **The Dashboard's channels** (`data-pipeline/dbt/dashboard/`):
   - A new alias `mobile_web`, displayed "Mini Program", and a new `app`, displayed "Mobile App"
     (`seeds/seed_eios_value_displays.csv`).
   - The genie map (`macros/map_genie_value.sql`): `mini_program → mobile_web`, `app → app`.
   - Hungry House: `Mini Program → mobile_web` (`seeds/seed_eios_hh_value_maps.csv`); `Website → web` stays.
   - **EIOS stays as it is** (`seeds/seed_eios_value_maps.csv`: `MOBILE → mobile`, `mobile` still displayed "Mini
     Program").
   - The member funnel (`apps/dashboard/app/Services/Members/MemberFunnel.php:28`, `MINI_PROGRAM_CHANNEL`, read at
     :49) counts the Mini Program as `mobile_web` and `mobile` (EIOS's), so no Tenant's funnel loses its Mini Program
     orders.
   - Find every other use of the `mobile` alias in the Dashboard's app, dbt models, tests, fixtures and docs (grep
     `'mobile'`, `"mobile"`, `mobile,`), and any test or contract that lists the channels (accepted values, filter
     options, docs/ai-engine contracts); change what means Hungry House's or Genie's Mini Program, keep EIOS's.
   - The unit test `genie_orders_unknown_values_and_voids` (`models/staging/genie.yml:74-105`) uses `mini_program` as its
     unmapped example: give it another unmapped value, and add the two genie mappings to a unit test; a Hungry House
     test or the seed's own check for `Mini Program → mobile_web`.
   - Hungry House's channel charts change on its next build (its Mini Program orders move from `mobile` to
     `mobile_web`, same label): say so in the log.
6. **The CDP** needs nothing: its seeder copies the file's `channel` (`DemoTenantSeeder.php:357`), `pos_orders.channel` is
   free text, and `LoyaltyChannel` knows all three (`pos`, `mini_program`, `app`). Confirm by reading, and say so in your notes.
7. **Docs:** the plan's Archetype example and "Random streams"; `tools/tenant-generator/README.md`; staging.md's "Mini
   program orders" paragraph (built).

## Tests

- Core: `cd tools/tenant-generator/core && vendor/bin/pest`. Add: the five bundled Archetypes byte-identical to before
  (the manifest snapshot); a multi-channel fixture Archetype whose files differ from its pos-only twin only in `channel`
  (compare every other field of every order, and the other files); the mix within tolerance over a large sample; the
  Archetype refusing an unknown channel; the Registry's sha256 difference.
- CLI: `cd tools/tenant-generator && vendor/bin/pest`.
- dbt: the Dashboard's unit tests (`notes-slice-3.md` says how they run on duckdb or the test warehouse); the pipeline's
  `tests/test_genie_source.py` and anything that reads the value map.
- The CDP: `php artisan test --filter=DemoTenant` (unchanged behaviour).
- Save output to `notes-slice-7h-output.txt`. Nothing runs against the dev stack.

## Notes

Keep `docs/plans/tenant-generator/notes-slice-7h.md`. After a compaction, read it and this map before any code.
