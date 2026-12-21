import 'dart:async';

import 'package:dio/dio.dart' show CancelToken;
import 'package:flutter/foundation.dart';
import 'package:pos_terminal/features/members/data/members_repository.dart';
import 'package:pos_terminal/features/members/domain/known_members.dart';
import 'package:pos_terminal/features/members/domain/member_profile.dart';
import 'package:pos_terminal/features/members/domain/my_phone.dart';
import 'package:pos_terminal/features/shell/data/connection_monitor.dart';
import 'package:pos_terminal/features/shell/domain/connection_status.dart';
import 'package:pos_terminal/features/staff/domain/signed_in_staff.dart';
import 'package:pos_terminal/features/sync/domain/ids.dart';
import 'package:riverpod_annotation/riverpod_annotation.dart';

part 'member_finder.g.dart';

/// Which card Find member shows: the keypad, the sign-up (the number has no
/// member) or the saving of a number (the CDP is out of reach).
enum MemberStep { find, signUp, save }

/// What Find member's status slot says.
enum MemberStatus {
  none,

  /// The order's member, as the dialog opens.
  onOrder,

  /// Find with under nine digits.
  tooShort,

  /// Not `1` and eight or nine digits, or the CDP said so.
  notMobile,
  notFound,

  /// No answer, or the tablet is offline.
  unavailable,
  tooMany,
  found,
}

/// What Find member ended with, for the order it was opened on.
@immutable
sealed class MemberOutcome {
  const new();
}

/// A member to link, known by [profile]. [already]: a sign-up whose number
/// was a member's already.
final class MemberPicked extends MemberOutcome {
  const new(this.profile, {this.already = false});

  final MemberProfile profile;
  final bool already;
}

/// A number to save on the order.
final class NumberTaken extends MemberOutcome {
  const new(this.details);

  final MemberDetails details;
}

final class MemberDropped extends MemberOutcome {
  const new();
}

/// The counter turned out to be in training.
final class MemberNeedsTrainingEnded extends MemberOutcome {
  const new();
}

/// The Tenant turned out to have no CDP.
final class MembersGone extends MemberOutcome {
  const new();
}

/// Find member's state. Its digits are personal data: it has no `toString`
/// of its own and nothing prints it.
@immutable
final class MemberFinderState {
  const new({
    this.digits = '',
    this.step = MemberStep.find,
    this.status = MemberStatus.none,
    this.busy = false,
    this.found,
    this.emailRefused = false,
  });

  /// [MyPhone]'s local digits.
  final String digits;
  final MemberStep step;
  final MemberStatus status;

  /// A search or a sign-up is running: the keypad and main button wait.
  final bool busy;

  /// The member found, not yet linked.
  final MemberProfile? found;

  /// The server refused the sign-up's address.
  final bool emailRefused;

  /// Whether the step's button saves the number instead: there is no CDP to
  /// sign up with, or it did not answer the sign-up.
  bool get saves =>
      step == MemberStep.save ||
      (step == MemberStep.signUp && status == MemberStatus.unavailable);

  MemberFinderState copyWith({
    String? digits,
    MemberStep? step,
    MemberStatus? status,
    bool? busy,
    MemberProfile? found,
    bool? emailRefused,
  }) => MemberFinderState(
    digits: digits ?? this.digits,
    step: step ?? this.step,
    status: status ?? this.status,
    busy: busy ?? this.busy,
    found: found ?? this.found,
    emailRefused: emailRefused ?? this.emailRefused,
  );
}

/// The Find member dialog: a number typed, searched, and then linked,
/// signed up or saved. It lives while the dialog is open; closing it drops
/// the call in flight.
@riverpod
class MemberFinder extends _$MemberFinder {
  final CancelToken _cancel = CancelToken();

  /// A sign-up's `Idempotency-Key`, and the details it is for.
  String? _key;
  (MemberDetails, String)? _keyOf;

  /// [onOrder]: the order has a member already.
  @override
  MemberFinderState build({required bool onOrder}) {
    ref.onDispose(_cancel.cancel);
    return MemberFinderState(
      status: onOrder ? MemberStatus.onOrder : MemberStatus.none,
    );
  }

  void key(String digit) => _type(MyPhone.press(state.digits, digit));
  void backspace() => _type(MyPhone.backspace(state.digits));
  void clear() => _type('');

  void _type(String digits) {
    if (!state.busy) state = MemberFinderState(digits: digits);
  }

