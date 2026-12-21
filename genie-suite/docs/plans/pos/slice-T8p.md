# Slice T8p: Item photos on the menu

*The map for T8p's worker, 2026-12-15. Work in `/Users/bx.chiew/dev/work/genie-suite-pos`, `apps/pos-terminal` (and
one backend test, `apps/pos/tests/Feature/Terminal/CatalogFixtureTest.php`, to write the fixture). Plan:
[plan.md](./plan.md), the T8p row (T5's photo decision, option B, chosen 2026-12-15; the backend is B5p, 5e5ebc41).
Read first, and only these:*
- *[code-index.md](./code-index.md) §2 (lib, terminal_api, codegen, tests, goldens);*
- *[notes-catchup-B4b-B14c.md](./notes-catchup-B4b-B14c.md) "Decisions and departures": how `terminal_api` and the
  Hungry House fixture were regenerated, and the v5 data-only migration this slice copies;*
- *[notes-T5.md](./notes-T5.md) lines 55–90 (photos are icons, option A; the tile's measures);*
- *[pixel-rules.md](./pixel-rules.md); the screens `reference/screens/c01-order-empty.png` and
  `c03-item-options-combo.png`, opened only cropped.*

*Keep notes in `notes-T8p.md`. After a compaction, read them and this map before any code. Bound every command's
output: grep with `-l`, `-c` or `| head -n 40`; `sed -n` over at most about 60 lines; test and build output through
`| tail -n 40`, a failure read in full only when there is one.*

## Goal

- A menu tile (c01, c09) and the item options sheet's header (c03–c06, which draw the same `ItemPhoto`) show the
  item's photo, cover-fitted in the 64 px slot, radius 10, as the prototype's `.k-sph` (`background: #E2E6F0
  center/cover`).
- Photos work offline like the menu: the tablet keeps a file per photo the stored catalogue lists, fills the store
  after each catalogue change, retries what failed, and deletes what the catalogue no longer lists.
- An item with no photo (`image_url` null: 7 of Hungry House's 65), or whose photo is not stored yet or cannot be
  decoded, shows T5's icon, unchanged.
- `terminal_api` follows HEAD's `terminal/openapi.json` (`CatalogItemResource.imageUrl`).
- Not here: uploading or managing photos (the Back Office's), any other screen's thumbnails, a photo on the ticket.

## What the backend gives (5e5ebc41, read; nothing to change there)

- `image_url` on each catalogue item, **required and nullable** in the contract: a path such as
  `/catalog-images/items/3/<sha256 of the bytes>.jpg` while Laravel serves the disk, or the disk's full URL if it ever
  stops serving it (`App\Catalog\ItemImages::reference`, lines 98–112). Resolve it against the API's address:
  `config.apiBaseUrl.resolve(imageUrl)` gives `http://<host>:8004/catalog-images/…` for a path and keeps an absolute URL.
- Files are named by their content, so a URL never changes what it shows: the tablet never has to re-check a file it
  has. JPEG, PNG or WebP by content, at most 2 MB each (`ItemImages`); Hungry House's 58 are about 11 KB each (668 KB in
  all, `apps/pos/database/seeders/catalogs/hungry-house-images/<item code>.jpg`).
- Served by Laravel's own `serve` route for local disks (`config/filesystems.php` `catalog_images`: `visibility`
  public, `serve` true): **no device token, no throttle**, anyone with the path (CatalogImagesTest line 69: "Served to
  anyone, as the till fetches it with no token and keeps it"). The response is `Content-Type` by extension and
  `Cache-Control: no-store, no-cache, must-revalidate, max-age=0` with no `ETag` (`Illuminate\Filesystem\ServeFile`):
  no HTTP caching to lean on, which content naming makes unnecessary. The matching `PUT` route needs a signed URL, so
  the disk is read-only to the public.
- `TerminalCatalog::SHAPE` 4: every outlet's catalogue version changed, so a paired tablet refetches on its next pull.

## Calls this map makes

1. **Files in the app's support directory, not drift.** `getApplicationSupportDirectory()/catalog-photos/`, one file
   per listed URL. Image bytes in SQLite would bloat the database and wake every drift stream; `Image.file` reads and
   decodes a file directly. Not the cache directory: Android may empty it under storage pressure, and the photos must
   survive offline as the menu does. Add `path_provider` and `crypto` as direct dependencies (both already transitive
   through `drift_flutter`; same versions as `pubspec.lock`).
2. **No drift table for photos: the stored catalogue is the index.** A file's name is a pure function of the listed
   URL: `sha256(imageUrl as listed)` in hex plus the URL path's extension when it is `.jpg`, `.jpeg`, `.png` or
   `.webp` (none otherwise; decoding goes by content). So "is this photo stored" is a file-exists check, and the
   catalogue row, already in drift, says what should be there. The URL as listed (the path), not the resolved one, so
   pointing the app at another address keeps the files.
3. **Drift schema v6, data only, because the read is strict.** The regenerated `CatalogItemResource.fromJson` throws
   on a missing required key (as it does for `description`, generated line 45), so a catalogue stored before this
   slice (no `image_url`) would no longer read: `Catalog.tryFromRow` gives null and a till updated while offline has
   no menu until it is online. `from5To6` adds `"image_url": null` to each item of the stored catalogue's `document`
   where the key is missing, exactly as v5's `PaymentNames.addToStoredOrders` did for payments
   (`lib/core/database/payment_names.dart`). No table changes: `drift_schema_v6.json` equals v5's tables. The stored
   `version` stays the old one, so the next pull refetches the catalogue (SHAPE 4) anyway.
4. **Downloads carry no token, on their own Dio.** A plain `Dio` with no interceptors (no `DeviceTokenInterceptor`, no
   `Genie-Request-Id`, no `ApiErrorInterceptor`), `responseType: bytes`, connect 5 s, receive 20 s, `Accept:
   image/*`. Never the terminal Dio: `image_url` may be an absolute URL on another host (a CDN later), which must never
   see the device's bearer token, and a 401 from it must never report the device revoked (`terminalDio`'s
   `onRevoked`).
5. **A download is checked before it is kept.** Status 200; at most 2 MiB (the backend's own cap; checked on
   `Content-Length` when sent, and on the bytes); when the URL's file stem is 64 hex digits, the bytes' sha256 must
   equal it (the backend names files so; this catches a truncated or substituted body). It is written to
   `<name>.part` and renamed, so a half-written file never shows.
6. **Retry.** A *permanent* failure (any 4xx, too large, a hash mismatch twice) is remembered in memory for that URL
   until the catalogue's version changes, so a missing file is not asked for every pass. A *transient* one (no
   connection, timeout, 5xx, a first hash mismatch) leaves the photo missing, and the next fill tries again, after a
   back-off: 1 min, doubling to 15 min, reset by a fill with no transient failure or by a new catalogue version. At
   most 4 downloads at a time, in catalogue item order (the first category's tiles land first). No fill while the
   connection monitor says offline.
7. **When a fill runs.** One keep-alive notifier owns the store (call 9), single-flight (a fill asked for while one runs
   runs once more after it). It fills (a) on build (app start: files may be missing from a past failure), (b) when
   `catalogProvider` emits a different `version` (every source of a new catalogue: the engine's pull, Sync now, the
   counter-modes refresh), and (c) when the sync engine nudges it after its catalogue step each pass
   (`sync_engine.dart` 592–599), which is the retry path (subject to the back-off). The engine's nudge is
   fire-and-forget (`unawaited(...fillSoon())`): photo downloads never hold up the engine's loop or a sale's push.
8. **Pruning.** Each fill first deletes every file in the folder that the stored catalogue does not list, and every
   `*.part`. It reads the stored catalogue *row* (`CatalogRepository.stored()`), not the `Catalog`: no row (never
   fetched, or `clearAll` after unpairing or re-pairing) prunes everything, since those photos are another outlet's or
   tenant's; a row that cannot be read (`Catalog.tryFromRow` null) prunes nothing, since what it lists is unknown.
   Prune before downloading, so space is freed first.
9. **What the screen watches.** State `PhotoShelf` (immutable: the folder and the set of stored names) with `File?
   fileFor(String? imageUrl)`. The notifier adds a name as each download lands, so a tile switches from icon to photo
   as soon as its file is there, without waiting for the whole fill. `ItemPhoto` becomes a `ConsumerWidget` and
   watches `catalogPhotosProvider.select((s) => s.value?.fileFor(item.imageUrl))`, so one landing photo rebuilds one
   tile.
10. **What shows while a photo downloads or decodes: the icon,** exactly as today, then the photo replaces it with no
    spinner and no fade (a till's menu must not flicker; 58 photos land in seconds). `Image.file(file, fit:
    BoxFit.cover, width: size, height: size, cacheWidth: (size * devicePixelRatio).round(), gaplessPlayback: true)`
    inside `ClipRRect(radius 10)` on the `#E2E6F0` slot; `frameBuilder` gives the icon slot until the first frame,
    `errorBuilder` the icon slot for a file that will not decode. `cacheWidth` keeps decoded memory at slot size (a
    2 MB upload decodes to 64×dpr px). `ExcludeSemantics` stays: the name beside it is the label.
11. **No size bound beyond the catalogue.** The store holds exactly the listed photos (pruned each fill), each at most
    2 MiB: Hungry House is 668 KB. No LRU, no total cap: a cap would drop photos a listed item needs offline. Record the
    folder's size after the emulator check if run.
12. **The fixture carries the real photos' URLs.** `CatalogFixtureTest` attaches Hungry House's photos before writing
    the document, so `test/fixtures/hungry_house_catalog.json` has `image_url` on 58 items and null on 7, the paths the
    server really serves (`/catalog-images/items/3/<sha256>.jpg`). Regenerate it as the catch-up did
    (`POS_WRITE_FIXTURES=1 vendor/bin/pest tests/Feature/Terminal/CatalogFixtureTest.php` in apps/pos, on this
    worktree's test database), without its `strip.php` step: the UUIDv7s change on every run by design (tests find
    items by code, `itemByCode`).
13. **Test photos are read in place, not copied.** A test helper seeds a store folder by copying, for each fixture item
    with an `image_url`, `../pos/database/seeders/catalogs/hungry-house-images/<code>.jpg` to `fileNameOf(imageUrl)`
    (relative to `apps/pos-terminal`, as `pos_rules` reads `../../../pos/resources/contracts`). The seed's sha256 is the
    URL's name, so the helper can assert it. No 668 KB copy in the app's tree.
14. **Goldens: the photo is opt-in per pump, default off.** `pumpPosApp`/`pumpOrderScreen` take `photos` (default
    false: an empty shelf, no HTTP, no files). `t5_golden_test.dart` pumps every test with `photos: true`, since its
    references (c01–c12, e13, j01) show photos; t4, t6 and t7's goldens keep the empty shelf, so the icon fallback
    stays pinned by goldens too, and they do not change. In widget tests a file image loads only under
    `tester.runAsync`: a helper precaches every `Image` in the tree with its own provider (same `ResizeImage` key)
    before the golden is taken.

## For the user

No decision is the user's: option B is chosen and the prototype shows how a photo sits. For the coordinator to pass on
(backend notes, nothing blocks this slice):
- Photos are kept as uploaded, up to 2 MB each, with no thumbnail: the tablet downloads them whole and decodes small.
  A resize on attach (`ItemImages`) would cut a large menu's first download; later Back Office work if it matters.
- `/catalog-images/*` is outside `/api`: a reverse proxy in front of a deployed server must route it to Laravel too.
- The disk is served to anyone, by unguessable content name and unthrottled: fine for menu photos; say so if a tenant
  ever needs private ones.

## Build

| File | Lines | Change | Calls (signature) |
|---|---|---|---|
| `packages/terminal_api/` | whole | `tool/client.sh update` (pins HEAD's `apps/pos/resources/contracts/terminal/openapi.json`; the only difference is `image_url`), then regenerate; `swagger_parser --check` | `CatalogItemResource.imageUrl` (`String?`, required key) |
| `apps/pos/tests/Feature/Terminal/CatalogFixtureTest.php` | 17–40 | Inside `CurrentTenant::run(3, …)`, before `document()`: `app(ItemImages::class)->attachFolder(database_path('seeders/catalogs/hungry-house-images'))`; expect 58 items with `image_url`, 7 without (CatalogImagesTest's `ITEMS_WITHOUT_PHOTOS`). `vendor/bin/pint` it. | `ItemImages::attachFolder(string): array` |
| `test/fixtures/hungry_house_catalog.json` | whole | Regenerated (call 12) | |
| `test/helpers/catalog_fixtures.dart` | 137–163 (`_item`) | Hand-built items gain `'image_url': null` (the key is required now) | |
| `lib/core/database/app_database.dart` | 55, 80–96 | `schemaVersion` 6; `from5To6: (m, schema) => CatalogImageUrls.addToStoredCatalog(m.database)` with a one-line comment as v5's | |
| `lib/core/database/catalog_image_urls.dart` | new | Call 3, shaped as `payment_names.dart`: `add(String document) → String` (pure, unchanged string when nothing to add) and `addToStoredCatalog(GeneratedDatabase)` over the `catalog` table's `document` (`StoredCatalogs`, `sync_tables.dart` 205) with `customSelect`/`customUpdate` | `CatalogImageUrls.add`, `.addToStoredCatalog` |
| drift codegen | | `fvm dart run drift_dev make-migrations` (writes `drift_schema_v6.json`, steps, `test/drift/.../schema_v6.dart`), then build_runner | code-index §2 "Codegen" |
| `lib/features/catalog/data/catalog_photo_store.dart` | new | The plain store (calls 1, 2, 4, 5, 8): no Riverpod. `CatalogPhotoStore({required Directory directory, required Dio dio, required Uri apiBaseUrl})`; `static String fileNameOf(String imageUrl)`; `Future<Set<String>> names()`; `Future<int> prune(Iterable<String> listedUrls)`; `Future<PhotoDownload> download(String imageUrl)` (sealed: `Stored`, `Permanent`, `Transient`, each with the URL) | `Dio.get<List<int>>(uri, options: Options(responseType: ResponseType.bytes))`, `sha256.convert` |
| `lib/features/catalog/data/catalog_photos.dart` | new | Calls 6, 7, 9, 11: `@Riverpod(keepAlive: true) class CatalogPhotos extends _$CatalogPhotos` → `Future<PhotoShelf> build()` (makes the folder, lists names, `ref.listen(catalogProvider, …)` on version, first fill); `Future<void> fillSoon()` (single-flight, back-off, offline skip, 4 at a time); `PhotoShelf` with `fileFor(String?)`. Providers `catalogPhotoDirectoryProvider` (`Future<Directory>`, support dir + `catalog-photos`) and `catalogPhotoDioProvider` (`Dio`, closed on dispose) so tests override them | `catalogRepositoryProvider.stored()`, `Catalog.tryFromRow`, `connectionMonitorProvider`, `appConfigProvider.apiBaseUrl`, `clockProvider` (back-off times) |
| `lib/features/sync/domain/sync_engine.dart` | 592–599 | After the catalogue step: `unawaited(ref.read(catalogPhotosProvider.notifier).fillSoon())`, guarded so a failure there never fails the pull | |
| `lib/features/order/ui/menu_tile.dart` | 145–175 | `ItemPhoto` → `ConsumerWidget` (call 10); the doc comment says photo first, icon as the fallback; the icon choice stays as is, in a private `_IconSlot` the frame/error builders reuse | `catalogPhotosProvider.select(...)` |
| `lib/features/order/ui/item_options_sheet.dart` | ~415 | Nothing to change: it already draws `ItemPhoto(item:, size: 64)`; check c03's header against the reference | |
| `pubspec.yaml` | 15–40 | `path_provider`, `crypto` as direct dependencies | |
| `test/helpers/pump_app.dart` | 71–146 | `photos` parameter: false overrides `catalogPhotosProvider` with an empty shelf (no IO); true with a shelf over a temp folder seeded by `seedHungryHousePhotos` | |
| `test/helpers/order_screen.dart` | 23–40 | Pass `photos` through | |
| `test/helpers/photos.dart` | new | `seedHungryHousePhotos(Directory, Map<String, Object?> catalogJson) → Set<String>` (call 13); `precacheImages(WidgetTester)` (call 14: `tester.runAsync` + `precacheImage(image.image, element)` for each `Image`, then `pump`); `photoBytes(code)` for the store tests | |
| `README.md` (app) | its offline section | One line: photos are kept beside the menu and work offline | |

## Tests

- **Store** (`test/features/catalog/catalog_photo_store_test.dart`, temp folder, Dio over `FakeAdapter` answering
  `ResponseBody.fromBytes(photoBytes('STK-001'), 200, headers: …)`): `fileNameOf` stable and extension-preserving; a
  path resolves against `apiBaseUrl` (request URI `http://…:8004/catalog-images/…`) and an absolute URL is fetched as
  is; the request carries no `Authorization` and no `Genie-Request-Id`; a stored file lands only after a full body
  (no `.part` left); a hash mismatch, a 404, a 2 MiB + 1 body are not stored and are classed as call 6 says; a
  timeout or 503 is `Transient`; prune deletes unlisted files and `.part`s and keeps listed ones.
- **Notifier** (`test/features/catalog/catalog_photos_test.dart`, `ProviderContainer` with the directory, the Dio and
  the catalogue overridden; a fake clock): fills on build; a new catalogue version fills again and prunes the old
  photos; no row prunes all, an unreadable row prunes nothing; a 404 is not asked again until the version changes; a
  transient failure waits out the back-off; offline does nothing; two `fillSoon` calls while one runs make one more
  fill, not two; the shelf gains each name as it lands.
- **Migration** (`test/drift/app_database/migration_test.dart`): "v5 to v6": a stored catalogue without `image_url`
  reads as a `Catalog` after the step, with every item's `imageUrl` null; one that already has it is unchanged.
- **Tile** (`test/features/order/item_photo_test.dart`): with a stored photo the tile shows an `Image` (after
  `precacheImages`) and no icon; with `image_url` null, with the file not stored, and with a file that will not decode,
  the icon (T5's three kinds); a photo landing in the shelf swaps the icon without rebuilding other tiles.
- **Engine**: in the sync engine's tests (`test/features/sync/`, `Till`), a pull whose catalogue changed nudges the
  photos (a fake `CatalogPhotos` counting `fillSoon`), and a throwing fill does not fail the pull.
- **terminal_api**: `fvm dart test` in `packages/terminal_api` (its `generated_client_test.dart` hangs under `flutter
  test`, catch-up notes).
- **Backend**: `vendor/bin/pest tests/Feature/Terminal/CatalogFixtureTest.php` (skips without the variable) and
  `tests/Feature/Terminal/CatalogImagesTest.php` pass; `vendor/bin/pint --test` on the changed file.
- Runs, each `| tail -n 40`: `fvm flutter analyze`; `fvm flutter test --exclude-tags golden`, then `fvm flutter
  test test/goldens`; `fvm flutter test test/drift`.

## Goldens (UI slices)

| Golden | Reference | State to set |
|---|---|---|
| `c01_order_empty` | `reference/screens/c01-order-empty.png` | `photos: true`; Combo Meals' tiles show their photos (the prototype opens on Popular, T5's accepted difference) |
| `c02`–`c12`, `e13`, `j01`, `t5_*` | their `reference/screens/<id>-*.png` | `photos: true` for the whole of `t5_golden_test.dart`; regenerate only those whose pixels change and list them in the notes |
| `c03`–`c06` | `c03-item-options-combo.png` … | the sheet's header photo (same `ItemPhoto`) |
| `c09_sold_out_and_breakfast` | `c09-sold-out-and-breakfast-items.png` | a dimmed tile's photo is at half opacity with the rest of the tile |
| t4, t6, t7 goldens | | unchanged (empty shelf: icons); any change there is a bug |

`fvm flutter test --update-goldens test/goldens/t5_golden_test.dart`, then open each changed golden next to its
reference, cropped to a tile and to the sheet's header, and measure as pixel-rules.md says (slot 64×64 at the tile's
left padding, radius 10, cover-fit, centred). Measurements saved to the path in the notes.

## Expected differences from the references

- Combo Meals, not Popular, on c01 (T5's, unchanged), so the tiles' photos are other items' than the reference's.
- The prototype's photos are the same files the backend seeds (`pos:demo`), so a photo itself should match; a
  difference in its crop comes from `cover` on a non-square file and is the prototype's own behaviour.

## Checks before handing back

- The runs above pass; `fvm flutter analyze` clean; `tool/client.sh check` reports the pinned copy equal to the
  backend's.
- `git status` lists only `apps/pos-terminal/**`, `apps/pos/tests/Feature/Terminal/CatalogFixtureTest.php` and your
  notes file (other agents' entries were already there).
- Optional, the coordinator's (it needs the dev server: ask the user first): on the emulator after `pos:demo`, the
  menu shows photos, stays showing them with the server stopped and the app restarted, and the folder holds 58 files.
- Notes: "For later slices" written (the shelf and `ItemPhoto` for any later screen that shows an item); the report to
  the coordinator at most 15 lines, pointing to the notes.
