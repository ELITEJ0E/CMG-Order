# Slice T15b: item availability (86)

*The map for T15b's worker. Work in `apps/pos-terminal`, branch `feature/pos-plan`, after T15a. Read also [availability-86.md](./prototype/v0.8/availability-86.md) and "86 from the till" in [slice-B12.md](./slice-B12.md). Don't open the prototype's HTML. Line numbers: the working tree of 17 December with T11 half built, so go by the symbol. Notes: `notes-T15b.md`. The split of T15 is in [slice-T15a.md](./slice-T15a.md) section 0.*

## 1. Goal

From the pencil beside Search menu, on a takeaway or a table, anyone signed in can:
- see every item with its POS, Kiosk, Mini Program and Mobile App switches, by category, name or sold out;
- switch one channel, or mark an item sold out or available on all four;
- fetch the menu again.

**Left out:** options and stock counts (no endpoint), an "until tomorrow" (none), GrabFood and Foodpanda (each its own slice later).

## 2. Calls

1. **Online only, not a command.** `PUT /availability/{item}`, as B12a decided: a till offline can't tell the other channels.
2. **Who:** any staff member signed in, no PIN, as the prototype. The server records who.
3. **A change shows at once** and is taken back if it fails. While it is being sent, that item's switches and button ignore taps; other items' work.
4. **Send only the channels that change.** One switch sends one; Mark sold out sends four `false`, Mark available four `true`.
5. **After a 200, `catalogRepository.refresh()`**, so the menu behind follows without waiting for the next pull. The item keeps the answer's values until the new catalogue is stored. If the refresh fails, they stay until the sync engine's next pull fetches it.
6. **Answers:**

   | Answer | The dialog |
   |---|---|
   | 200 | Kept. A toast for the button only: a single switch is silent, as the prototype |
   | 409 `training_mode` | Taken back, toast `trainingEndFirst` |
   | 404 (item deleted) | Taken back, the catalogue refreshed, toast `availabilityFailed` |
   | 422 `staff_not_found`, `validation_failed`, 429, 5xx, unreadable | Taken back, toast `availabilityFailed` |
   | No answer | Taken back, toast `availabilityOffline`, the catalogue refreshed once back: the change may have arrived |

7. **Offline:** the dialog opens and filters, with switches, buttons and Refresh menu disabled at half strength, and the footer's text says why. It follows `connectionMonitorProvider`, so it unlocks by itself.
8. **Training:** the pencil toasts `trainingEndFirst` and nothing opens. The server refuses it, and it would change the real menu.
9. **Another till's change** arrives with the next pull (the engine compares `catalog_version`), or at once with Refresh menu. The rows follow `catalogProvider`. With both switching the same item, the last one wins.
10. **Items already on a ticket don't change.** They can be edited, sent and paid. The menu tile turns Sold out at once (built in T5). An options sheet already open can still add the item: the server takes it and flags `item_unavailable` (built).
11. **The filters** are kept in memory while the app runs, as the prototype. An item made fully available leaves the Sold out list at once.
12. **Categories** are `Menu.categories` in the catalogue's order; rows are `catalog.items` in theirs. Search ignores capitals and accents.
13. **Refresh menu** reads "Menu updated ({count} items, {changes} changes)": the items added, removed or different from before, compared by `toJson()`. Unchanged: the existing `menuUpToDate`. It disables itself while running.
14. **The pencil's screen-reader label** becomes "Item availability", as the prototype. No golden shows it.

## 3. Files

**New, `lib/features/availability/`**
- `data/availability_repository.dart`: `set(String itemId, Map<Channel, bool> channels, {required String staffId}) → AvailabilityResult` (sealed: `AvailabilitySet`, `AvailabilityTraining`, `AvailabilityOffline`, `AvailabilityFailed`), over `TerminalApi.availability.terminalAvailabilityUpdate` in `apiCall`. The generated body leaves out channels that are null, which the server needs.
- `domain/item_availability.dart`: `enum SaleChannel { pos, kiosk, miniProgram, mobileApp }`; `AvailabilityRow {item, category, channels, saving}`; `AvailabilityList.of(Catalog, pending, filters)` with `rows` and `soldOutCount` (over the whole menu); `AvailabilityController` (Riverpod, kept alive) with `toggle`, `setAll`, `refreshMenu` and the filters. `ItemAvailability` is taken by `menu.dart`.
- `ui/availability_dialog.dart` (`showAvailability(BuildContext, WidgetRef)`), `ui/availability_table.dart`, `ui/availability_words.dart`.

