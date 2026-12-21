import 'dart:convert';

import 'package:meta/meta.dart';
import 'package:pos_rules/src/menu/modifiers.dart';
import 'package:pos_rules/src/money/money.dart';
import 'package:pos_rules/src/rule_violation.dart';
import 'package:pos_rules/src/status.dart';
import 'package:pos_rules/src/value_enum.dart';

/// How an order is served: the values of the CDP's `OrderCompleted.v1`
/// `order_type`. Only dine-in has table service, so only it pays a service
/// charge; a takeaway or delivery order is eaten elsewhere, so every line of
/// it is takeaway.
enum OrderType implements ValueEnum {
  dineIn('dine_in'),
  takeaway('takeaway'),
  delivery('delivery');

  new(this.value);

  @override
  final String value;

  bool get hasTableService => this == dineIn;

  /// Whether [line] is eaten elsewhere: the whole order is, or the line was
  /// flipped to takeaway at the table.
  bool isTakeaway(Line line) => this != dineIn || line.takeaway;
}

/// One line of an order: an item at its unit price (the item's price plus its
/// options, see [ModifierSelection.unitPrice]), a quantity, a note, whether it
/// is takeaway, and the item discount pinned to it, if any.
@immutable
final class Line {
  /// An [InvalidAmount] when [unitPrice] is negative, then an
  /// [InvalidQuantity] when [quantity] is below 1.
  new({
    required this.id,
    required this.itemId,
    required this.categoryId,
    required this.unitPrice,
    required this.quantity,
    List<SelectedOption> options = const [],
    this.note = '',
    this.takeaway = false,
    this.discountId,
    this.status = LineStatus.unsent,
  }) : options = List.unmodifiable(options) {
    unitPrice.checkNotNegative('A unit price');
    if (quantity < 1) throw InvalidQuantity('A line quantity', quantity);
  }

  final String id;
  final String itemId;
  final String categoryId;
  final Money unitPrice;
  final int quantity;
  final List<SelectedOption> options;
  final String note;
  final bool takeaway;

  /// The id of the item discount pinned to this line, if any.
  final String? discountId;
  final LineStatus status;

  /// The unit price times the quantity: the line's share of the bill's gross.
  Money get gross => unitPrice * quantity;

  /// Whether [other] is the same unsent line as this one ([LineMergeKey]).
  bool canMergeWith(Line other) {
    final mine = LineMergeKey.of(this);
    return mine != null && mine == LineMergeKey.of(other);
  }

  /// This line with [other]'s quantity added: the line kept is this one, in
  /// its place. A [LinesCannotMerge] unless [canMergeWith].
  Line mergeWith(Line other) {
    if (!canMergeWith(other)) {
      throw LinesCannotMerge(intoLineId: id, otherLineId: other.id);
    }
    return _with(quantity: quantity + other.quantity);
  }

  /// This line in [to]; an [IllegalTransition] when its status may not move
  /// there.
  Line transitionTo(LineStatus to) => _with(status: status.transitionTo(to));

  Line _with({int? quantity, LineStatus? status}) => Line(
    id: id,
    itemId: itemId,
    categoryId: categoryId,
    unitPrice: unitPrice,
    quantity: quantity ?? this.quantity,
    options: options,
    note: note,
    takeaway: takeaway,
    discountId: discountId,
    status: status ?? this.status,
  );
}

/// What makes two lines the same line: the item, its unit price, its options
/// and their quantities (in any order), the note (trimmed, any case), the
/// takeaway flag and the discount pinned to it. Only unsent lines have a key:
/// a sent line belongs to its kitchen round and a voided one is history. An
/// order stops merging altogether once a split or a payment has started; that
/// is the order's rule, not the line's.
@immutable
final class LineMergeKey {
  const new _(this.value);

  /// The key of [line], or null unless it is unsent.
  static LineMergeKey? of(Line line) {
    if (line.status != LineStatus.unsent) return null;

    final options = <(String, String, int)>[
      for (final MapEntry(key: groupId, value: chosen) in ModifierSelection(
        line.options,
      ).quantities.entries)
        for (final MapEntry(key: optionId, value: quantity) in chosen.entries)
          (groupId, optionId, quantity),
    ]..sort(_compareOptions);

    return LineMergeKey._(
      jsonEncode([
        line.itemId,
        line.unitPrice.sen,
        [
          for (final (group, option, qty) in options) [group, option, qty],
        ],
        _asciiLower(phpTrim(line.note)),
        line.takeaway,
        line.discountId,
      ]),
    );
  }

  /// A canonical string of the key, usable as a lookup key. It is this
  /// package's own: compare keys within the app, never with the backend's.
  final String value;

  @override
  bool operator ==(Object other) =>
      other is LineMergeKey && other.value == value;

  @override
  int get hashCode => value.hashCode;

  @override
  String toString() => 'LineMergeKey($value)';

  /// The ASCII letters lowered, nothing else, as the backend's `strtolower`:
  /// Unicode case tables differ between PHP and Dart, and a line must merge
  /// on the tablet exactly when it does on the server.
  static String _asciiLower(String note) =>
      String.fromCharCodes(note.codeUnits.map(_asciiLowerUnit));

  static int _asciiLowerUnit(int unit) =>
      unit >= 0x41 && unit <= 0x5A ? unit + 0x20 : unit;

  /// By group, then option (code unit order), then quantity: a total order,
  /// so the same options in any order give one key.
  static int _compareOptions((String, String, int) a, (String, String, int) b) {
    final byGroup = a.$1.compareTo(b.$1);
    if (byGroup != 0) return byGroup;
    final byOption = a.$2.compareTo(b.$2);
    if (byOption != 0) return byOption;
    return a.$3.compareTo(b.$3);
  }
}

/// [text] without the characters PHP's `trim` strips from either end: space,
/// tab, line feed, carriage return, NUL and vertical tab. Dart's
/// `String.trim` strips every Unicode space instead (a no-break space too), so
/// a note would compare differently in the app and on the server.
String phpTrim(String text) {
  bool isTrimmed(int unit) =>
      unit == 0x20 || // space
      unit == 0x09 || // tab
      unit == 0x0A || // line feed
      unit == 0x0D || // carriage return
      unit == 0x00 || // NUL
      unit == 0x0B; // vertical tab

  var start = 0;
  var end = text.length;
  while (start < end && isTrimmed(text.codeUnitAt(start))) {
    start++;
  }
  while (end > start && isTrimmed(text.codeUnitAt(end - 1))) {
    end--;
  }
  return text.substring(start, end);
}
