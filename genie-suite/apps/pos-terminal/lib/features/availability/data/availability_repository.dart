import 'dart:developer' as developer;

import 'package:pos_terminal/core/network/api_client.dart';
import 'package:pos_terminal/core/network/api_failure.dart';
import 'package:pos_terminal/features/availability/domain/sale_channel.dart';
import 'package:riverpod_annotation/riverpod_annotation.dart';
import 'package:terminal_api/terminal_api.dart' as api;

part 'availability_repository.g.dart';

/// What the server answered to a change of an item's availability.
sealed class AvailabilityResult {
  const new();
}

/// Changed: the item's availability at the outlet now, on every channel.
final class AvailabilitySet extends AvailabilityResult {
  const new(this.channels);

  final ItemChannels channels;
}

/// The counter is in training, which must not change the real menu.
final class AvailabilityTraining extends AvailabilityResult {
  const new();
}

/// No answer: the change may have arrived all the same.
final class AvailabilityOffline extends AvailabilityResult {
  const new();
}

/// Refused, or answered with something that can't be read.
final class AvailabilityFailed extends AvailabilityResult {
  const new();
}

/// Marks an item sold out or available at the outlet (86), at once: not a
/// sync command, since a till with no connection can't tell the other
/// channels. It answers in an [AvailabilityResult] and never throws.
class AvailabilityRepository {
  new(this._api);

  final api.TerminalApi _api;

  /// Sets [changes] on the item [itemId]; the channels left out keep theirs.
  /// [staffId] is who did it, for the server's record.
  Future<AvailabilityResult> set(
    String itemId,
    ItemChannels changes, {
    required String staffId,
  }) async {
    try {
      final answer = (await apiCall(
        () => _api.availability.terminalAvailabilityUpdate(
          item: itemId,
          body: api.TerminalAvailabilityUpdateRequest(
            staffId: staffId,
            pos: changes[SaleChannel.pos],
            kiosk: changes[SaleChannel.kiosk],
            miniProgram: changes[SaleChannel.miniProgram],
            mobileApp: changes[SaleChannel.mobileApp],
          ),
        ),
      )).data!;
      return AvailabilitySet({
        SaleChannel.pos: answer.pos,
        SaleChannel.kiosk: answer.kiosk,
        SaleChannel.miniProgram: answer.miniProgram,
        SaleChannel.mobileApp: answer.mobileApp,
      });
    } on ApiFailure catch (failure) {
      developer.log(
        'Item availability: $failure (${failure.requestId})',
        name: 'availability',
      );
      return switch (failure) {
        ApiProblem(code: 'training_mode') => const AvailabilityTraining(),
        ApiUnreachable() => const AvailabilityOffline(),
        _ => const AvailabilityFailed(),
      };
    }
  }
}

@Riverpod(keepAlive: true)
AvailabilityRepository availabilityRepository(Ref ref) =>
    AvailabilityRepository(ref.watch(terminalApiProvider));
