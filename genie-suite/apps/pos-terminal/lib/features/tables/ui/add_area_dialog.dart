import 'package:flutter/services.dart';
import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/core/widgets/pos_dialog.dart';
import 'package:pos_terminal/core/widgets/pos_text_field.dart';
import 'package:pos_terminal/core/widgets/toasts.dart';

/// Asks for a new area's name (b16): the name, trimmed, or null on Cancel
/// or a tap beside the dialog. A name that is [taken] is said so in a toast,
/// and the dialog stays.
Future<String?> showAddAreaDialog(
  BuildContext context, {
  required bool Function(String name) taken,
}) => showPosDialog<String>(
  context: context,
  builder: (_) => AddAreaDialog(taken: taken),
);

/// "Add area" (the prototype's `p30-area`).
class AddAreaDialog extends ConsumerStatefulWidget {
  const new({required this.taken, super.key});

  final bool Function(String name) taken;

  /// The longest name the server takes.
  static const maxLength = 50;

  @override
  ConsumerState<AddAreaDialog> createState() => _AddAreaDialogState();
}

class _AddAreaDialogState extends ConsumerState<AddAreaDialog> {
  final _text = TextEditingController();

  String get _name => _text.text.trim();

  @override
  void dispose() {
    _text.dispose();
    super.dispose();
  }

  void _add() {
    final name = _name;
    if (name.isEmpty) return;
    if (!widget.taken(name)) {
      Navigator.of(context).pop(name);
      return;
    }
    ref
        .read(toastsProvider.notifier)
        .show(
          context.l10n.floorEditorAreaNameTaken(name),
          // Over the keyboard, which is open while a name is typed.
          placement: (
            centerX: MediaQuery.sizeOf(context).width / 2,
            bottom:
                MediaQuery.viewInsetsOf(context).bottom +
                PosTokens.of(context).space.x6,
          ),
        );
  }

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final l10n = context.l10n;
    return PosDialog(
      title: l10n.floorEditorAddAreaTitle,
      width: PosDialogWidth.narrow,
      // `.k-btn.lg` in `.sh-foot`: 48 tall, 24 in, md heavy.
      actions: [
        PosButton(
          label: l10n.actionCancel,
          size: PosButtonSize.lg,
          height: 48,
          variant: PosButtonVariant.tonal,
          padding: 24,
          onPressed: () => Navigator.of(context).pop(),
        ),
        PosButton(
          label: l10n.floorEditorAddAreaConfirm,
          size: PosButtonSize.lg,
          height: 48,
          variant: PosButtonVariant.primary,
          // Flat while it is off (b16).
          keycap: _name.isNotEmpty,
          onPressed: _name.isEmpty ? null : _add,
        ),
      ],
      body: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Text(
            l10n.floorEditorAreaNameLabel,
            style: tokens.text.xs.bold.body.copyWith(
              color: tokens.colors.inkMuted,
            ),
          ),
          SizedBox(height: tokens.space.x2),
          PosTextField(
            controller: _text,
            hint: l10n.floorEditorAreaNameHint,
            large: true,
            maxLength: AddAreaDialog.maxLength,
            textInputAction: TextInputAction.done,
            semanticLabel: l10n.floorEditorAreaNameLabel,
            onChanged: (_) => setState(() {}),
            // Not `onSubmitted`: Done would close the keyboard, and a name
            // that is refused is corrected at once.
            onEditingComplete: _add,
          ),
        ],
      ),
    );
  }
}
