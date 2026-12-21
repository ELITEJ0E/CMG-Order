# Notes: T8p, item photos on the menu

*Worker's notes, 2026-12-15. Map: [slice-T8p.md](./slice-T8p.md). Branch feature/pos-plan, HEAD ce6e2d0b.*

## Progress

- [x] terminal_api regenerated (`tool/client.sh update`; only `CatalogItemResource.imageUrl` changed; check clean,
  `fvm dart test` in the package +1)
- [x] fixture regenerated (58 `image_url`, 7 null; see departures)
- [x] drift v6 (CatalogImageUrls) + migration test ("v5 to v6", `fvm flutter test test/drift` +12)
- [x] CatalogPhotoStore + tests (10)
- [x] CatalogPhotos notifier + tests (9; ran 5× clean)
- [x] sync engine nudge + test (2, group "item photos (T8p)")
- [x] ItemPhoto + tests (4, `test/features/order/item_photo_test.dart`)
- [x] test helpers (photos, pump_app, order_screen, ApiHarness default, Till overrides)
- [x] goldens t5 regenerated, measured
- [x] README line ("The local store")
- [x] final runs

## Decisions and departures

- **CatalogFixtureTest not edited (the brief: never edit under `apps/pos/`).** The map's 3-line change is run instead
  from a copy outside the tree: `scratchpad/t8p/tests/CatalogFixtureWithPhotosTest.php` (+ a `Pest.php` requiring
  apps/pos's). Pest builds a class name from the file's path, so it ran from `apps/pos-terminal/build/fixturetests/`
  (gitignored; removed after): `vendor/bin/pest --test-directory=../pos-terminal/build/fixturetests
  ../pos-terminal/build/fixturetests/CatalogFixtureWithPhotosTest.php` in apps/pos. It validates against the
  contract, asserts 58 attached and the 7 without (CatalogImagesTest's list). **For the coordinator:** apply the
  change to CatalogFixtureTest (inside `CurrentTenant::run(3, …)`, before `document()`:
  `app(ItemImages::class)->attachFolder(database_path('seeders/catalogs/hungry-house-images'))`), or the next
  regeneration drops the photos. Note: `document()['items']` holds `CatalogItemResource`s, so a `whereNull('image_url')`
  check must run on the JSON-decoded items. The fixture's diff from HEAD is `image_url`, the UUIDv7s, `version` and
  `floor_version` (both hashes over the UUIDs).
- **build_runner rewrote `lib/features/orders/domain/order_history.g.dart`** (its hash only): reverted, as
  `lib/features/orders/` is not this slice's. Whoever next runs build_runner sees the same one-line hash change.

- **Outcome classes** `PhotoStored(url, name:)`, `PhotoPermanentFailure(url)`, `PhotoTransientFailure(url,
  hashMismatch:)` (the map's `Stored`/`Permanent`/`Transient`, named for the library). The store reports a mismatch as
  transient with the flag; the notifier counts (`_mismatched`): the second is a refusal.
- **Download streams the body** (`ResponseType.stream`, `getUri`, `validateStatus` all) and stops reading past 2 MiB,
  rather than `ResponseType.bytes`, which would read a body of any size first. 4xx permanent; any other non-200
  transient; a URL that does not resolve to http(s) permanent.
- **`PhotoShelf.pathFor(String?) → String?`** besides `fileFor`: `ItemPhoto` selects the path, as `File` has no value
  equality and a `select` on it would rebuild every tile on every landing.
- **`CoverFileImage`** (`lib/core/widgets/cover_file_image.dart`) instead of `Image.file(cacheWidth:)`: the seeded
  photos are all landscape (57 at 360×196, one 320×174), so `cacheWidth: 64` decodes 64×35 and `cover` would upscale
  it ×1.8 into the 64 slot (blurred). It is a `FileImage` whose decode targets the shorter side to the box (aspect
  kept, never upscaled), with the size in its cache key.
- **The store's watch on the catalogue pauses while nothing watches the shelf** (Riverpod 3 pauses an unlistened
  provider's `ref.listen`s): on a screen with no tiles, a new version is picked up by the engine's nudge in the same
  pass, or when tiles show again (the listener resumes). The notifier tests listen to the shelf as the screen does.
- **Prune skipped offline too** (the map's "no fill while offline", whole): a catalogue only changes online.
- **ApiHarness overrides `catalogPhotosProvider`** with `FixedCatalogPhotos` (an empty shelf, no IO) unless a test
  gives its own, so every Till/ApiHarness test's engine nudge touches no folder; `Till` takes `overrides`.
- **The engine nudges on every pass** (after the catalogue step), not only when the catalogue changed: it is the retry
  path (call 7c), and an up-to-date store makes a fill a folder listing.

- **Test photos load before the screen is pumped** (`precachePhotos(tester, shelf)`, called by `pumpPosApp(photos:
  true)`), not by walking the tree's `Image`s after it (the map's `precacheImages`): a file image first asked for
  inside a widget test's fake time never completes, and `precacheImage` on the same key then hangs (the first try hung
  `flutter_tester`; killed). Loaded first, under `runAsync`, each `Image` finds its `CoverFileImage` in the cache and
  draws on its first frame. The key's size is 64 at the tests' device pixel ratio 1.
- **Tile content is not centred in a stretched tile (T5's, left as it is): measured, not fixed.** In c09 the Pancake
  Stack tile is stretched to its row (Chicken Sausage Muffin's two-line name); R centres its content (`align-items`),
  G top-aligns it: photo and text 10 px high (text 263–328 in G, 273–337 in R). `Stack(alignment:
  AlignmentDirectional.centerStart)` in `MenuTile` fixes it (tried: c09 then 0–1 px, text within 2 px), but it also
  moves the icons and text of t4's h02/h03 ×2 and t7's a05 (tiles at the 92 minimum shift ~2 px; stretched ones
  more), which the map says must not change, and regenerating them was refused. Reverted; **for the coordinator** to
  decide as its own change (one line, plus those 4 goldens and t5's).

## Places and signatures

- `lib/core/database/catalog_image_urls.dart`: `CatalogImageUrls.add(String) → String`, `.addToStoredCatalog(db)`;
  `app_database.dart` `schemaVersion` 6, `from5To6`.
- `lib/features/catalog/data/catalog_photo_store.dart`: `CatalogPhotoStore({directory, dio, apiBaseUrl})`,
  `static fileNameOf(url)`, `fileOf(url)`, `names()`, `prune(urls) → int`, `download(url) → PhotoDownload`,
  `maxBytes`.
- `lib/features/catalog/data/catalog_photos.dart`: `PhotoShelf({directory, names})`, `PhotoShelf.empty()`,
  `pathFor`, `fileFor`; `catalogPhotoDirectoryProvider`, `catalogPhotoDioProvider`, `catalogPhotosProvider`
  (`CatalogPhotos.fillSoon()`, never throws; `downloadsAtOnce` 4, back-off 1→15 min).
- `sync_engine.dart` `_nudgePhotos()` after the catalogue step.
- `menu_tile.dart`: `ItemPhoto` (ConsumerWidget), `_IconSlot`; `lib/core/widgets/cover_file_image.dart`.
- Tests: `test/helpers/photos.dart` (`hungryHousePhotos`, `photoBytes`, `photoFolder`, `seedHungryHousePhotos`,
  `precacheImages`, `FixedCatalogPhotos({shelf, onFill, fillThrows})` with `show(shelf)`); `pumpPosApp(photos:)`,
  `pumpOrderScreen(photos:)`; `Till(overrides:)`.

## Goldens and measured gaps

Regenerated (`--update-goldens test/goldens/t5_golden_test.dart`, every test there now `photos: true`), all because
the menu's icons became photos: c01, c02, c03, c04, c05, c06 (the sheet's header photo and the tiles behind the
scrim), c07, c09, c10, c11, c12, e13, j01, t5_item_edit, t5_order_note, t5_clear_new_items. Unchanged: t5_no_menu (no
catalogue), and every t4/t6/t7/shell golden (the whole suite passes against them).

Measured with `/private/tmp/claude-502/s/647048544139/scratchpad/t8p/measure_photos.py` (G, the HEAD golden, R, the
photos folder; `SLOT=229,233,241` for dimmed tiles): the slots are the old golden's 64×64 icon tiles; each seeded
photo is cover-fitted at 64 (PIL) and matched to G's slot; G's slot is then matched against R within ±10 px. Raw
output: `scratchpad/t8p/measurements.txt`.
- Every G slot shows the item's own photo, cover-fitted and centred: MAD against PIL's cover crop 2.8–15 (dimmed
  tiles 23, at half opacity, as c09's R). Corners outside radius 10 show the card (MAD 1.1–5.2 against it).
- Where R shows the same photo near the same place: the options sheet header (c03–c06, t5_item_edit) offset (0, 0);
  j01 (0, 1); c09's breakfast tiles (0, 0) or (0, −1) except Pancake Stack (0, 10), the centring gap above; c01/c02/c07
  Chicken Chop Combo (0, −3): G's row-1 cards are 2 px taller than R's (103 against 101, T5's) and that row's card 1
  px more; within its card the photo is ≤1 px off.
- Elsewhere R shows other items (Popular, T5's accepted difference) or an overlay covers the grid: geometry only (the
  T5 slot, unchanged).

## Checks

- `fvm flutter analyze`: no issues. `fvm flutter test` (whole app, goldens and drift included): **+645, all pass**
  (baseline 609).
- New tests: drift "v5 to v6" (+ the v6 upgrade check), store 10, notifier 9 (ran 5× clean), engine 2, tile 4.
- terminal_api: `tool/client.sh check` up to date and the pinned copy equals the backend's; `fvm dart test` +1.
- pos_rules: untouched (not run).
- Backend (read only): `vendor/bin/pest tests/Feature/Terminal/CatalogImagesTest.php
  tests/Feature/Terminal/CatalogFixtureTest.php` 8 passed, 1 skipped (the fixture writer, without the variable).
- `git status`: only `apps/pos-terminal/**` and this file are mine; nothing under `apps/pos/`.
- flutter_tester processes: mine killed (the hung tile run, 5738/8840 and their tools). Three orphans remain that are
  not identifiably mine (PIDs 85549 from 15:32, 90114 and 90434 from 15:36, cwd apps/pos-terminal, idle): 85549
  started while this worker ran no flutter test; left for their owner.

## For later slices

- Any screen that shows an item: `ItemPhoto(item:, size:)` (photo, icon fallback, no flicker) or, for another shape,
  `ref.watch(catalogPhotosProvider.select((s) => s.value?.pathFor(item.imageUrl)))` and
  `CoverFileImage(File(path), width:, height:)` at device pixels.
- Tests: `pumpPosApp`/`pumpOrderScreen(photos: true)` stores Hungry House's photos and preloads them; the default is
  the empty shelf (icons). A test with its own container gets `FixedCatalogPhotos` from `ApiHarness` unless it
  overrides `catalogPhotosProvider`.
- A schema change to the stored catalogue's JSON needs a data step like v6's (`CatalogImageUrls`): the reader is
  strict.

## Open at handoff

- CatalogFixtureTest's change (departures, first item) is the coordinator's to apply in apps/pos.
- The tile-centring gap (departures) is the coordinator's to decide.
- Optional emulator check (the map's): not run (no emulator, no server).
