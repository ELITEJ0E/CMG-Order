import 'package:flutter/foundation.dart';
import 'package:riverpod_annotation/riverpod_annotation.dart';

part 'pin_attempts.g.dart';

/// Where a PIN pad is: each keeps its own count.
enum PinPad { signIn, approval }

/// Wrong PINs in a row for the person picked on a PIN pad.
@immutable
class PinAttemptsState {
  const new({this.staffId, this.wrong = 0});

  /// Three wrong PINs lock the pad until someone else is picked.
  static const limit = 3;

  final String? staffId;
  final int wrong;

  bool get locked => wrong >= limit;
  int get triesLeft => limit - wrong;

  @override
  bool operator ==(Object other) =>
      other is PinAttemptsState &&
      other.staffId == staffId &&
      other.wrong == wrong;

  @override
  int get hashCode => Object.hash(staffId, wrong);
}

/// Counts wrong PINs for whoever is picked on a [PinPad]. Kept outside the
/// screen, so leaving and coming back does not reset a locked pad: only
/// picking someone else, or a right PIN, does.
@Riverpod(keepAlive: true)
class PinAttempts extends _$PinAttempts {
  @override
  PinAttemptsState build(PinPad pad) => const PinAttemptsState();

  /// Picks [staffId]. Picking the person already picked keeps their count.
  void pick(String staffId) {
    if (state.staffId != staffId) state = PinAttemptsState(staffId: staffId);
  }

  void wrong() =>
      state = PinAttemptsState(staffId: state.staffId, wrong: state.wrong + 1);

  void right() => state = PinAttemptsState(staffId: state.staffId);
}
