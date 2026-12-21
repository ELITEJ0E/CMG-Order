import 'package:flutter/foundation.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/features/staff/domain/signed_in_staff.dart';
import 'package:pos_terminal/features/sync/domain/order_book.dart';
import 'package:pos_terminal/features/tables/domain/floor.dart';
import 'package:pos_terminal/features/tables/domain/move_merge.dart';
import 'package:pos_terminal/features/tables/domain/table_actions.dart';
import 'package:riverpod_annotation/riverpod_annotation.dart';

part 'move_merge_session.g.dart';

/// How a table's tile shows while Move or Merge picks tables: [pick] can be
/// tapped, [picked] is (a tap takes it back), [dim] can't; [none] out of the
/// mode.
enum TilePick { none, pick, picked, dim }

/// Move or Merge running on the floor: the [picks] so far, and whether the
/// confirmed command is being applied ([busy]).
@immutable
final class MoveMergeState {
  const new(this.picks, {this.busy = false});

  final MoveMerge picks;

  /// From Confirm until its command is applied: nothing can be tapped.
  final bool busy;

  /// How [table]'s tile shows on [floor], worked out on the floor as it is
  /// now, so a table that changes elsewhere changes its tile at once.
  TilePick pickOf(FloorTableView table, FloorView floor) {
    if (picks.isPicked(table.id)) return TilePick.picked;
    return picks.canPick(table, floor) ? TilePick.pick : TilePick.dim;
  }

  @override
  bool operator ==(Object other) =>
      other is MoveMergeState && other.picks == picks && other.busy == busy;

  @override
  int get hashCode => Object.hash(picks, busy);
}

/// What became of a confirmed move or merge. [MoveMergeDone] and
/// [MoveMergeRefused] name the two tables.
sealed class MoveMergeOutcome {
  const new();
}

/// [from]'s order is at [to], or on [to]'s bill.
final class MoveMergeDone extends MoveMergeOutcome {
  const new(this.mode, {required this.from, required this.to});

  final MoveMergeMode mode;
  final String from;
  final String to;
}

/// The tables picked can't be picked any more: one was seated, paid (and
/// perhaps seated again) or taken off the floor since.
final class MoveMergeChanged extends MoveMergeOutcome {
  const new();
}

/// The command was refused with [code] (a `RejectionCode`'s, or a bill
/// rule's); both orders are as they were.
final class MoveMergeRefused extends MoveMergeOutcome {
  const new(this.code, {required this.from, required this.to});

  final String code;
  final String from;
  final String to;
}

/// The floor's Move or Merge mode (slice T9 call 15), null out of it. It
/// outlives the floor page's widgets, as a table's ticket starts it from
/// another route; leaving Tables ends it (the router), and so do signing out
/// and training starting or ending.
@Riverpod(keepAlive: true)
class MoveMergeSession extends _$MoveMergeSession {
  @override
  MoveMergeState? build() {
    ref.listen(signedInStaffProvider, (_, staff) {
      if (staff == null) state = null;
    });
    // The tables picked are another mode's now.
    ref.listen(orderBookProvider, (_, _) => state = null);
    return null;
  }

  /// Starts [mode], with table [from] picked when a ticket starts it.
  void start(MoveMergeMode mode, {FloorTableView? from}) =>
      state = MoveMergeState(
        from == null ? MoveMerge(mode) : MoveMerge.picked(mode, from),
      );

  /// Table [tableId] tapped: picked, or taken back when it was. A table that
  /// can't be picked is left alone.
  void tap(String tableId) {
    final picks = _open;
    final floor = ref.read(floorViewProvider);
    final table = floor?.table(tableId);
    if (picks == null || table == null || !picks.canPick(table, floor!)) {
      return;
    }
    state = MoveMergeState(picks.pick(table));
  }

  /// Takes the first table back, and the second with it.
  void unpickFirst() {
    if (_open case final picks?) state = MoveMergeState(picks.unpickFirst());
  }

  /// Takes the second table back.
  void unpickSecond() {
    if (_open case final picks?) state = MoveMergeState(picks.unpickSecond());
  }

  /// Ends the mode; nothing changes.
  void end() => state = null;

  /// Moves or merges the tables picked and ends the mode, whatever the
  /// outcome. Null, doing nothing, unless both are picked and no other
  /// confirm is running.
  Future<MoveMergeOutcome?> confirm() async {
    final picks = _open;
    if (picks == null || !picks.ready) return null;
    final floor = ref.read(floorViewProvider);
    final from = floor?.table(picks.from!.id);
    final to = floor?.table(picks.to!.id);
    if (from == null || to == null || !picks.stillValid(floor!)) {
      state = null;
      return const MoveMergeChanged();
    }
    final running = MoveMergeState(picks, busy: true);
    state = running;
    try {
      final actions = ref.read(tableActionsProvider.notifier);
      switch (picks.mode) {
        case MoveMergeMode.move:
          await actions.move(orderId: from.order!.id, tableId: to.id);
        case MoveMergeMode.merge:
          await actions.merge(
            sourceOrderId: from.order!.id,
            targetOrderId: to.order!.id,
          );
      }
      return MoveMergeDone(picks.mode, from: from.name, to: to.name);
    } on CommandRejected catch (refused) {
      return MoveMergeRefused(refused.code, from: from.name, to: to.name);
    } finally {
      // Unless it was ended meanwhile, and perhaps started again.
      if (identical(state, running)) state = null;
    }
  }

  /// The picks while they can be changed.
  MoveMerge? get _open => switch (state) {
    MoveMergeState(busy: false, :final picks) => picks,
    _ => null,
  };
}
