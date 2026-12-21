import 'package:pos_terminal/core/format/money_format.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/features/tables/domain/floor.dart';
import 'package:pos_terminal/features/tables/domain/table_display.dart';

/// The floor's display text (slice T9 call 20): the domain has none.
extension TablesWords on AppLocalizations {
  /// "Table T3": table [tableId] as [floor] names it; "Table" alone while it
  /// doesn't (no catalogue yet, or a table taken off the floor plan).
  String tableTitle(FloorView? floor, String tableId) =>
      switch (floor?.table(tableId)?.name) {
        final name? => tableTicketTitle(name),
        null => tableTicketTitleUnnamed,
      };

  /// A table's dining time (slice T9c call C7): whole minutes, at least 1:
  /// "1m" … "59m", "1h", "1h 11m".
  String diningTime(Duration dining) {
    final minutes = dining.inMinutes < 1 ? 1 : dining.inMinutes;
    final hours = minutes ~/ 60;
    final rest = minutes % 60;
    if (hours == 0) return tablesMinutes(minutes);
    if (rest == 0) return tablesHours(hours);
    return tablesHoursMinutes(hours, rest);
  }

  /// A Table display chip's label.
  String tableDisplayLabel(TableDisplay display) => switch (display) {
    TableDisplay.amount => tablesDisplayAmount,
    TableDisplay.diningTime => tablesDisplayDiningTime,
    TableDisplay.guests => tablesDisplayGuests,
  };

  /// What a screen reader says for [table]'s tile at [now]: its name and
  /// state, then what the tile shows ([display], in order).
  String tileSemantics(
    FloorTableView table,
    List<TableDisplay> display,
    DateTime now,
  ) => switch (table.state) {
    TableState.free => tablesTileFree(table.name, tablesSeats(table.seats)),
    TableState.seated => _tileValues(
      tablesTileSeated(table.name),
      table,
      display,
      now,
    ),
    TableState.billed => _tileValues(
      tablesTileBilled(table.name),
      table,
      display,
      now,
    ),
  };

  String _tileValues(
    String state,
    FloorTableView table,
    List<TableDisplay> display,
    DateTime now,
  ) => display
      .take(2)
      .fold(
        state,
        (said, shown) => tablesTileValue(said, switch (shown) {
          TableDisplay.amount => formatRinggit(table.amount),
          TableDisplay.diningTime => diningTime(table.diningTime(now)),
          TableDisplay.guests => tablesTileGuests(
            table.guests,
            tablesSeats(table.seats),
          ),
        }),
      );
}
