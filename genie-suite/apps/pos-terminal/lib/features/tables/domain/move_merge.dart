import 'package:flutter/foundation.dart';
import 'package:pos_terminal/features/tables/domain/floor.dart';

/// The floor's mode bar (slice T9 call 15): move a table's order to a free
/// table, or merge two tables onto one bill.
enum MoveMergeMode { move, merge }

/// Where a [MoveMerge] is: picking the first table, the second, or both
/// picked and ready to confirm.
enum MoveMergeStep { pickFirst, pickSecond, ready }

/// A table picked in Move or Merge: its ID and the order at it then, null for
/// a free one. Another till can pay and seat it again before Confirm, and
/// that party's order isn't the one picked.
typedef PickedTable = ({String id, String? orderId});

/// The tables picked so far in Move or Merge mode: [from] (the order that
/// moves, or the merge's source) and [to] (the free table, or the merge's
/// target). Each step offers only the tables [canPick] allows; the others
/// are faded.
@immutable
final class MoveMerge {
  const new(this.mode, {this.from, this.to});

  /// Started from a table's ticket (its ⋯ Move table, b07): [table] is
  /// picked, the second step next.
  new picked(MoveMergeMode mode, FloorTableView table)
    : this(mode, from: _picked(table));

  final MoveMergeMode mode;
  final PickedTable? from;
  final PickedTable? to;

  static PickedTable _picked(FloorTableView table) =>
      (id: table.id, orderId: table.order?.id);

  /// Whether the table [id] is one of those picked.
  bool isPicked(String id) => id == from?.id || id == to?.id;

  bool get ready => from != null && to != null;

  MoveMergeStep get step => switch ((from, to)) {
    (null, _) => MoveMergeStep.pickFirst,
    (_, null) => MoveMergeStep.pickSecond,
    _ => MoveMergeStep.ready,
  };

  /// Whether [table] is offered at this step on [floor] (the picked ones
  /// are, so a tap takes them back):
  /// - first: a seated or billed table with no payment on its order;
  /// - Move's second: a free table with at least the first's guests as
  ///   seats;
  /// - Merge's second: another seated or billed table with no payment.
  bool canPick(FloorTableView table, FloorView floor) {
    if (isPicked(table.id)) return true;
    final first = floor.table(from?.id ?? '');
    if (first == null) return _canStart(table);
    return _canFollow(first, table);
  }

  /// [table] tapped: a picked table tapped again is taken back (the first
  /// takes both back, the prototype's `pick30`); with the first picked,
  /// [table] is the second, replacing any second picked before (b05, b10).
  /// The screen offers only tables [canPick] allows.
  MoveMerge pick(FloorTableView table) {
    if (table.id == from?.id) return MoveMerge(mode);
    if (table.id == to?.id) return MoveMerge(mode, from: from);
    if (from == null) return MoveMerge.picked(mode, table);
    return MoveMerge(mode, from: from, to: _picked(table));
  }

  /// Takes the first table back, and the second with it.
  MoveMerge unpickFirst() => MoveMerge(mode);

  /// Takes the second table back.
  MoveMerge unpickSecond() => MoveMerge(mode, from: from);

  /// Whether the tables picked can still be picked on [floor] as it is now
  /// (the prototype's "the tables changed" check before Confirm): each is
  /// still on the floor, with the order it was picked with (or none), and
  /// still offered at its step.
  bool stillValid(FloorView floor) {
    final first = _now(from, floor);
    if (from != null && (first == null || !_canStart(first))) return false;
    final second = _now(to, floor);
    return to == null || second != null && _canFollow(first!, second);
  }

  /// [picked] on [floor], unless another party's order is at it now.
  static FloorTableView? _now(PickedTable? picked, FloorView floor) =>
      switch (picked == null ? null : floor.table(picked.id)) {
        final table? when table.order?.id == picked?.orderId => table,
        _ => null,
      };

  static bool _canStart(FloorTableView table) =>
      !table.isFree && !table.holdsPayment;

  bool _canFollow(FloorTableView first, FloorTableView table) => switch (mode) {
    MoveMergeMode.move => table.isFree && table.seats >= first.guests,
    MoveMergeMode.merge =>
      table.id != first.id && !table.isFree && !table.holdsPayment,
  };

  @override
  bool operator ==(Object other) =>
      other is MoveMerge &&
      other.mode == mode &&
      other.from == from &&
      other.to == to;

  @override
  int get hashCode => Object.hash(mode, from, to);
}
