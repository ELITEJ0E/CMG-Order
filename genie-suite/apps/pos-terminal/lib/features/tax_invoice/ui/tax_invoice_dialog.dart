import 'dart:async';

import 'package:flutter/services.dart';
import 'package:flutter/widgets.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/format/money_format.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/widgets/pill_menu.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/core/widgets/pos_dialog.dart';
import 'package:pos_terminal/core/widgets/pos_segmented.dart';
import 'package:pos_terminal/core/widgets/pos_text_field.dart';
import 'package:pos_terminal/features/tax_invoice/domain/tax_invoice_form.dart';
import 'package:pos_terminal/features/tax_invoice/ui/tax_invoice_words.dart';

/// The full tax invoice form (e14; slice T17 calls 6–10, §4): the buyer's
/// details for the whole of [order], starting as [form] (empty, or as typed
/// before a manager's Cancel). Pops with the form once it gives a buyer
/// (Issue tax invoice), or null (Cancel). Not dismissible.
///
/// Issue is always on: with something wrong it marks every wrong field and
/// moves to the first. A field is also judged when the cashier leaves it.
class TaxInvoiceDialog extends StatefulWidget {
  const new({required this.order, required this.form, super.key});

  final OrderDocument order;
  final TaxInvoiceForm form;

  @override
  State<TaxInvoiceDialog> createState() => _TaxInvoiceDialogState();
}

/// The fields typed into, in the form's order.
const List<BuyerField> _typed = [
  BuyerField.name,
  BuyerField.idValue,
  BuyerField.tin,
  BuyerField.sst,
  BuyerField.phone,
  BuyerField.email,
  BuyerField.line1,
  BuyerField.line2,
  BuyerField.postcode,
  BuyerField.city,
];

class _TaxInvoiceDialogState extends State<TaxInvoiceDialog> {
  late TaxInvoiceForm _form = widget.form;
  final _controllers = <BuyerField, TextEditingController>{};
  final _focus = <BuyerField, FocusNode>{};

  /// Round each field with its label and words: what is scrolled into view.
  final Map<BuyerField, GlobalKey> _keys = {
    for (final field in BuyerField.values) field: GlobalKey(),
  };

  /// Answered: a second tap pops nothing more.
  bool _done = false;

  /// The form's height as last laid out.
  double? _height;

  @override
  void initState() {
    super.initState();
    for (final field in _typed) {
      _controllers[field] = TextEditingController(text: _form.text(field));
      final node = FocusNode();
      node.addListener(() {
        if (!mounted) return;
        if (node.hasFocus) {
          _reveal(field);
        } else {
          setState(() => _form = _form.judge(field));
        }
      });
      _focus[field] = node;
    }
  }

  @override
  void dispose() {
    for (final controller in _controllers.values) {
      controller.dispose();
    }
    for (final node in _focus.values) {
      node.dispose();
    }
    super.dispose();
  }

  /// Brings [field], its label and its words into view, after this frame's
  /// layout.
  void _reveal(BuyerField field) {
    WidgetsBinding.instance.addPostFrameCallback((_) => _scrollTo(field));
  }

  void _scrollTo(BuyerField field) {
    final context = _keys[field]!.currentContext;
    if (!mounted || context == null) return;
    for (final policy in const [
      ScrollPositionAlignmentPolicy.keepVisibleAtEnd,
      ScrollPositionAlignmentPolicy.keepVisibleAtStart,
    ]) {
      Scrollable.ensureVisible(context, alignmentPolicy: policy);
    }
  }

  /// The field in use stays in view while the form's height changes: the
  /// dialog goes on resizing for a moment after the keyboard has stopped.
  bool _onMetrics(ScrollMetricsNotification notification) {
    if (notification.depth != 0) return false;
    final height = notification.metrics.viewportDimension;
    if (height == _height) return false;
    _height = height;
    for (final MapEntry(key: field, value: node) in _focus.entries) {
      if (node.hasFocus) _scrollTo(field);
    }
    return false;
  }

