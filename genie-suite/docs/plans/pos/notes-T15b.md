# Notes: T15b, item availability (86)

*The builder's notes. Map: [slice-T15b.md](./slice-T15b.md). Planned and built 17 December 2026. The plan below is as built, unless "Deviations" says otherwise.*

## State

- [x] Read and planned
- [x] Built on T15a (332cbcc0), tests and goldens written, checks run; not committed
- `fvm flutter analyze` clean; `--exclude-tags golden` 1398 passed. Goldens: the same 14 fail before and after, with the same pixel counts (T15a's 11, T10's 3), and the 4 new ones pass.

## What the map has wrong, or leaves open

1. **`_SearchField` need not move.** The dialog's search is round, with the focus ring: that is `PosTextField(pill: true)`, as the Order screen's Search menu. `_SearchField` is radius 10 with no ring. It stays private in `history_filter_bar.dart`; only `_showFilterMenu` moves.
2. **`showNotYet` has no other caller** (`order_screen.dart` only). It is deleted. Its string `orderNotYet` stays: Checkout's two Tax invoice buttons say it.
3. **`Map<Channel, bool>` and `SaleChannel` are one type.** `SaleChannel` goes in `domain/sale_channel.dart`, so the repository doesn't import the controller's file.
4. **When the answer's values are dropped** (call 5). "Until the new catalogue is stored" is too early with two quick changes: the catalogue fetched for the first lacks the second, whose switch would flick back. An answer is dropped only once a read *begun after it* is on screen. `version` is a content hash (off then on gives the old one back), so versions can be compared for equality, not order.
5. **Refresh menu failing** has no row. Use the existing `syncFailed` ("Couldn't sync. Try again."), failure tone.
6. **Refresh menu with no item changed but a new version** (the floor, staff): says `menuUpToDate`, not "0 changes".
7. **An unreadable 200 or a 5xx may have been applied.** Every `AvailabilityFailed` reads the catalogue again, not only the 404.
8. **`ItemPhoto`'s empty box differs here** (`#ECEFF6`, bowl 18, `#4B5565`; the tile's is `#E2E6F0`, 0.42 of its size, `#8A94A8`, three icons). It needs a `placeholder` beside width, height and radius.
9. **Row order:** our fixture lists combos first, the prototype burgers first. f14's golden shows other rows than R. Expected, not fixed.
10. **`pumpPosApp` pins `catalogProvider`** to a fixed value: the screen tests must override it with the stored stream (below).

Strings already there, reused: `orderNoMatchTitle(query)`, `orderNoMatchBody`, `orderSearchClear`, `menuUpToDate`, `trainingEndFirst`, `syncFailed`. `orderMarkUnavailable` goes; the pencil takes `availabilityTitle`.

## All four channels, or POS only

One provider decides: `saleChannelsProvider` (default `SaleChannel.values`). Columns, what Mark sold out sends, the button's word, the Sold out filter and its count, the toasts' channel names and the footer's GrabFood text (hidden when only POS) all read it. POS only is `[SaleChannel.pos]` there, and later can be a setting per outlet. One test runs the dialog that way.

## Build order

