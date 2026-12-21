import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/time/clock_format.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/core/widgets/toasts.dart';
import 'package:pos_terminal/features/lock/domain/business_day.dart';
import 'package:pos_terminal/features/shell/ui/training_flows.dart';
import 'package:pos_terminal/features/staff/ui/manager_approval.dart';

/// Shows [child] while a business day is open; while none is, the "Business
/// day closed" card (a08) in its place, where a manager opens the next day.
/// The pages that sell (Tables, Takeaway) sit inside it.
class BusinessDayGate extends ConsumerWidget {
  const new({required this.child, super.key});

  final Widget child;

  @override
  Widget build(BuildContext context, WidgetRef ref) =>
      switch (ref.watch(businessDayProvider)) {
        BusinessDayClosed(:final closed, :final next) => DayClosedView(
          closed: closed,
          next: next,
        ),
        _ => child,
      };
}

class DayClosedView extends ConsumerWidget {
  const new({required this.next, super.key, this.closed});

  final DateTime? closed;
  final DateTime next;

  Future<void> _open(BuildContext context, WidgetRef ref) async {
    // Opening the day is real: not in training (T16b).
    if (trainingBlocks(context)) return;
    final l10n = context.l10n;
    final day = formatShortDay(next, Localizations.localeOf(context));
    final approval = await requestApproval(
      context,
      Permission.openBusinessDay,
      what: l10n.openDayWhat(day),
      approveLabel: l10n.approveAndOpen,
    );
    if (approval == null || !context.mounted) return;
    final toasts = ref.read(toastsProvider.notifier);
    try {
      await ref.read(businessDayProvider.notifier).open(approval);
    } on CommandRejected catch (refused) {
      toasts.show(l10n.dayOpenFailed(refused.code), tone: ToastTone.failure);
      return;
    }
    toasts.show(l10n.dayOpenedToast(day), tone: ToastTone.success);
  }

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final locale = Localizations.localeOf(context);
    final nextDay = formatShortDay(next, locale);
    return Center(
      child: Padding(
        padding: EdgeInsets.all(tokens.space.x6),
        child: Container(
          width: 480,
          padding: const EdgeInsets.all(32),
          decoration: BoxDecoration(
            color: c.surface,
            borderRadius: BorderRadius.circular(20),
            border: Border.all(color: c.line),
          ),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Container(
                width: 76,
                height: 76,
                alignment: Alignment.center,
                decoration: const BoxDecoration(
                  shape: BoxShape.circle,
                  color: Color(0xFFEEF1F6),
                ),
                child: Icon(LucideIcons.moon, size: 38, color: c.inkMuted),
              ),
              SizedBox(height: tokens.space.x3),
              Semantics(
                header: true,
                child: Text(
                  l10n.lockDayClosed,
                  style: tokens.text.lg.copyWith(color: c.ink),
                ),
              ),
              SizedBox(height: tokens.space.x3),
              Text(
                closed == null
                    ? l10n.dayClosedFirst
                    : l10n.dayClosedBody(formatShortDay(closed!, locale)),
                textAlign: TextAlign.center,
                style: tokens.text.sm.copyWith(color: c.inkMuted),
              ),
              SizedBox(height: tokens.space.x6),
              PosButton(
                label: l10n.dayClosedOpen(nextDay),
                variant: PosButtonVariant.primary,
                size: PosButtonSize.lg,
                keycap: true,
                expand: true,
                onPressed: () => _open(context, ref),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
