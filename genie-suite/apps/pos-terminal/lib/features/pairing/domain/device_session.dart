import 'package:pos_terminal/core/database/app_database.dart';
import 'package:pos_terminal/core/network/device_token.dart';
import 'package:pos_terminal/features/pairing/data/device_repository.dart';
import 'package:pos_terminal/features/staff/domain/signed_in_staff.dart';
import 'package:riverpod_annotation/riverpod_annotation.dart';

part 'device_session.g.dart';

/// The device this tablet is paired as, or null while it is not paired.
///
/// It follows the local store, so pairing (which stores the device) and a
/// `GET /device` refresh show here. The backend answering that the token is
/// revoked ([DeviceRevocations]) unpairs it: the router then shows pairing.
@Riverpod(keepAlive: true)
class DeviceSession extends _$DeviceSession {
  @override
  Stream<PairedDevice?> build() async* {
    ref.listen(deviceRevocationsProvider, (_, _) => unpair());
    final repository = ref.watch(deviceRepositoryProvider);
    // Clears a pairing cut short (a token with no device, or the reverse).
    await repository.current();
    yield* repository.watch();
  }

  /// Forgets the pairing and everything the device kept, and signs out.
  Future<void> unpair() async {
    ref.read(signedInStaffProvider.notifier).lock();
    await ref.read(deviceRepositoryProvider).forget();
  }
}
