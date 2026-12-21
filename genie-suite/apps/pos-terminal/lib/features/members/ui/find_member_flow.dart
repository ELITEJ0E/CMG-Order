import 'dart:async';
import 'dart:developer' as developer;

import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/network/api_failure.dart';
import 'package:pos_terminal/core/widgets/pos_dialog.dart';
import 'package:pos_terminal/core/widgets/toasts.dart';
import 'package:pos_terminal/features/members/domain/known_members.dart';
import 'package:pos_terminal/features/members/domain/member_finder.dart';
import 'package:pos_terminal/features/members/domain/member_profile.dart';
import 'package:pos_terminal/features/members/ui/find_member_dialog.dart';
import 'package:pos_terminal/features/members/ui/member_words.dart';
import 'package:pos_terminal/features/order/domain/ticket_controller.dart';
import 'package:pos_terminal/features/order/domain/ticket_source.dart';
import 'package:pos_terminal/features/order/ui/order_actions.dart';
import 'package:pos_terminal/features/pairing/data/device_repository.dart';
import 'package:pos_terminal/features/shell/domain/training_mode.dart';
import 'package:pos_terminal/features/shell/ui/training_flows.dart';

/// Says something in a toast: Checkout's sit over its console.
typedef MemberToast = void Function(
  String text, {
  ToastTone tone,
  ToastAction? action,
});

/// Opens Find member over the order [orderId] (null: the ticket's draft) and
/// does what it ends with: links, saves, changes or removes, each with a
/// toast ([toast]'s, or the screen's). [member] is the order's now. In
/// training it only says to end training first.
Future<void> showFindMember(
  BuildContext context, {
  required TicketSource source,
  required String? orderId,
  required TicketMember? member,
  MemberToast? toast,
}) async {
  final l10n = context.l10n;
  // The row may be gone by the time the dialog answers.
  final container = ProviderScope.containerOf(context, listen: false);
  final say = toast ?? container.read(toastsProvider.notifier).show;
  if (trainingBlocks(context, toast: say)) return;

  final outcome = await showPosDialog<MemberOutcome>(
    context: context,
    // A stray tap beside it would lose what was typed.
    dismissible: false,
    builder: (_) => FindMemberDialog(member: member),
  );
  if (outcome == null) return;

  final ticket = container.read(ticketControllerProvider(source).notifier);
  Future<void> change(Future<void> Function() run) async {
    try {
      await run();
    } on CommandRejected catch (refused) {
      say(
        ticketRefused(
          l10n,
          refused.code,
          training: container.read(trainingModeProvider),
        ),
        tone: ToastTone.failure,
      );
    }
  }

  switch (outcome) {
    case MemberPicked(:final profile, :final already):
      container.read(knownMembersProvider.notifier).remember(profile);
      await change(() async {
        await ticket.setMember(LinkMember(profile.memberId), orderId: orderId);
        say(
          already ? l10n.memberAlready : l10n.memberAddedText(profile),
          tone: ToastTone.success,
        );
      });
    case NumberTaken(:final details):
      await change(() async {
        await ticket.setMember(CaptureMember(details), orderId: orderId);
        say(l10n.memberNumberSavedToast, tone: ToastTone.success);
      });
    case MemberDropped():
      await change(() async {
        final undo = await ticket.removeMember(orderId: orderId);
        say(
          l10n.memberRemoved,
          action: undo == null
              ? null
              : ToastAction(
                  label: l10n.toastUndo,
                  onPressed: () => unawaited(change(() => ticket.undo(undo))),
                ),
        );
      });
    case MemberNeedsTrainingEnded():
      // Blocked in training before it opens: the server hasn't had the end
      // yet.
      say(l10n.trainingJustEnded);
    case MembersGone():
      say(l10n.memberNotOffered, tone: ToastTone.failure);
      try {
        await container.read(deviceRepositoryProvider).refresh();
      } on ApiFailure catch (failure) {
        developer.log(
          'Device refresh failed: request ${failure.requestId}',
          name: 'members',
        );
      }
  }
}
