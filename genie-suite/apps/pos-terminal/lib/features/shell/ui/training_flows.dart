import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/app/router.dart' show Routes;
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/widgets/toasts.dart';
import 'package:pos_terminal/features/lock/domain/business_day.dart';
import 'package:pos_terminal/features/pairing/domain/device_session.dart';
import 'package:pos_terminal/features/shell/domain/shell_tab.dart';
import 'package:pos_terminal/features/shell/domain/training_mode.dart';
import 'package:pos_terminal/features/staff/domain/signed_in_staff.dart';
import 'package:pos_terminal/features/staff/ui/manager_approval.dart';
import 'package:pos_terminal/features/sync/data/practice_store.dart';
import 'package:pos_terminal/features/sync/domain/order_book.dart';

/// Starts training (slice T16b call 1): only with today's business day open
/// (question 3), with a manager's approval; then "Training mode on". The
/// screen stays where it is.
Future<void> startTraining(BuildContext context, WidgetRef ref) async {
  final l10n = context.l10n;
  final toasts = ref.read(toastsProvider.notifier);
  if (ref.read(trainingModeProvider)) return;
  if (ref.read(businessDayProvider) is! BusinessDayOpen) {
    toasts.show(l10n.trainingOpenDayFirst);
    return;
  }
  final mode = ref.read(trainingModeProvider.notifier);
  final counter = ref.read(deviceSessionProvider).value?.counterName ?? '';
  final approval = await requestApproval(
    context,
    Permission.startTrainingMode,
    what: l10n.trainingWhat(counter),
    approveLabel: l10n.approveTraining,
  );
  if (approval == null) return;
  try {
    await mode.start(approval);
  } on CommandRejected catch (refused) {
    toasts.show(l10n.orderRefused(refused.code), tone: ToastTone.failure);
    return;
  }
  toasts.show(
    l10n.trainingOnToast,
    tone: ToastTone.success,
    aboutModeSwitch: true,
  );
}

/// Ends training (calls 2 and 3), from the switch or the banner, by the
/// one signed in; on the lock, by whoever picks themselves and enters their
/// PIN, who is not signed in by it. From Checkout, whose order is practice,
/// the screen goes home; any other stays. Then "Training mode off".
Future<void> endTraining(BuildContext context, WidgetRef ref) async {
  final l10n = context.l10n;
  final toasts = ref.read(toastsProvider.notifier);
  final mode = ref.read(trainingModeProvider.notifier);
  if (!ref.read(trainingModeProvider)) return;
  var staff = ref.read(signedInStaffProvider);
  if (staff == null) {
    final counter = ref.read(deviceSessionProvider).value?.counterName ?? '';
    staff = await confirmStaff(
      context,
      title: l10n.trainingEndTitle,
      what: l10n.trainingEndWho(counter),
      pinLabel: l10n.clockYourPin,
      confirmLabel: l10n.trainingEndButton,
      noStaffLabel: l10n.clockNoStaff,
    );
    if (staff == null || !context.mounted) return;
  }
  final router = GoRouter.maybeOf(context);
  final atCheckout = router != null && _checkoutIn(router) != null;
  try {
    await mode.end(staffId: staff.id);
  } on CommandRejected catch (refused) {
    toasts.show(l10n.orderRefused(refused.code), tone: ToastTone.failure);
    return;
  }
  if (atCheckout && context.mounted) await leaveForHome(context);
  toasts.show(
    l10n.trainingOffToast,
    tone: ToastTone.success,
    aboutModeSwitch: true,
  );
}

/// Deletes every practice order, for good (call 13), with a manager's
/// approval (question 1); then "Practice orders cleared".
Future<void> clearPractice(BuildContext context, WidgetRef ref) async {
  final l10n = context.l10n;
  final toasts = ref.read(toastsProvider.notifier);
  final practice = ref.read(practiceStoreProvider);
  final count = await practice.count();
  if (count == 0 || !context.mounted) return;
  final counter = ref.read(deviceSessionProvider).value?.counterName ?? '';
  final approval = await requestApproval(
    context,
    Permission.startTrainingMode,
    what: l10n.trainingClearWhat(count, counter),
    approveLabel: l10n.trainingApproveClear,
  );
  if (approval == null) return;
  try {
    await practice.clear();
  } on CommandRejected {
    toasts.show(l10n.trainingEndFirst, tone: ToastTone.failure);
    return;
  }
  toasts.show(l10n.trainingClearedToast, tone: ToastTone.success);
}

/// In training, says "End training first." ([toast], or the app's toast)
/// and answers true: the action touches something real. Else false. Read
/// through [context]'s scope, so a flow given no `WidgetRef` (Find member)
/// asks the same.
bool trainingBlocks(BuildContext context, {void Function(String text)? toast}) {
  final container = ProviderScope.containerOf(context, listen: false);
  if (!container.read(trainingModeProvider)) return false;
  final text = context.l10n.trainingEndFirst;
  (toast ?? container.read(toastsProvider.notifier).show)(text);
  return true;
}

/// The words of a `training_mode` refusal: "End training first." while the
/// till is in [training], else "Training has just ended. Try again." (the
/// server, or an action queued before the end, still had it in training).
String trainingRefused(AppLocalizations l10n, {required bool training}) =>
    training ? l10n.trainingEndFirst : l10n.trainingJustEnded;

/// Whether [refused] says only that the practice session [bookSession] (of
/// the book the action went through, as read when it began; null for the
/// outlet's) ended under it: an action tapped together with End training.
/// Its practice order left with the mode, and the end says so: no toast.
bool practiceEndedUnder(String? bookSession, CommandRejected refused) =>
    bookSession != null && refused.code == RejectionCode.trainingMode.value;

/// Leaves for home with every dialog closed (calls 3 and 5), in the frame
/// that asks: a practice Paid card must not stay over the real till. A
/// Checkout on the Order tab is left for that tab's root, a frame before
/// home: its branch would keep it, paused, behind Tables. Checkout's flows
/// that wait on its dialogs find its order of the other mode
/// ([leftWithMode]) and do nothing more.
Future<void> leaveForHome(BuildContext context) async {
  final router = GoRouter.of(context);
  Navigator.of(
    context,
    rootNavigator: true,
  ).popUntil((route) => route is! PopupRoute);
  if (_checkoutIn(router) case final root?) {
    router.go(root);
    await WidgetsBinding.instance.endOfFrame;
  }
  router.go(Routes.home);
}

/// Whether [order] is of the other mode now: practice of a session that has
/// ended, or that this till is ending (its End on its way, the book a step
/// behind); or real, in training. It left with the mode, and the change of
/// mode says so: Checkout shows no card of it and no toast.
bool leftWithMode(WidgetRef ref, OrderDocument order) {
  final session = order.trainingSessionId;
  if (session != ref.read(orderBookProvider)?.trainingSessionId) return true;
  return session != null &&
      ref.read(trainingModeProvider.notifier).endedHere(session);
}

/// The root of the tab whose Checkout is on screen; null when none is.
String? _checkoutIn(GoRouter router) {
  final path = router.routerDelegate.currentConfiguration.uri.path;
  if (!path.contains('/checkout/')) return null;
  return path.startsWith(Routes.home) ? Routes.home : ShellTab.takeaway.path;
}