  void _issue() {
    if (_done) return;
    final form = _form.judgeAll();
    setState(() => _form = form);
    if (form.toBuyer() == null) {
      final first = form.firstProblem!;
      _focus[first]?.requestFocus();
      _reveal(first);
      return;
    }
    _done = true;
    Navigator.of(context).pop(form);
  }

  void _cancel() {
    if (_done) return;
    _done = true;
    Navigator.of(context).pop();
  }

  Future<void> _chooseState() async {
    // The keyboard closes first, so the menu opens under the field where
    // it then stands.
    FocusManager.instance.primaryFocus?.unfocus();
    await WidgetsBinding.instance.endOfFrame;
    final anchor = _keys[BuyerField.state]!.currentContext;
    if (!mounted || anchor == null || !anchor.mounted) return;
    final chosen = await showPillMenu<MalaysianState?>(
      anchor,
      options: MalaysianState.values,
      chosen: _form.state,
      word: (state) => state?.placeName ?? '',
      alignStart: true,
    );
    if (!mounted) return;
    setState(
      () => _form = chosen == null
          ? _form.judge(BuyerField.state)
          : _form.withState(chosen),
    );
  }

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final order = widget.order;
    final shown = _form.shown;

    final amount = formatRinggit(order.bill.total);
    final gap = SizedBox(height: tokens.space.x4);

    Widget field(BuyerField field) => _Field(
      key: _keys[field],
      label: l10n.taxInvoiceLabel(field, _form.idType),
      problem: switch (shown[field]) {
        final problem? => l10n.taxInvoiceProblem(field, problem),
        null => null,
      },
      child: _input(field, invalid: shown.containsKey(field)),
    );

    Widget halves(BuyerField left, BuyerField right) => Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Expanded(child: field(left)),
        SizedBox(width: tokens.space.x4),
        Expanded(child: field(right)),
      ],
    );

    return NotificationListener<ScrollMetricsNotification>(
      onNotification: _onMetrics,
      child: PosDialog(
        title: l10n.taxInvoiceTitle,
        subtitle: order.split == null
            ? l10n.taxInvoiceOrder(order.displayNumber, amount)
            : l10n.taxInvoiceOrderWhole(order.displayNumber, amount),
        footerHint: Padding(
          padding: EdgeInsets.only(right: tokens.space.x2),
          child: Text(
            l10n.taxInvoiceFootLine,
            style: tokens.text.xs.body.copyWith(color: c.inkSubtle),
          ),
        ),
        actions: [
          PosButton(
            label: l10n.actionCancel,
            size: PosButtonSize.lg,
            height: 48,
            variant: PosButtonVariant.tonal,
            onPressed: _cancel,
          ),
          PosButton(
            label: l10n.taxInvoiceIssue,
            size: PosButtonSize.lg,
            height: 48,
            variant: PosButtonVariant.primary,
            keycap: true,
            onPressed: _issue,
          ),
        ],
        body: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            field(BuyerField.name),
            gap,
            _Field(
              label: l10n.taxInvoiceIdType,
              child: PosSegmented<BuyerIdType>(
                segments: [
                  for (final type in BuyerIdType.values)
                    PosSegment(
                      value: type,
                      label: l10n.taxInvoiceIdTypeName(type),
                    ),
                ],
                value: _form.idType,
                onChanged: (type) =>
                    setState(() => _form = _form.withIdType(type)),
              ),
            ),
            gap,
            halves(BuyerField.idValue, BuyerField.tin),
            gap,
            halves(BuyerField.sst, BuyerField.phone),
            gap,
            field(BuyerField.email),
            if (_form.withoutEmail) ...[
              SizedBox(height: tokens.space.x2),
              Text(
                l10n.taxInvoiceNoEmail,
                style: tokens.text.xs.body.copyWith(color: c.inkSubtle),
              ),
            ],
            gap,
            field(BuyerField.line1),
            gap,
            field(BuyerField.line2),
            gap,
            halves(BuyerField.postcode, BuyerField.city),
            gap,
            field(BuyerField.state),
          ],
        ),
      ),
    );
  }

  /// [field]'s input: a large text field, or the State's list.
  Widget _input(BuyerField field, {required bool invalid}) {
    final l10n = context.l10n;
    final hint = l10n.taxInvoiceHint(field, _form.idType);
    if (field == BuyerField.state) {
      return _StateBox(
        state: _form.state,
        hint: hint,
        label: l10n.taxInvoiceLabel(field, _form.idType),
        invalid: invalid,
        onTap: _chooseState,
      );
    }
    final myKad = _form.idType == BuyerIdType.nric;
    return PosTextField(
      controller: _controllers[field]!,
      focusNode: _focus[field],
      hint: hint,
      large: true,
      personal: true,
      invalid: invalid,
      semanticLabel: l10n.taxInvoiceLabel(field, _form.idType),
      keyboardType: switch (field) {
        BuyerField.idValue when myKad => TextInputType.number,
        BuyerField.postcode => TextInputType.number,
        BuyerField.phone => TextInputType.phone,
        BuyerField.email => TextInputType.emailAddress,
        _ => TextInputType.text,
      },
      textCapitalization: switch (field) {
        BuyerField.name ||
        BuyerField.line1 ||
        BuyerField.line2 => TextCapitalization.words,
        BuyerField.city => TextCapitalization.words,
        BuyerField.tin || BuyerField.sst => TextCapitalization.characters,
        BuyerField.idValue when !myKad => TextCapitalization.characters,
        _ => TextCapitalization.none,
      },
      textInputAction: field == BuyerField.city
          ? TextInputAction.done
          : TextInputAction.next,
      onChanged: (text) => setState(() => _form = _form.withText(field, text)),
    );
  }
}