  /// Looks the number up. One the CDP would not take is refused here, with
  /// no call; offline there is no call either. An outcome ends the dialog.
  Future<MemberOutcome?> search() async {
    if (state.busy) return null;
    final digits = state.digits;
    MemberFinderState at(MemberStatus status, {MemberProfile? found}) =>
        MemberFinderState(digits: digits, status: status, found: found);

    if (!MyPhone.isComplete(digits)) {
      state = at(MemberStatus.tooShort);
      return null;
    }
    if (!MyPhone.isMobile(digits)) {
      state = at(MemberStatus.notMobile);
      return null;
    }
    if (_offline) {
      state = at(MemberStatus.unavailable);
      return null;
    }
    state = MemberFinderState(digits: digits, busy: true);
    unawaited(ref.read(pointsShownProvider.notifier).refresh());
    final answer = await ref
        .read(membersRepositoryProvider)
        .lookup(MyPhone.e164(digits), cancel: _cancel);
    if (!ref.mounted) return null;
    switch (answer) {
      case MemberFound(:final profile):
        state = at(MemberStatus.found, found: profile);
      case MemberNotFound():
        state = at(MemberStatus.notFound);
      case MemberPhoneRefused():
        state = at(MemberStatus.notMobile);
      case TooManySearches():
        state = at(MemberStatus.tooMany);
      case MembersUnavailable() || MemberEmailRefused():
        state = at(MemberStatus.unavailable);
      case MembersInTraining():
        return const MemberNeedsTrainingEnded();
      case MembersNotOffered():
        return const MembersGone();
    }
    return null;
  }

  /// On to the sign-up of a number with no member, or to saving one the CDP
  /// cannot be asked about.
  void openStep() {
    final step = switch (state.status) {
      MemberStatus.notFound => MemberStep.signUp,
      MemberStatus.unavailable => MemberStep.save,
      _ => null,
    };
    if (step == null || state.busy) return;
    state = MemberFinderState(
      digits: state.digits,
      step: step,
      status: step == MemberStep.signUp
          ? MemberStatus.none
          : MemberStatus.unavailable,
    );
  }

  /// Back to the keypad, with the number and what was known of it.
  void back() {
    if (state.busy) return;
    state = MemberFinderState(
      digits: state.digits,
      status: state.saves ? MemberStatus.unavailable : MemberStatus.notFound,
    );
  }

  void emailChanged() {
    if (state.emailRefused) state = state.copyWith(emailRefused: false);
  }

  /// The step's main button: [details] signed up, or taken to save. With no
  /// answer the step stays as filled in and [MemberFinderState.saves]: the
  /// CDP makes one member of a number, so none is made twice.
  Future<MemberOutcome?> submit(MemberDetails details) async {
    if (state.busy || state.step == MemberStep.find) return null;
    if (state.saves) return NumberTaken(details);
    final staff = ref.read(signedInStaffProvider);
    if (staff == null) return null;
    if (_offline) {
      state = state.copyWith(status: MemberStatus.unavailable);
      return null;
    }
    // The staff member is in the body too.
    final body = (details, staff.id);
    if (_key == null || _keyOf != body) {
      _key = newId();
      _keyOf = body;
    }
    state = state.copyWith(
      busy: true,
      status: MemberStatus.none,
      emailRefused: false,
    );
    final answer = await ref
        .read(membersRepositoryProvider)
        .signUp(
          details,
          staffId: staff.id,
          idempotencyKey: _key!,
          cancel: _cancel,
        );
    if (!ref.mounted) return null;
    switch (answer) {
      case MemberFound(:final profile, :final created):
        return MemberPicked(profile, already: !created);
      case MemberPhoneRefused():
        state = MemberFinderState(
          digits: state.digits,
          status: MemberStatus.notMobile,
        );
      case MemberEmailRefused():
        state = state.copyWith(busy: false, emailRefused: true);
      case TooManySearches():
        state = state.copyWith(busy: false, status: MemberStatus.tooMany);
      case MembersUnavailable() || MemberNotFound():
        state = state.copyWith(busy: false, status: MemberStatus.unavailable);
      case MembersInTraining():
        return const MemberNeedsTrainingEnded();
      case MembersNotOffered():
        return const MembersGone();
    }
    return null;
  }

  bool get _offline => ref.read(connectionMonitorProvider) is ConnectionOffline;
}
