import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/widgets/reason_list.dart';
import 'package:pos_terminal/core/widgets/toasts.dart';
import 'package:pos_terminal/features/staff/ui/manager_approval.dart';

/// The manager's approval, then what it approves (T7 call 5): asked once
/// the action's dialog has closed (one overlay at a time), and always, even
/// when the signed-in person holds [permission] (the prototype's rule for
/// drawer and day actions, and refunds). The card is the PIN pad alone
/// (440, g18), with [what] under its title.
///
/// With [reasons], the card asks one first (848, g16) and the [Approval]
/// carries its ID.
///
/// With the approval, [run] records the action and the toast [done] says
/// so (success; none when it answers null). Cancel on the approval records
/// nothing and answers null. A command the reducers refuse
/// ([CommandRejected]) toasts [refused] with its code (failure) and answers
/// null; any other error [run] throws reaches the caller (closing the day's
/// `CloseFailure`). Cash & Setup's drawer actions, End of day and the
/// clock (T7c–T7e) and the order history's refunds (T8) use it for any
/// approved action.
Future<T?> approveAndRun<T>(
  BuildContext context,
  WidgetRef ref,
  Permission permission, {
  required String what,
  required Future<T> Function(Approval approval) run,
  required String? Function(T result) done,
  required String Function(String code) refused,
  List<ReasonChoice> reasons = const [],
  String? approveLabel,
}) async {
  final toasts = ref.read(toastsProvider.notifier);
  final approval = await requestApproval(
    context,
    permission,
    what: what,
    reasons: reasons,
    approveLabel: approveLabel,
  );
  if (approval == null) return null;
  final T result;
  try {
    result = await run(approval);
  } on CommandRejected catch (refusal) {
    toasts.show(refused(refusal.code), tone: ToastTone.failure);
    return null;
  }
  if (done(result) case final text?) {
    toasts.show(text, tone: ToastTone.success);
  }
  return result;
}
