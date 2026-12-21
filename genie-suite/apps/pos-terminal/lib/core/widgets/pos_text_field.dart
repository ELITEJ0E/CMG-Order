import 'package:flutter/services.dart';
import 'package:material_ui/material_ui.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';

/// A one-line or multi-line text field (`.k-input`): a white box with a
/// 1.5px border, indigo while focused, radius 10 (fully rounded for
/// [pill], the menu's Search). It draws on its own transparent Material,
/// since the POS's pages have none.
class PosTextField extends StatefulWidget {
  const new({
    required this.controller,
    super.key,
    this.hint,
    this.icon,
    this.iconColor,
    this.trailing,
    this.maxLength,
    this.maxLines = 1,
    this.minLines,
    this.pill = false,
    this.large = false,
    this.highlighted = false,
    this.autofocus = false,
    this.focusNode,
    this.onChanged,
    this.onSubmitted,
    this.onEditingComplete,
    this.textInputAction,
    this.semanticLabel,
    this.keyboardType,
    this.personal = false,
    this.textCapitalization = TextCapitalization.none,
    this.invalid = false,
  });

  final TextEditingController controller;
  final String? hint;

  /// An icon at the start (Search's magnifier).
  final IconData? icon;

  final Color? iconColor;

  /// A widget at the end (Search's clear ×).
  final Widget? trailing;

  /// A cap on the text's length; no counter shows.
  final int? maxLength;
  final int maxLines;
  final int? minLines;
  final bool pill;

  /// A dialog's field (`.sheet .k-in`): 48 tall, radius 12, 18 bold text
  /// and placeholder.
  final bool large;

  /// Indigo border on an indigo wash, focused or not (Search with text,
  /// c08).
  final bool highlighted;
  final bool autofocus;
  final FocusNode? focusNode;
  final ValueChanged<String>? onChanged;
  final ValueChanged<String>? onSubmitted;

  /// The keyboard's action: when given, the field keeps its focus and the
  /// keyboard stays open unless this moves it.
  final VoidCallback? onEditingComplete;
  final TextInputAction? textInputAction;
  final String? semanticLabel;

  /// The soft keyboard to show (an email address, digits).
  final TextInputType? keyboardType;

  /// Whether it takes a customer's details: the keyboard then neither
  /// suggests nor learns from what is typed.
  final bool personal;

  /// What the soft keyboard starts in capitals (a name's words, a TIN).
  final TextCapitalization textCapitalization;

  /// Something in it is wrong: its edge is drawn in danger, focused or not.
  /// The words saying what are the form's, under it.
  final bool invalid;

  @override
  State<PosTextField> createState() => _PosTextFieldState();
}

class _PosTextFieldState extends State<PosTextField> {
  bool _focused = false;

  @override
  Widget build(BuildContext context) {
    final PosTextField(
      :controller,
      :hint,
      :icon,
      :iconColor,
      :trailing,
      :maxLength,
      :maxLines,
      :minLines,
      :pill,
      :large,
      :highlighted,
      :autofocus,
      :focusNode,
      :onChanged,
      :onSubmitted,
      :onEditingComplete,
      :textInputAction,
      :semanticLabel,
      :keyboardType,
      :personal,
      :textCapitalization,
      :invalid,
    ) = widget;
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final radius = BorderRadius.circular(
      pill
          ? 999
          : large
          ? 12
          : tokens.radii.small,
    );
    // Search with text (`.k-srch.active`) has a 2px border.
    OutlineInputBorder border(Color color) => OutlineInputBorder(
      borderRadius: radius,
      borderSide: BorderSide(color: color, width: highlighted ? 2 : 1.5),
    );
    final text = large
        ? tokens.text.md.bold.copyWith(height: 1.25)
        : tokens.text.sm;
    // Search, focused or with text, wears a 3px indigo ring.
    final ring = pill && (highlighted || _focused);
    return Semantics(
      label: semanticLabel,
      textField: true,
      child: DecoratedBox(
        decoration: BoxDecoration(
          borderRadius: radius,
          boxShadow: ring
              ? const [BoxShadow(color: Color(0x243A31D8), spreadRadius: 3)]
              : null,
        ),
        child: Focus(
          canRequestFocus: false,
          skipTraversal: true,
          onFocusChange: (focused) => setState(() => _focused = focused),
          child: Material(
            type: MaterialType.transparency,
            child: TextField(
              controller: controller,
              focusNode: focusNode,
              autofocus: autofocus,
              maxLines: maxLines,
              minLines: minLines,
              onChanged: onChanged,
              onSubmitted: onSubmitted,
              onEditingComplete: onEditingComplete,
              textInputAction: textInputAction,
              keyboardType: keyboardType,
              textCapitalization: textCapitalization,
              autocorrect: personal ? false : null,
              enableSuggestions: !personal,
              enableIMEPersonalizedLearning: !personal,
              inputFormatters: [
                if (maxLength != null)
                  LengthLimitingTextInputFormatter(maxLength),
              ],
              style: text.copyWith(
                color: c.ink,
                fontWeight: pill ? FontWeight.w700 : null,
              ),
              cursorColor: c.accent,
              decoration: InputDecoration(
                isDense: true,
                filled: true,
                fillColor: highlighted ? c.accentSoft : c.surface,
                hintText: hint,
                hintStyle: text.copyWith(
                  color: c.inkSubtle,
                  fontWeight: pill ? FontWeight.w600 : null,
                ),
                // The magnifier 10 inside the border, the text 8 after it;
                // indigo once there is text.
                prefixIcon: icon == null
                    ? null
                    : Padding(
                        // The decorator adds 4 of its own after a prefix.
                        padding: EdgeInsets.only(
                          left: highlighted ? 16 : 13,
                          right: 4,
                        ),
                        child: Icon(
                          icon,
                          size: tokens.sizes.icon,
                          color: highlighted
                              ? c.accent
                              : iconColor ?? c.inkMuted,
                        ),
                      ),
                prefixIconConstraints: const BoxConstraints(),
                suffixIcon: trailing,
                suffixIconConstraints: const BoxConstraints(minWidth: 40),
                // A large field: 48 = 1.5 + 12 + a 22.5 line + 12 + 1.5.
                contentPadding: large
                    ? const EdgeInsets.fromLTRB(9, 12.75, 12, 12.75)
                    : EdgeInsets.fromLTRB(
                        icon == null ? 14 : 0,
                        pill ? 10 : 12,
                        14,
                        pill ? 10 : 12,
                      ),
                enabledBorder: border(
                  invalid
                      ? c.danger
                      : highlighted
                      ? c.accent
                      : large
                      ? const Color(0xFFC5CDDF)
                      : c.lineStrong,
                ),
                focusedBorder: border(invalid ? c.danger : c.accent),
                border: border(c.lineStrong),
              ),
            ),
          ),
        ),
      ),
    );
  }
}
