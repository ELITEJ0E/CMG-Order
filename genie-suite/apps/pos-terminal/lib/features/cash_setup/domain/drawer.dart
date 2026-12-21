import 'package:collection/collection.dart';
import 'package:flutter/foundation.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/time/outlet_clock.dart';
import 'package:pos_terminal/features/lock/domain/business_day.dart';
import 'package:pos_terminal/features/pairing/domain/device_session.dart';
import 'package:pos_terminal/features/shell/domain/training_mode.dart';
import 'package:pos_terminal/features/staff/data/staff_repository.dart';
import 'package:pos_terminal/features/staff/domain/approval.dart';
import 'package:pos_terminal/features/staff/domain/signed_in_staff.dart';
import 'package:pos_terminal/features/sync/data/record_store.dart';
import 'package:pos_terminal/features/sync/domain/ids.dart';
import 'package:pos_terminal/features/sync/domain/sync_outbox.dart';
import 'package:riverpod_annotation/riverpod_annotation.dart';

part 'drawer.g.dart';

/// The business day whose drawer sessions Current drawer and Drawer history
/// show in [state]: the open day's (or an earlier one still open), else the
/// day last closed (its counted sessions), else the next.
String drawerBusinessDate(BusinessDayState state) =>
    businessDateOf(switch (state) {
      BusinessDayOpen(:final date) || PreviousDayOpen(:final date) => date,
      BusinessDayClosed(:final closed, :final next) => closed ?? next,
    });

/// This counter's drawer as Current drawer and Drawer history show it
/// (call 3): the counter's sessions of the business day, the open one (or
/// the day's latest) its [session], with what the screens need to word who
/// and when (staff short names, the outlet's time).
@immutable
final class CounterDrawer {
  new({
    required this.counterId,
    required this.counterName,
    required this.businessDate,
    required List<DrawerSessionDocument> sessions,
    required this.dayClosed,
    required this.training,
    required Map<String, String> staffNames,
    required this.timezone,
  }) : sessions = _byOpening(sessions),
       _staffNames = Map.unmodifiable(staffNames);

  static List<DrawerSessionDocument> _byOpening(
    List<DrawerSessionDocument> sessions,
  ) => List.unmodifiable(
    <DrawerSessionDocument>[...sessions]
      ..sort((a, b) => a.openedAt.compareTo(b.openedAt)),
  );

  final String counterId;

  /// "Counter 1".
  final String counterName;

  /// The day the [sessions] are of, `yyyy-MM-dd` ([drawerBusinessDate]).
  final String businessDate;

  /// The counter's sessions of [businessDate], oldest opened first.
  final List<DrawerSessionDocument> sessions;

  /// The business day is closed: the drawer actions are off (call 21).
  final bool dayClosed;

  /// The counter is in training mode: the drawer actions are hidden
  /// (call 24); the figures stay.
  final bool training;

  /// The outlet's time zone, for [local].
  final String timezone;

  final Map<String, String> _staffNames;

  /// The open session, else the day's latest, else null (zeros, "Drawer
  /// closed").
  DrawerSessionDocument? get session =>
      sessions.lastWhereOrNull((s) => s.isOpen) ?? sessions.lastOrNull;

  /// Whether a session is open: the pill reads "Drawer open".
  bool get isOpen => session?.isOpen ?? false;

  /// The ledger's figures of [session].
  DrawerFigures get figures => DrawerFigures.of(session);

  /// Add float may be used: it opens a drawer when none is (call 4).
  bool get canAddFloat => !dayClosed && !training;

  /// Cash pickup, Open drawer and Count & close need an open session.
  bool get canUseOpenDrawer => isOpen && !dayClosed && !training;

  /// When [session] opened, on the outlet's clock (the subtitle's
  /// "opened 10:02 am").
  DateTime? get openedAt => session == null ? null : local(session!.openedAt);

