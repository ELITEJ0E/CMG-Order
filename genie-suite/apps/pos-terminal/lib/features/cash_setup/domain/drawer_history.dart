import 'package:flutter/foundation.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/features/cash_setup/domain/drawer.dart';
import 'package:riverpod_annotation/riverpod_annotation.dart';

part 'drawer_history.g.dart';

/// One row of Drawer history (g13): a movement of one of the counter's
/// sessions of the day. Cash sales are not rows (the prototype's log has
/// none).
///
/// The screen words it by [kind]: `opening_float` "Opening float",
/// `float_added` "Float added", `cash_pickup` "Cash pickup", `no_sale`
/// "Drawer opened", `count` "Drawer closed"; the amount from [change]
/// ("+RM 200.00" green, "−RM 800.00" crimson, null "No change"); the line
/// under "{time}, {short name}", then the [reason] in brackets, and for a
/// count that matched "(Counted, exact)".
@immutable
final class DrawerHistoryRow {
  const new({
    required this.kind,
    required this.change,
    required this.at,
    required this.staffId,
    required this.staffName,
    required this.reason,
    required this.countedExact,
  });

  final MovementKind kind;

  /// The cash it moved, signed: positive in, negative out; null for a
  /// movement that moves none (`no_sale`, `count`).
  final Money? change;

  /// When, on the outlet's clock.
  final DateTime at;

  final String staffId;

  /// The staff member's short name; null for one this tablet does not
  /// know.
  final String? staffName;

  /// The reason given, its first letter capitalised ("Change money"); null
  /// for none (an opening float, a count that matched).
  final String? reason;

  /// A count with no variance.
  final bool countedExact;

  @override
  bool operator ==(Object other) =>
      other is DrawerHistoryRow &&
      other.kind == kind &&
      other.change == change &&
      other.at == at &&
      other.staffId == staffId &&
      other.staffName == staffName &&
      other.reason == reason &&
      other.countedExact == countedExact;

  @override
  int get hashCode =>
      Object.hash(kind, change, at, staffId, staffName, reason, countedExact);

  @override
  String toString() =>
      'DrawerHistoryRow(${kind.value}, $change, $at, $staffName, $reason)';
}

/// [drawer]'s movements across its sessions, newest first.
List<DrawerHistoryRow> drawerHistory(CounterDrawer drawer) {
  final rows = <DrawerHistoryRow>[
    for (final session in drawer.sessions)
      for (final movement in session.movements)
        DrawerHistoryRow(
          kind: movement.kind,
          change: switch (movement.kind) {
            MovementKind.openingFloat ||
            MovementKind.floatAdded => movement.amount,
            MovementKind.cashPickup => -movement.amount,
            MovementKind.noSale || MovementKind.count => null,
          },
          at: drawer.local(movement.occurredAt),
          staffId: movement.staffId,
          staffName: drawer.nameOf(movement.staffId),
          reason: capitalised(movement.reason),
          countedExact:
              movement.kind == MovementKind.count &&
              (session.variance?.isZero ?? false),
        ),
  ];
  // Stable: two movements at the same instant keep their log's order,
  // reversed.
  return [
    for (final (_, row)
        in rows.indexed.toList()..sort((a, b) {
          final byTime = b.$2.at.compareTo(a.$2.at);
          return byTime != 0 ? byTime : b.$1.compareTo(a.$1);
        }))
      row,
  ];
}

/// [text] with its first letter upper-cased; null for null or blank.
String? capitalised(String? text) {
  final trimmed = text?.trim();
  if (trimmed == null || trimmed.isEmpty) return null;
  return trimmed[0].toUpperCase() + trimmed.substring(1);
}

/// Drawer history's rows (and the rail badge's count); empty while the
/// drawer is not read yet.
@riverpod
List<DrawerHistoryRow> drawerHistoryRows(Ref ref) {
  final drawer = ref.watch(currentDrawerProvider);
  return drawer == null ? const [] : drawerHistory(drawer);
}