/// A field's label (14/700 slate-700), 8 over its input, and the words of
/// its problem under it (14/600 danger).
class _Field extends StatelessWidget {
  const new({
    required this.label,
    required this.child,
    this.problem,
    super.key,
  });

  final String label;
  final Widget child;
  final String? problem;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final problem = this.problem;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Text(
          label,
          style: tokens.text.xs.bold.body.copyWith(color: c.inkMuted),
        ),
        SizedBox(height: tokens.space.x2),
        child,
        if (problem != null) ...[
          SizedBox(height: tokens.space.x1),
          Text(problem, style: tokens.text.xs.body.copyWith(color: c.danger)),
        ],
      ],
    );
  }
}

/// The State, drawn as a large text field with a chevron; a tap opens the
/// list.
class _StateBox extends StatelessWidget {
  const new({
    required this.state,
    required this.hint,
    required this.label,
    required this.invalid,
    required this.onTap,
  });

  final MalaysianState? state;
  final String hint;
  final String label;
  final bool invalid;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final state = this.state;
    final text = tokens.text.md.bold.copyWith(height: 1.25);
    return Semantics(
      button: true,
      label: label,
      value: state?.placeName,
      child: GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTap: onTap,
        child: Container(
          height: 48,
          padding: const EdgeInsets.symmetric(horizontal: 12),
          decoration: BoxDecoration(
            color: c.surface,
            borderRadius: BorderRadius.circular(12),
            border: Border.all(
              color: invalid ? c.danger : const Color(0xFFC5CDDF),
              width: 1.5,
            ),
          ),
          child: Row(
            children: [
              Expanded(
                child: ExcludeSemantics(
                  child: Text(
                    state?.placeName ?? hint,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: text.copyWith(
                      color: state == null ? c.inkSubtle : c.ink,
                    ),
                  ),
                ),
              ),
              Icon(LucideIcons.chevronDown, size: 20, color: c.inkMuted),
            ],
          ),
        ),
      ),
    );
  }
}