  /// Who opened [session] ("Aisyah R."); null for none or someone this
  /// tablet does not know.
  String? get openedByName =>
      session == null ? null : nameOf(session!.openedBy);

  /// The pickups' part of the Cash pickups row (call 3): one pickup's time
  /// and who took it, more pickups' count, none null.
  PickupNote? get pickupNote {
    final pickups = [
      for (final movement in session?.movements ?? const <Movement>[])
        if (movement.kind == MovementKind.cashPickup) movement,
    ];
    return switch (pickups) {
      [] => null,
      [final only] => OnePickup(
        at: local(only.occurredAt),
        staffName: nameOf(only.staffId),
      ),
      _ => SeveralPickups(pickups.length),
    };
  }

  /// A staff member's short name, or null for one this tablet does not
  /// know.
  String? nameOf(String staffId) => _staffNames[staffId];

  /// [time] on the outlet's clock; the tablet's when the zone is unknown.
  DateTime local(DateTime time) => outletClock(time, timezone);
}

/// The Cash pickups row's note.
@immutable
sealed class PickupNote {
  const new();
}

/// One pickup: "(1:15 pm, Faizal R.)".
final class OnePickup extends PickupNote {
  const new({required this.at, required this.staffName});

  /// On the outlet's clock.
  final DateTime at;
  final String? staffName;

  @override
  bool operator ==(Object other) =>
      other is OnePickup && other.at == at && other.staffName == staffName;

  @override
  int get hashCode => Object.hash(at, staffName);
}

/// More than one: "(3)".
final class SeveralPickups extends PickupNote {
  const new(this.count);

  final int count;

  @override
  bool operator ==(Object other) =>
      other is SeveralPickups && other.count == count;

  @override
  int get hashCode => count.hashCode;
}

/// Current drawer's ledger (f06): Opening float (the float and the floats
/// added since, as the prototype adds a float to that row), Cash sales,
/// Cash refunds, Cash pickups and Expected in drawer. Zeros with no
/// session.
@immutable
final class DrawerFigures {
  const new({
    required this.openingFloat,
    required this.cashSales,
    required this.cashRefunds,
    required this.pickups,
    required this.expected,
  });

  factory of(DrawerSessionDocument? session) => session == null
      ? none
      : DrawerFigures(
          openingFloat: session.openingFloat + session.floatsAdded,
          cashSales: session.cashSales,
          cashRefunds: session.cashRefunds,
          pickups: session.pickups,
          expected: session.expected,
        );

  static const none = DrawerFigures(
    openingFloat: Money.zero,
    cashSales: Money.zero,
    cashRefunds: Money.zero,
    pickups: Money.zero,
    expected: Money.zero,
  );

  final Money openingFloat;
  final Money cashSales;
  final Money cashRefunds;
  final Money pickups;
  final Money expected;

  /// [counted] less [expected]: negative when short, positive when over,
  /// zero when the count matches (Count & close's line, call 7).
  Money differenceFrom(Money counted) => counted - expected;

  /// Whether a pickup of [amount] leaves cash in the drawer (else the hint
  /// "More than the RM 1,487.45 in the drawer", commit off).
  bool covers(Money amount) => amount <= expected;

  @override
  bool operator ==(Object other) =>
      other is DrawerFigures &&
      other.openingFloat == openingFloat &&
      other.cashSales == cashSales &&
      other.cashRefunds == cashRefunds &&
      other.pickups == pickups &&
      other.expected == expected;

  @override
  int get hashCode =>
      Object.hash(openingFloat, cashSales, cashRefunds, pickups, expected);
}

