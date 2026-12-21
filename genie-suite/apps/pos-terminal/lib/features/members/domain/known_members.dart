import 'package:pos_terminal/core/time/clock.dart';
import 'package:pos_terminal/features/lock/domain/business_day.dart';
import 'package:pos_terminal/features/members/data/members_repository.dart';
import 'package:pos_terminal/features/members/domain/member_profile.dart';
import 'package:pos_terminal/features/pairing/domain/device_session.dart';
import 'package:riverpod_annotation/riverpod_annotation.dart';

part 'known_members.g.dart';

/// Whether orders here take a member: the Tenant has the CDP.
@riverpod
bool membersOn(Ref ref) =>
    ref.watch(deviceSessionProvider).value?.members ?? false;

/// The members found or signed up on this tablet today, by ID. An order
/// holds the ID alone and the CDP has no lookup by it, so a name is known
/// only while it is here: in memory, until the tablet is unpaired, the
/// business date changes or the app restarts.
@Riverpod(keepAlive: true)
class KnownMembers extends _$KnownMembers {
  @override
  Map<String, MemberProfile> build() {
    ref
      ..listen(pairedDeviceIdProvider, (_, _) => state = const {})
      ..listen(businessDateNowProvider, (_, _) => state = const {});
    return const {};
  }

  void remember(MemberProfile profile) =>
      state = {...state, profile.memberId: profile};
}

/// The paired device's ID; null while there is none.
@Riverpod(keepAlive: true)
String? pairedDeviceId(Ref ref) => ref.watch(deviceSessionProvider).value?.id;

/// The date of the business day sales are filed under; null while none is
/// open.
@Riverpod(keepAlive: true)
DateTime? businessDateNow(Ref ref) => switch (ref.watch(businessDayProvider)) {
  BusinessDayOpen(:final date) || PreviousDayOpen(:final date) => date,
  BusinessDayClosed() => null,
};

/// Whether the till shows points: the loyalty programme is running and is
/// earned at the till. Read with a search, again once an hour old, and kept
/// in memory; false until read, and when it cannot be.
@Riverpod(keepAlive: true)
class PointsShown extends _$PointsShown {
  static const maxAge = Duration(hours: 1);

  DateTime? _readAt;
  bool _reading = false;

  @override
  bool build() {
    ref.listen(pairedDeviceIdProvider, (_, _) {
      _readAt = null;
      state = false;
    });
    return false;
  }

  Future<void> refresh() async {
    final now = ref.read(clockProvider)();
    final readAt = _readAt;
    if (_reading || (readAt != null && now.difference(readAt) < maxAge)) return;
    _reading = true;
    try {
      final device = ref.read(pairedDeviceIdProvider);
      final shown = await ref.read(membersRepositoryProvider).pointsAtTill();
      if (!ref.mounted || device != ref.read(pairedDeviceIdProvider)) return;
      _readAt = shown == null ? null : now;
      state = shown ?? false;
    } finally {
      _reading = false;
    }
  }
}
