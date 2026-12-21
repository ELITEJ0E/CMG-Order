import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/format/money_format.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/core/widgets/pos_dialog.dart';
import 'package:pos_terminal/features/checkout/ui/receipt_qr_dialog.dart';
import 'package:pos_terminal/features/shell/domain/training_mode.dart';
import 'package:pos_terminal/features/tax_invoice/domain/tax_invoice_view.dart';
import 'package:pos_terminal/features/tax_invoice/ui/tax_invoice_flow.dart';
import 'package:pos_terminal/features/tax_invoice/ui/tax_invoice_words.dart';

/// What became of [order]'s tax invoice (slice T17 call 12), read live: the
/// number appears while it is open. Pops true for Ask again, null otherwise.
/// [served] is the server's invoices of an order this tablet may not hold.
class TaxInvoiceStatusSheet extends ConsumerWidget {
  const new({required this.order, this.served = const [], super.key});

  final OrderDocument order;
  final List<TaxInvoiceDocument> served;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final view = watchTaxInvoiceView(ref, order, served: served);
    final training = ref.watch(trainingModeProvider);
    final amount = formatRinggit(order.bill.total);

    Color toneColor(TaxInvoiceTone tone) => switch (tone) {
      TaxInvoiceTone.muted => c.inkSubtle,
      TaxInvoiceTone.success => c.positive,
      TaxInvoiceTone.danger => c.danger,
    };

    Widget body(TaxInvoiceView view) {
      final line = l10n.taxInvoiceStageLine(view, training: training);
      final invoice = view.invoice;
      final showQr =
          const {
            TaxInvoiceStage.issued,
            TaxInvoiceStage.stuck,
            TaxInvoiceStage.valid,
          }.contains(view.stage) &&
          invoice?.viewUrl != null;
      final note = tokens.text.sm.bold;
      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Semantics(
            header: true,
            child: Text(
              l10n.taxInvoiceHeadline(view),
              style: tokens.text.lg.copyWith(
                fontSize: 28,
                fontWeight: FontWeight.w800,
                color: c.ink,
              ),
            ),
          ),
          if (line != null) ...[
            SizedBox(height: tokens.space.x2),
            Text(
              line.$1,
              style: tokens.text.sm.copyWith(
                fontWeight: FontWeight.w600,
                color: toneColor(line.$2),
              ),
            ),
          ],
          if (view.stage == TaxInvoiceStage.invalid) ...[
            if (view.errorCodes.isNotEmpty) ...[
              SizedBox(height: tokens.space.x2),
              Text(
                l10n.taxInvoiceErrorCodes(view.errorCodes.join(', ')),
                style: note.copyWith(color: c.inkSubtle),
              ),
            ],
            SizedBox(height: tokens.space.x2),
            Text(
              l10n.taxInvoiceCorrect,
              style: note.copyWith(color: c.inkSubtle),
            ),
          ],
          if (showQr) ...[
            SizedBox(height: tokens.space.x5),
            Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                _Qr(
                  data: invoice!.viewUrl!,
                  caption: l10n.taxInvoiceCustomerScans,
                ),
                SizedBox(width: tokens.space.x4),
                if (view.stage == TaxInvoiceStage.valid &&
                    invoice.validationUrl != null)
                  _Qr(
                    data: invoice.validationUrl!,
                    caption: l10n.taxInvoiceLhdnScan,
                  )
                else
                  Expanded(
                    child: Text(
                      view.stage == TaxInvoiceStage.stuck
                          ? l10n.taxInvoiceStuck
                          : l10n.taxInvoiceChecking,
                      style: note.copyWith(color: c.inkSubtle),
                    ),
                  ),
              ],
            ),
          ],
          if (view.older.isNotEmpty) ...[
            SizedBox(height: tokens.space.x5),
            Container(height: 1, color: c.lineDialog),
            for (final row in view.older)
              Padding(
                padding: EdgeInsets.only(top: tokens.space.x3),
                child: Row(
                  children: [
                    Expanded(
                      child: Text(
                        row.number ?? l10n.taxInvoiceStageRequested,
                        style: note.copyWith(color: c.ink),
                      ),
                    ),
                    Text(
                      l10n.taxInvoiceKindName(row.kind),
                      style: note.copyWith(color: c.inkSubtle),
                    ),
                  ],
                ),
              ),
          ],
        ],
      );
    }

    return PosDialog(
      title: l10n.taxInvoiceSheetTitle,
      subtitle: order.split == null
          ? l10n.taxInvoiceOrder(order.displayNumber, amount)
          : l10n.taxInvoiceOrderWhole(order.displayNumber, amount),
      showClose: true,
      actions: [
        if (view?.askAgain ?? false)
          PosButton(
            label: l10n.taxInvoiceAskAgain,
            size: PosButtonSize.lg,
            height: 48,
            variant: PosButtonVariant.primary,
            onPressed: () => Navigator.of(context).pop(true),
          ),
      ],
      body: view == null ? const SizedBox.shrink() : body(view),
    );
  }
}

class _Qr extends StatelessWidget {
  const new({required this.data, required this.caption});

  final String data;
  final String caption;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    return SizedBox(
      width: 200,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Semantics(
            image: true,
            label: caption,
            child: SizedBox.square(
              dimension: 200,
              child: QrCodeView(data: data),
            ),
          ),
          SizedBox(height: tokens.space.x2),
          Text(
            caption,
            style: tokens.text.xs.body.copyWith(color: tokens.colors.inkSubtle),
          ),
        ],
      ),
    );
  }
}