**0. Baseline.** `fvm flutter test test/goldens` to the scratchpad as `t15b-goldens-before.txt` (which fail, and by how many pixels: T15a's notes list the known ones). Same again after step 3 and at the end; the lists must match.

**1. Repository.**
- `lib/features/availability/domain/sale_channel.dart`: `enum SaleChannel { pos, kiosk, miniProgram, mobileApp }`; `typedef ItemChannels = Map<SaleChannel, bool>`; `channelsOf(CatalogItemResourceAvailability)`; `saleChannelsProvider`.
- `data/availability_repository.dart`: `Future<AvailabilityResult> set(String itemId, ItemChannels changes, {required String staffId})`, through `apiCall(() => _api.availability.terminalAvailabilityUpdate(item:, body:))`. `AvailabilitySet(ItemChannels channels)`, `AvailabilityTraining` (409 `training_mode`), `AvailabilityOffline` (`ApiUnreachable`), `AvailabilityFailed` (all else). Never throws; logs code and request ID, as `MembersRepository`.

**2. Domain, `domain/item_availability.dart`.**
- `AvailabilityFilters {categoryId?, soldOutOnly, query}`; `AvailabilityRow {item, categoryName, channels, saving}`, `allOn(channels)`.
- `AvailabilityList.of(Catalog, {shown: Map<String, ItemChannels>, saving: Set<String>, filters, channels})`: `rows`, `soldOutCount`, `categories`. A category the catalogue no longer has counts as All.
- `AvailabilityController` (keepAlive), state `{filters, saving, settled, refreshing}`. A row shows `saving[id] ?? settled[id] ?? the catalogue`, so a failure only removes `saving`.
  - `Future<AvailabilityResult?> toggle(itemId, channel)`, `setAll(itemId, {required bool on})`: null when ignored (saving, offline).
  - `Future<MenuRefresh> refreshMenu()`: `MenuChanged(items, changes)`, `MenuSame`, `MenuNotRead`. Compares each item's `toJson()` with `DeepCollectionEquality`.
  - `_readMenu()`: one read at a time, at most one waiting; a change made during a read joins the waiting one. Point 4's rule lives here and in `ref.listen(catalogProvider)`.
  - After `AvailabilityOffline`: a flag; `ref.listen(connectionMonitorProvider)` reads the menu once at the next `ConnectionOnline`.
  - `build()` watches nothing that changes, or the filters would reset: listen only.
- `core/format/search_fold.dart`: `foldForSearch(String)`, lower case and Latin letters without accents (nothing in the app does this). `Menu.search` keeps its own rule: see "For later slices".

**3. Shared widgets** (then the goldens again).
- `core/widgets/pill_menu.dart`: `showPillMenu<T>(BuildContext pill, {options, chosen, word, alignStart = false})` with `_UnderPill` and the edge colour, from `history_filter_bar.dart`. `alignStart` lines up left edges. Its options scroll if they don't fit: 12 fill the room under the list exactly (540 of 542).
- `ItemPhoto({item, required size, width?, height?, radius = 10, placeholder?})`: the image and `CoverFileImage` take width and height.

**4. Dialog.**
- `ui/availability_dialog.dart`: `Future<void> showAvailability(BuildContext, WidgetRef)`: training toasts and returns; else `showPosDialog` (scrim closes). Card: `KeyboardLift(margin: h 24, v 16)`, `Center`, `SizedBox(1040×600)`, radius `tokens.radii.dialog`, `tokens.shadows.modal`. The table is the `Expanded` part, so the keyboard shrinks only it; empty states scroll.
- Toasts take `l10n` and the notifier before the await, as `_TicketRunner` does: the dialog may be closed when the answer comes. The toast host's own place (24 from the bottom) is already below the dialog.
- `ui/availability_table.dart`: heads 44; rows at least 57, the name wrapping in full; a lazy `ListView` in `ScrollFade`. Column widths: f14's, or wider when the language's head or button needs it (`TextPainter`); Item takes the rest.
- Switch: `PosSwitch` in an opaque 64×40 tap area. Offline: `Opacity(.5)`, `onChanged: null`. Saving: `onChanged: null`, drawn the same. Button: `PosButton` sm secondary, `disabledOpacity: offline ? .5 : 1`.
- `ui/availability_words.dart`: channel names, toast text.
- `order_screen.dart`: `onMarkUnavailable: () => showAvailability(context, ref)`.
- ARB: en, ms, zh (`x-review`), then `fvm flutter gen-l10n`; Riverpod: `fvm dart run build_runner build --delete-conflicting-outputs`, and check that only my `.g.dart` files moved.

**5. Tests**, then **6. goldens** (`@Tags(['golden'])`, `--update-goldens test/goldens/t15b_golden_test.dart` alone), one look at `f14-item-availability-86-dialog.png`, **7.** `fvm flutter analyze` and `fvm flutter test --exclude-tags golden` to `/private/tmp/claude-502/s/692773174652/scratchpad/t15b-final.txt`.

## Test helpers to use

- `ApiHarness(respond: (RequestOptions) => ResponseBody)`, `jsonBody(status, body)`, `problemBody(status, code)`, `adapter.requests`.
- `FakeSyncServer`: new case `('PUT', /availability/{id})` in `respond`, before the last one. Changes the item in `catalog` and gives a new `version`. Knobs: `availabilityProblem ({status, code})`, `availabilityUnreachable`, `loseAvailabilityAnswer` (applied, no answer); `availabilityRequests` (the bodies).
- New `test/helpers/availability_screen.dart`: `pumpAvailability(tester, {server, language, connection, photos, channels})` = `pumpOrderScreen` with `terminalDioProvider` over the server (as `FakeMembers.asServer`; its adapter holds a PUT on a `Completer`), and `catalogProvider.overrideWith((ref) => ref.watch(catalogRepositoryProvider).watch())` (as `FakeFloorServer.overrides`). `server.catalog = hungryHouseCatalogJson()`, the same version as the store's.
- `pumpUntil`, `settleTicket`, `fillDemoTicket`, `itemByCode`, `itemJsonByCode`, `soldOutAtPos`; `FakeConnectionMonitor.set(...)`; `pumpTable` and `openTable` (`floor_screen.dart`) for a table's ticket.
- The fixture: 65 items, `PAS-003` off on all four, `DRK-013` off on Kiosk, "Café Latte" for accents, 7 without a photo.
- Photos in goldens: `precachePhotos` gets `width` and `height`; call it with 44×32 on the pumped shelf before opening the dialog, or every photo draws as the placeholder.
- `order_screen_test.dart`, "the 86 pencil is not built yet": becomes the dialog opening.

## Risks

- **Fake time:** drift and dio inside `testWidgets`. Use `pumpUntil`, never a bare await. If it hangs, fall back to a fake `CatalogRepository`, as `FakeFloorServer`.
- **The engine's own pull** can store a catalogue it fetched before our change, after our read. The switch and tile go back until the next pull, seconds later. Rare; accepted, as call 9.
- **`refresh()` also reads the staff list** each time the menu changed: one more call per change. One read at a time keeps it bounded.
- **The category menu's height** is at its limit with 12 entries, hence the scroll.
- **The real tablet's keyboard** leaves the table about 165 px: check on the emulator.

## For later slices

- `Menu.search` (the Order screen) doesn't ignore accents: "cafe" doesn't find "Café Latte" there, and does here. `foldForSearch` would fix it.
- **Tax invoice slice:** it takes the last two uses of `orderNotYet`; delete the string then.
- **An outlet with no other channel connected:** `saleChannelsProvider` is the one place to change (map question 1).
- **T17:** the differences below. The foot of the table is the one that shows most.

## Deviations from the map

1. `_SearchField` did not move (point 1), and `showNotYet` is gone (point 2).
2. `ItemPhoto` takes `size` as its width, with `height`, `radius` and `placeholder` beside it.
3. Every failed change reads the menu again, not only a 404 (point 7). Training's refusal doesn't: nothing changed.
4. Refresh menu: `syncFailed` when it fails (point 5), `menuUpToDate` when no item differs (point 6).
5. The channels are a provider, and the toasts take the channels' names as a parameter, for POS only.
6. The Sold out toast has the amber dot, as the prototype; Mark available's is green (the prototype's page doesn't say).
7. A long item name shows in full, over as many lines as it needs; its row grows.
8. `precachePhotos` takes a `height`.

## Visible differences left

Compared once, by eye, with `f14-item-availability-86-dialog.png`.

- The rows are our catalogue's first (combos), the prototype's its burgers (point 9).
- The table's foot fades the last row out to white; the prototype lays a soft grey shadow over it.
- Refresh menu is about 4 px narrower.

## Code index, new places

- `features/availability/`: `domain/sale_channel.dart` (`SaleChannel`, `saleChannelsProvider`: which channels show), `data/availability_repository.dart`, `domain/item_availability.dart` (`AvailabilityList.of`, `AvailabilityController`), `ui/availability_dialog.dart` (`showAvailability`, the one way in), `availability_table.dart`, `availability_words.dart`.
- `core/widgets/pill_menu.dart` `showPillMenu`: a filter pill's menu, right or left aligned. `core/format/search_fold.dart` `foldForSearch`: capitals and accents set aside.
- `ItemPhoto(height:, radius:, placeholder:)` in `features/order/ui/menu_tile.dart`.
- Tests: `helpers/availability_screen.dart` (`AvailabilityServer`, with `hold` and `holdMenu`; `pumpAvailability`), `FakeSyncServer.setAvailability`, `availabilityProblem`, `loseAvailabilityAnswer`.
- **A widget test that fetches Hungry House's menu through dio needs `..transformer = SyncTransformer()`**: over 50 KB dio decodes in an isolate, which never answers in fake time, and nothing fails but the wait.

## What an emulator check should try

1. The pencil beside Search menu, from a takeaway and from a table. Mark an item sold out: the toast, then Done: its tile says Sold out, and a line of it on the ticket still sells.
2. Several switches quickly, on different items: none flicks back.
3. A second till on the same outlet: the change arrives there within a pull, or at once with Refresh menu.
4. Airplane mode with the dialog open: it dims and says why, and unlocks by itself.
5. Stop the network between a tap and its answer: "Check the item once you're back online", and the right state a few seconds after it returns.
6. Search with the real keyboard up: the table keeps a few rows, the buttons stay in sight.
7. The category list with 12 entries on the real screen; a screen reader on a switch ("Classic Beef Burger on Kiosk").
8. Training: the pencil only says to end it.

## After the verifier (17 December 2026)

- Fixed before the commit: a change with no answer reads the menu at once, and again once back online when that read fails too. Before, a slow answer with the till still online left the switch as it was until the next pull.
- Left: `_read` catches only `ApiFailure`; a failing local store would be an unhandled error (read in the code, not reproduced).
- Not tested: a 422 or 429 at the screen; going offline while a change is being sent; a ticket line edited after its item is sold out; an options sheet already open.

## The emulator check's fixes (17 December 2026)

From [check-T15b.md](./check-T15b.md); finding 2 left on purpose.

1. **Double tap under Sold out** (`domain/item_availability.dart`, `ui/availability_dialog.dart`). Chosen: a changed row stays in its place in the Sold out list until the filter, category or search changes, or the dialog is opened again (`AvailabilityState.kept`, cleared by `_filter` and by `releaseKept()` in `showAvailability`). Why: nothing moves under the finger, so the second tap lands on the row it was meant for, where `saving` already ignores it; a tap on another item is never held back, and quick taps on different items work as before. A refused change shows the true state (the row was kept, and goes back to what the menu says). The Sold out count follows at once. Tests (`availability_screen_test.dart`): the double tap sends one change and the next row stays; the row leaves on a filter change and on reopening; a refused change on a kept row. Without the fix 3 of them fail (checked by making `kept` count for nothing). Open: a tap on the same row after its answer arrives (button now reads Mark sold out) is taken as deliberate and sells it out again; the answer takes about 0.5 s on the local server, longer on a real network, so a 0.2 s double tap is inside it.
2. **Toast behind the keyboard** (`core/widgets/toasts.dart`): bottom is the larger of the old one and keyboard + 24 px; with no keyboard it is the old value, so no golden moves (the golden run shows only the 15 known failures). Test `toasts_test.dart`, with and without 380 px of keyboard; fails with the old bottom.
3. **Clear search cut off** (`_Empty`): the round icon is left out when the room is under 250 px (`iconNeeds`), so the words and button fit the 143 px the keyboard leaves (content 129 px). Test: Clear search inside that room, en, ms, zh; fails with the icon always drawn.
4. **Column head cut** (`_Columns.of`, `availability_table.dart`): the width gets the head's 1 px line (`2 * side + 1`). Test: no channel head exceeds its line, per language; fails in Malay without the fix. Chinese: the tests have no CJK font, the width is measured with the same painter as the head, so the 1 px is the same; only an emulator confirms the real glyphs.

Try again on an emulator: the double tap (0.2 s) under Sold out, on Crispy Chicken; a toast with the keyboard up (Mark sold out after a search), and one without; "Clear search" with the keyboard up; the Malay and Chinese heads. Not tried: a failure's toast over the keyboard.