/// This counter's drawer as it changes; null while the tablet is not paired
/// or the sessions are not read yet.
@riverpod
CounterDrawer? currentDrawer(Ref ref) {
  final device = ref.watch(deviceSessionProvider).value;
  if (device == null) return null;
  final day = ref.watch(businessDayProvider);
  final date = drawerBusinessDate(day);
  final sessions = ref
      .watch(drawerSessionsProvider(device.counterId, date))
      .value;
  if (sessions == null) return null;
  final staff = ref.watch(staffListProvider).value ?? const [];
  return CounterDrawer(
    counterId: device.counterId,
    counterName: device.counterName,
    businessDate: date,
    sessions: sessions,
    dayClosed: day is BusinessDayClosed,
    training: ref.watch(trainingModeProvider),
    staffNames: {for (final member in staff) member.id: member.shortName},
    timezone: device.outletTimezone,
  );
}

/// The drawer actions of Current drawer (call 4, call 5): each one command
/// through [SyncOutbox.submit], applied here first so it works offline,
/// made by the signed-in staff member with the manager's [Approval] (always
/// asked, call 5). Each answers the session as it now stands, and throws
/// the reducers' [CommandRejected], or a [StateError] with no one signed
/// in, the tablet unpaired, or (but for [addFloat]) no drawer open.
@Riverpod(keepAlive: true)
class DrawerActions extends _$DrawerActions {
  @override
  void build() {}

  /// Add float: with no session open, opens one with [amount] as its
  /// opening float (`DrawerOpened`; [reason] only names the approval, the
  /// command has none); else `FloatAdded` with [reason] (the label shown).
  Future<DrawerSessionDocument> addFloat(
    Money amount, {
    required String reason,
    required Approval approval,
  }) async {
    final open = await _openSession(required: false);
    return await _submit(
      open == null
          ? DrawerOpened(
              drawerSessionId: newId(),
              businessDate: commandBusinessDate(ref.read(businessDayProvider)),
              openingFloat: amount,
            )
          : FloatAdded(
              drawerSessionId: open.id,
              amount: amount,
              reason: reason,
            ),
      approval,
      Permission.addFloat,
    );
  }

  /// Cash pickup: [amount] out to the safe.
  Future<DrawerSessionDocument> pickUp(
    Money amount, {
    required String reason,
    required Approval approval,
  }) async {
    final open = (await _openSession())!;
    return await _submit(
      CashPickedUp(drawerSessionId: open.id, amount: amount, reason: reason),
      approval,
      Permission.cashPickup,
    );
  }

  /// Open drawer: no sale, no cash moves.
  Future<DrawerSessionDocument> openWithoutSale({
    required String reason,
    required Approval approval,
  }) async {
    final open = (await _openSession())!;
    return await _submit(
      DrawerOpenedWithoutSale(drawerSessionId: open.id, reason: reason),
      approval,
      Permission.openDrawer,
    );
  }

  /// Count & close: [counted], with the variance [reason] (the label), or
  /// null when the count matches.
  Future<DrawerSessionDocument> count(
    Money counted, {
    required String? reason,
    required Approval approval,
  }) async {
    final open = (await _openSession())!;
    return await _submit(
      DrawerCounted(drawerSessionId: open.id, counted: counted, reason: reason),
      approval,
      Permission.closeDrawer,
    );
  }

  Future<DrawerSessionDocument?> _openSession({bool required = true}) async {
    final device = ref.read(deviceSessionProvider).value;
    if (device == null) throw StateError('The tablet is not paired.');
    final open = await ref
        .read(recordStoreProvider)
        .openDrawerSession(device.counterId);
    if (open == null && required) {
      throw StateError('No drawer is open on this counter.');
    }
    return open;
  }

  Future<DrawerSessionDocument> _submit(
    DrawerCommand command,
    Approval approval,
    Permission permission,
  ) async {
    final staff = ref.read(signedInStaffProvider);
    if (staff == null) throw StateError('No one is signed in.');
    final answers = await ref
        .read(syncOutboxProvider)
        .submit(
          [command],
          staffId: staff.id,
          approval: CommandApproval(approval.approverId, permission),
        );
    return answers.single as DrawerSessionDocument;
  }
}
