import 'dart:ui';

import 'package:flutter/foundation.dart';

/// The languages the POS speaks. [label] is each one's own name, as the
/// prototype's switch shows it (EN / BM / 中文), the same in every language.
enum AppLanguage {
  en('EN', Locale('en')),
  ms('BM', Locale('ms')),
  zh('中文', Locale('zh'));

  new(this.label, this.locale);

  final String label;
  final Locale locale;
}

/// Where the navigation sits: a bar across the top (the default: the brief's
/// and the prototype code's), or the dark 88px rail on the left.
enum NavLayout { topBar, sideRail }

/// What a table's tile on the floor shows besides its name (the floor's
/// ⋯ Table display, slice T9 call 16).
enum TableDisplay { amount, diningTime, guests }

/// The floor's Table display: one or two of [TableDisplay], oldest picked
/// first.
@immutable
class TableDisplayChoice {
  const new(this.shown);

  /// [shown] as kept (read back from the device): each once, the newest
  /// two; none reads as [standard].
  factory of(List<TableDisplay> shown) {
    final once = shown.toSet().toList();
    return once.isEmpty
        ? standard
        : TableDisplayChoice(
            List.unmodifiable(once.skip(once.length > 2 ? once.length - 2 : 0)),
          );
  }

  /// Amount and Dining time (the prototype's).
  static const standard = TableDisplayChoice([
    TableDisplay.amount,
    TableDisplay.diningTime,
  ]);

  final List<TableDisplay> shown;

  bool shows(TableDisplay display) => shown.contains(display);

  /// [display] switched: on, it is added and the older of two dropped; off,
  /// it is removed, unless it is the last one shown.
  TableDisplayChoice toggle(TableDisplay display) {
    if (!shows(display)) return TableDisplayChoice.of([...shown, display]);
    if (shown.length == 1) return this;
    return TableDisplayChoice.of([
      for (final each in shown)
        if (each != display) each,
    ]);
  }

  @override
  bool operator ==(Object other) =>
      other is TableDisplayChoice && listEquals(other.shown, shown);

  @override
  int get hashCode => Object.hashAll(shown);
}

/// This device's own settings, kept on the device (Counter & modes; the
/// floor's Table display).
@immutable
class DeviceSettings {
  const new({
    this.language = AppLanguage.en,
    this.layout = NavLayout.topBar,
    this.tableDisplay = TableDisplayChoice.standard,
  });

  final AppLanguage language;
  final NavLayout layout;
  final TableDisplayChoice tableDisplay;

  DeviceSettings copyWith({
    AppLanguage? language,
    NavLayout? layout,
    TableDisplayChoice? tableDisplay,
  }) => DeviceSettings(
    language: language ?? this.language,
    layout: layout ?? this.layout,
    tableDisplay: tableDisplay ?? this.tableDisplay,
  );

  @override
  bool operator ==(Object other) =>
      other is DeviceSettings &&
      other.language == language &&
      other.layout == layout &&
      other.tableDisplay == tableDisplay;

  @override
  int get hashCode => Object.hash(language, layout, tableDisplay);
}