**Changed**
- `order_screen.dart` (100): `onMarkUnavailable` opens the dialog. `showNotYet` stays for its other callers.
- `history_filter_bar.dart`: `_SearchField` (135) and `_showFilterMenu` (303) move to `core/widgets/` and become public, drawn the same.
- `pos_switch.dart` stays as it is: half strength comes from the row.
- Tests: `FakeSyncServer` answers `PUT /availability/{item}` (its route switch, 170): it changes `catalog`'s item and `version`, with knobs for failure and training.

## 4. Screen (1280×800)

f14: [availability-86.md](./prototype/v0.8/availability-86.md) "Frame", "Table", "Filters", "Empty states". In short: one fixed 1040×600 card; only the table scrolls (`ScrollFade` at its foot); the photo is `ItemPhoto` at 44×32 with radius 6, which needs a width, height and radius beside its `size`, the defaults drawing today's tile the same; the switch's tap area is 64×40.

Offline, the footer's text is `availabilityNeedsConnection`.

**Expected differences:** the category list opens the app's own menu card, not the browser's; column widths may differ by a few px (an auto table there); photos are the catalogue's.

## 5. Strings (keys `availability…`; ms and zh marked `x-review`)

- **Frame:** Item availability · {outlet}, changes update right away · All categories · Category · Sold out · Search items · Manage GrabFood and Foodpanda stock in Back Office. · Refresh menu · Done
- **Table:** Item · Category · POS · Kiosk · Mini Program · Mobile App · {item} on {channel} · Mark sold out · Mark available
- **Toasts:** {item} sold out on POS, Kiosk, Mini Program and Mobile App · {item} available on POS, Kiosk, Mini Program and Mobile App · Menu updated ({count} items, {changes} changes) · That change wasn't made. Try again. · No connection. Check the item once you're back online.
- **Offline:** Changing availability needs a connection.
- **Empty:** No items match “{query}” · Try another name, or clear the search. · Clear search · Nothing is sold out · Items marked sold out on any channel show here. · No items in this category · Pick All categories to see every item. · Show all

## 6. Tests (`test/features/availability/`)

- `availability_repository_test` (`ApiHarness`): call 6's rows; one channel sends one key, all four send four.
- `availability_list_test`: each filter and all three together; the count over the whole menu; accents; an item off on one channel counts as sold out.
- `availability_screen_test` (`pumpOrderScreen`, `FakeSyncServer`): sold out, then the tile behind reads Sold out and the ticket keeps its line, which still sells; one switch, silent; a failure taken back; taps ignored while sending; offline, then back; training; another till's change; filters kept after Done; from a table's ticket; a 100-letter name in each language.
- `order_screen_test.dart` (181) expects "Not available yet" from the pencil: it now expects the dialog.

**New goldens** (`t15b_golden_test.dart`): `f14_item_availability`, `t15b_sold_out`, `t15b_no_match`, `t15b_offline`. No existing golden changes: the pencil looks the same, and the moved search field and `ItemPhoto` must draw as before (f04, f11, f12, the c and b goldens).

**Checks:** as slice-T10.md.

## 7. Questions for the user

**1. The Kiosk, Mini Program and Mobile App switches do nothing yet.** The server stores them, but no channel reads them (Mini Program waits for B12b's decision 2; no kiosk or mobile app backend exists), and the Back Office has no GrabFood or Foodpanda stock page. So "sold out on … Mini Program" would not stop Mini Program orders.
(a) all four as the prototype, with its footer; (b) only POS until a channel is connected, without the footer. Recommended: (a) now, and (b) for any outlet that goes live before its channels are connected. **Default: (a).**
