import 'package:flutter/services.dart';
import 'package:flutter/widgets.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/core/widgets/pos_dialog.dart';
import 'package:pos_terminal/core/widgets/pos_text_field.dart';

/// Email receipt (e16): the customer's address, checked as the contract
/// checks it ([ReceiptRequested.isEmail], stricter than the prototype's
/// pattern). Pops with the address on Send receipt, null on Cancel.
class EmailReceiptDialog extends StatefulWidget {
  const new({super.key});

  @override
  State<EmailReceiptDialog> createState() => _EmailReceiptDialogState();
}

class _EmailReceiptDialogState extends State<EmailReceiptDialog> {
  final _email = TextEditingController();

  String get _address => _email.text.trim();

  bool get _valid => ReceiptRequested.isEmail(_address);

  @override
  void dispose() {
    _email.dispose();
    super.dispose();
  }

  void _send() {
    if (_valid) Navigator.of(context).pop(_address);
  }

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    return PosDialog(
      title: l10n.receiptEmailTitle,
      subtitle: l10n.receiptEmailSubtitle,
      width: PosDialogWidth.narrow,
      // `.k-dlg-help`: why Send waits, until the address reads as one.
      footerHint: _valid
          ? null
          : Text(
              l10n.receiptEmailHelp,
              style: tokens.text.xs.body.copyWith(color: c.inkSubtle),
            ),
      // `.k-btn.lg` in `.sh-foot`: 48 tall, 24 in, md heavy.
      actions: [
        PosButton(
          label: l10n.actionCancel,
          size: PosButtonSize.lg,
          height: 48,
          variant: PosButtonVariant.tonal,
          onPressed: () => Navigator.of(context).pop(),
        ),
        PosButton(
          label: l10n.receiptEmailSend,
          size: PosButtonSize.lg,
          height: 48,
          variant: PosButtonVariant.primary,
          keycap: true,
          onPressed: _valid ? _send : null,
        ),
      ],
      body: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Text(
            l10n.receiptEmailLabel,
            style: tokens.text.xs.bold.body.copyWith(color: c.inkMuted),
          ),
          SizedBox(height: tokens.space.x2),
          PosTextField(
            controller: _email,
            hint: l10n.receiptEmailHint,
            large: true,
            maxLength: 254,
            keyboardType: TextInputType.emailAddress,
            textInputAction: TextInputAction.send,
            semanticLabel: l10n.receiptEmailLabel,
            onChanged: (_) => setState(() {}),
            onSubmitted: (_) => _send(),
          ),
          SizedBox(height: tokens.space.x4),
          Text(
            l10n.receiptEmailNote,
            style: tokens.text.sm.body.copyWith(color: c.inkSubtle),
          ),
        ],
      ),
    );
  }
}
