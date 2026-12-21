import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/widgets/toasts.dart';
import 'package:pos_terminal/features/shell/domain/training_mode.dart';
import 'package:pos_terminal/features/tax_invoice/domain/tax_invoice_news.dart';
import 'package:pos_terminal/features/tax_invoice/ui/tax_invoice_words.dart';

/// Says in a toast what became of each tax invoice this tablet asked for
/// (slice T17 call 15): the number (success), or why it was declined,
/// found invalid or refused (failure). Sits in the app shell, so the toast
/// comes on whatever page the till is on.
class TaxInvoiceNewsHost extends ConsumerWidget {
  const new({required this.child, super.key});

  final Widget child;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    ref.listen(taxInvoiceNewsDeskProvider, (_, news) {
      if (news == null) return;
      final l10n = context.l10n;
      final (text, tone) = switch (news) {
        TaxInvoiceIssuedNews(:final invoiceNumber) => (
          l10n.taxInvoiceIssuedToast(invoiceNumber),
          ToastTone.success,
        ),
        TaxInvoiceDeclinedNews(:final displayNumber) => (
          l10n.taxInvoiceNotIssuedToast(displayNumber),
          ToastTone.failure,
        ),
        TaxInvoiceInvalidNews(:final displayNumber) => (
          l10n.taxInvoiceInvalidToast(displayNumber),
          ToastTone.failure,
        ),
        TaxInvoiceRefusedNews(:final reason) => (
          l10n.taxInvoiceReasonWords(
            reason,
            training: ref.read(trainingModeProvider),
          ),
          ToastTone.failure,
        ),
      };
      ref.read(toastsProvider.notifier).show(text, tone: tone);
    });
    return child;
  }
}
