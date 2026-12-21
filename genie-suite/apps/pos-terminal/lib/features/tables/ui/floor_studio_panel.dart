import 'package:flutter/gestures.dart';
import 'package:flutter/services.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:material_ui/material_ui.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/core/widgets/pos_stepper.dart';
import 'package:pos_terminal/features/tables/domain/floor_draft.dart';
import 'package:pos_terminal/features/tables/domain/floor_editor.dart';
import 'package:pos_terminal/features/tables/ui/floor_editor_words.dart';
import 'package:terminal_api/terminal_api.dart' as api;

/// What a finger on a stamp does, for the editor's gestures.
typedef StampTouch = ({
  void Function(PointerDownEvent event, api.TableShapeValue shape) down,
  void Function(PointerMoveEvent event) move,
  void Function(PointerUpEvent event) up,
  void Function(PointerCancelEvent event) cancel,
});

/// The floor editor's panel (`.k-ed-insp.k30-insp`), floating over the
/// floor's right, with one job at a time: the stamps while nothing is
/// picked, the picked table's name, seats and shape, or what several picked
/// tables can do.
class FloorStudioPanel extends StatelessWidget {
  const new({
    required this.draft,
    required this.tool,
    required this.stamps,
    required this.onStamp,
    required this.onEdit,
    required this.onDuplicate,
    required this.onDone,
    super.key,
  });

  static const double width = 288;

  /// What the panel takes of the floor's right: its width and 16 each side.
  static const double room = 16 + width + 16;

  final FloorDraft draft;
  final EditorTool tool;
  final StampTouch stamps;

  /// A screen reader's tap on a stamp.
  final ValueChanged<api.TableShapeValue> onStamp;

  /// Runs an edit and toasts what it came to.
  final void Function(DraftResult Function(FloorDraft draft) edit) onEdit;

  /// Duplicates the picked tables and shows the copies.
  final VoidCallback onDuplicate;

  /// Lets go of the pick (×).
  final VoidCallback onDone;

  @override
  Widget build(BuildContext context) {
    final c = PosTokens.of(context).colors;
    return Container(
      width: width,
      decoration: BoxDecoration(
        color: c.surface,
        borderRadius: BorderRadius.circular(16),
        border: Border.all(color: c.line),
        boxShadow: const [
          BoxShadow(
            color: Color(0x4D0F172A),
            offset: Offset(0, 16),
            blurRadius: 40,
            spreadRadius: -16,
          ),
          BoxShadow(
            color: Color(0x140F172A),
            offset: Offset(0, 2),
            blurRadius: 6,
            spreadRadius: -2,
          ),
        ],
      ),
      child: LayoutBuilder(
        builder: (context, constraints) => SingleChildScrollView(
          // 16, less what the × reaches past the heading: 4 above, 8 to
          // the right (its -4 -8 -4 0 margin), so that all of it can be
          // tapped.
          padding: const EdgeInsets.fromLTRB(16, 12, 8, 16),
          child: ConstrainedBox(
            constraints: BoxConstraints(minHeight: constraints.maxHeight - 28),
            child: IntrinsicHeight(child: _section(context)),
          ),
        ),
      ),
    );
  }

  Widget _section(BuildContext context) {
    final l10n = context.l10n;
    final one = draft.one;
    if (one != null) {
      return _Section(
        heading: _Heading(
          title: l10n.floorEditorSelectedOne,
          tag: one.name,
          doneLabel: l10n.floorEditorDoneOne,
          onDone: onDone,
        ),
        children: [
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              SizedBox(
                width: 88,
                child: _Field(
                  label: l10n.floorEditorName,
                  child: _NameField(
                    key: ValueKey(one.key),
                    name: one.name,
                    onRename: (name) => onEdit((draft) => draft.rename(name)),
                  ),
                ),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: _Field(
                  label: l10n.floorEditorSeats,
                  child: PosStepper(
                    style: PosStepperStyle.panel,
                    value: one.seats,
                    max: FloorDraft.maxSeats,
                    label: l10n.floorEditorSeat,
                    onChanged: (seats) =>
                        onEdit((draft) => draft.setSeats(seats)),
                  ),
                ),
              ),
            ],
          ),
          const SizedBox(height: 16),
          _Field(
            label: l10n.floorEditorShape,
            child: Row(
              children: [
                for (final shape in api.TableShapeValue.values) ...[
                  Expanded(
                    child: _ShapeButton(
                      shape: shape,
                      selected: one.shape == shape,
                      onTap: () => onEdit((draft) => draft.setShape(shape)),
                    ),
                  ),
                  const SizedBox(width: 8),
                ],
                _TurnButton(
                  turned: one.turned,
                  onTap: one.shape == api.TableShapeValue.long
                      ? () => onEdit((draft) => draft.turn())
                      : null,
                ),
              ],
            ),
          ),
          const Spacer(),
          const SizedBox(height: 16),
          _actions(context),
        ],
      );
    }
    if (draft.pick is GroupPick) {
      final tokens = PosTokens.of(context);
      final c = tokens.colors;
      final names = [for (final table in draft.pickedTables) table.name];
      return _Section(
        heading: _Heading(
          title: l10n.floorEditorSelectedMany,
          tag: '${names.length}',
          doneLabel: l10n.floorEditorDoneMany,
          onDone: onDone,
        ),
        children: [
          Text(
            l10n.pickedNames(names),
            style: tokens.text.sm.bold
                .lineHeight(1)
                .copyWith(color: c.inkMuted),
          ),
          const SizedBox(height: 7),
          Text(
            l10n.floorEditorDragTogether,
            style: tokens.text.xs
                .lineHeight(20 / 14)
                .copyWith(color: c.inkSubtle),
          ),
          const Spacer(),
          const SizedBox(height: 16),
          _actions(context),
        ],
      );
    }
    return _Section(
      heading: _Heading(title: l10n.floorEditorAddTable),
      gap: 12,
      children: [
        Row(
          children: [
            for (final (i, shape) in api.TableShapeValue.values.indexed) ...[
              if (i > 0) const SizedBox(width: 8),
              Expanded(
                child: _Stamp(
                  shape: shape,
                  touch: stamps,
                  onTap: () => onStamp(shape),
                ),
              ),
            ],
          ],
        ),
        const SizedBox(height: 16),
        Expanded(child: _Nothing(tool: tool)),
      ],
    );
  }

  /// Duplicate and Delete, at the panel's foot.
  Widget _actions(BuildContext context) {
    final l10n = context.l10n;
    return Row(
      children: [
        Expanded(
          child: PosButton(
            label: l10n.floorEditorDuplicate,
            icon: LucideIcons.copy,
            iconSize: 16,
            size: PosButtonSize.sm,
            padding: 8,
            expand: true,
            onPressed: onDuplicate,
          ),
        ),
        const SizedBox(width: 8),
        Expanded(
          child: PosButton(
            label: l10n.floorEditorDelete,
            icon: LucideIcons.trash2,
            iconSize: 16,
            size: PosButtonSize.sm,
            variant: PosButtonVariant.danger,
            padding: 8,
            expand: true,
            onPressed: () => onEdit((draft) => draft.delete()),
          ),
        ),
      ],
    );
  }
}

/// One job of the panel: its [heading], then, [gap] under it, its
/// [children] filling the rest.
class _Section extends StatelessWidget {
  const new({required this.heading, required this.children, this.gap = 16});

  final Widget heading;
  final List<Widget> children;
  final double gap;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    children: [
      heading,
      SizedBox(height: gap - 4),
      Expanded(
        child: Padding(
          padding: const EdgeInsets.only(right: 8),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: children,
          ),
        ),
      ),
    ],
  );
}

/// A section's title (`.k30-ih`), with the picked table's name or how many
/// are picked, and the × that lets go of them.
class _Heading extends StatelessWidget {
  const new({required this.title, this.tag, this.doneLabel, this.onDone});

  final String title;
  final String? tag;
  final String? doneLabel;
  final VoidCallback? onDone;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    return SizedBox(
      // 32, and the 4 the × reaches past it above and below.
      height: 40,
      child: Row(
        children: [
          Expanded(
            child: Row(
              children: [
                Flexible(
                  child: Semantics(
                    header: true,
                    child: Text(
                      title,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: tokens.text.md.heavy.body.copyWith(color: c.ink),
                    ),
                  ),
                ),
                if (tag case final tag?) ...[
                  const SizedBox(width: 8),
                  Container(
                    padding: const EdgeInsets.symmetric(
                      horizontal: 12,
                      vertical: 4,
                    ),
                    decoration: BoxDecoration(
                      color: const Color(0xFFE5EAF3),
                      borderRadius: BorderRadius.circular(999),
                    ),
                    child: Text(
                      tag,
                      maxLines: 1,
                      style: tokens.text.xs.bold.body.copyWith(color: c.ink),
                    ),
                  ),
                ],
              ],
            ),
          ),
          if (onDone != null)
            Semantics(
              button: true,
              label: doneLabel,
              excludeSemantics: true,
              child: GestureDetector(
                behavior: HitTestBehavior.opaque,
                onTap: onDone,
                child: Container(
                  width: 40,
                  height: 40,
                  alignment: Alignment.center,
                  decoration: BoxDecoration(
                    shape: BoxShape.circle,
                    color: c.surfaceTonal,
                  ),
                  child: Icon(LucideIcons.x, size: 18, color: c.inkMuted),
                ),
              ),
            ),
        ],
      ),
    );
  }
}

/// A control under its label (`.k30-fl`).
class _Field extends StatelessWidget {
  const new({required this.label, required this.child});

  final String label;
  final Widget child;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      mainAxisSize: MainAxisSize.min,
      children: [
        Text(
          label,
          maxLines: 1,
          softWrap: false,
          style: tokens.text.xs.bold
              .lineHeight(1)
              .copyWith(color: tokens.colors.inkSubtle),
        ),
        const SizedBox(height: 10.3),
        child,
      ],
    );
  }
}

/// The picked table's name (`.k-ed-inp`): Enter, or leaving the field,
/// renames it; refused, the name comes back. What is being typed survives
/// the floor changing behind it.
class _NameField extends StatefulWidget {
  const new({required this.name, required this.onRename, super.key});

  final String name;
  final ValueChanged<String> onRename;

  @override
  State<_NameField> createState() => _NameFieldState();
}

class _NameFieldState extends State<_NameField> {
  late final _text = TextEditingController(text: widget.name);
  final _focus = FocusNode();

  @override
  void initState() {
    super.initState();
    _focus.addListener(_onFocus);
  }

  @override
  void didUpdateWidget(_NameField old) {
    super.didUpdateWidget(old);
    if (!_focus.hasFocus) _text.text = widget.name;
  }

  @override
  void dispose() {
    _focus.dispose();
    _text.dispose();
    super.dispose();
  }

  void _onFocus() {
    if (!_focus.hasFocus) _commit();
    setState(() {});
  }

  void _commit() {
    final typed = _text.text;
    if (typed.trim() != widget.name) widget.onRename(typed);
    // The name as the floor has it: the new one comes with the rebuild.
    if (mounted) _text.text = widget.name;
  }

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final focused = _focus.hasFocus;
    return Semantics(
      label: context.l10n.floorEditorName,
      textField: true,
      child: Container(
        height: 40,
        padding: const EdgeInsets.symmetric(horizontal: 12),
        alignment: Alignment.centerLeft,
        decoration: BoxDecoration(
          color: c.surface,
          borderRadius: BorderRadius.circular(10),
          border: Border.all(color: focused ? c.accent : c.barEdge, width: 1.5),
          boxShadow: focused
              ? [BoxShadow(color: c.accentSoft, spreadRadius: 3)]
              : null,
        ),
        child: Material(
          type: MaterialType.transparency,
          child: TextField(
            controller: _text,
            focusNode: _focus,
            autocorrect: false,
            enableSuggestions: false,
            textInputAction: TextInputAction.done,
            onSubmitted: (_) => _focus.unfocus(),
            // A touch anywhere else leaves the field.
            onTapOutside: (_) => _focus.unfocus(),
            inputFormatters: const [_NameLength()],
            style: tokens.text.md.heavy.copyWith(color: c.ink),
            cursorColor: c.accent,
            decoration: null,
          ),
        ),
      ),
    );
  }
}

/// At most 4 characters typed; a longer name from Back Office shows whole
/// and can be shortened.
class _NameLength extends TextInputFormatter {
  const new();

  @override
  TextEditingValue formatEditUpdate(
    TextEditingValue oldValue,
    TextEditingValue newValue,
  ) => newValue.text.length <= 4 || newValue.text.length < oldValue.text.length
      ? newValue
      : oldValue;
}

/// A shape of the picked table (`.k-shape-btn`).
class _ShapeButton extends StatelessWidget {
  const new({required this.shape, required this.selected, required this.onTap});

  final api.TableShapeValue shape;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final label = context.l10n.shapeName(shape);
    return Semantics(
      button: true,
      selected: selected,
      label: label,
      excludeSemantics: true,
      child: GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTap: onTap,
        child: Container(
          height: 40,
          alignment: Alignment.center,
          decoration: BoxDecoration(
            color: selected ? c.accentSoft : c.surface,
            borderRadius: BorderRadius.circular(10),
            border: Border.all(
              color: selected ? c.accent : const Color(0xFFD5DCEB),
              width: 1.5,
            ),
          ),
          child: FittedBox(
            fit: BoxFit.scaleDown,
            child: Text(
              label,
              style: tokens.text.xs.bold.copyWith(
                color: selected ? c.accentInk : c.inkMuted,
              ),
            ),
          ),
        ),
      ),
    );
  }
}

/// Turns a Long table (`.k30-sb.k30-rotb`); off for the others.
class _TurnButton extends StatelessWidget {
  const new({required this.turned, required this.onTap});

  final bool turned;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final c = PosTokens.of(context).colors;
    return Semantics(
      button: true,
      enabled: onTap != null,
      toggled: turned,
      label: context.l10n.floorEditorRotate,
      excludeSemantics: true,
      child: GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTap: onTap,
        child: Opacity(
          opacity: onTap == null ? .4 : 1,
          child: Container(
            width: 40,
            height: 40,
            alignment: Alignment.center,
            decoration: BoxDecoration(
              color: turned ? c.accent : const Color(0xFFF1F4FA),
              borderRadius: BorderRadius.circular(8),
            ),
            child: Icon(
              LucideIcons.rotateCw,
              size: 20,
              color: turned ? c.surface : c.ink,
            ),
          ),
        ),
      ),
    );
  }
}

/// A shape to add (`.k30-stamp`): tapped, or dragged onto the floor, by the
/// editor's gestures.
class _Stamp extends StatefulWidget {
  const new({required this.shape, required this.touch, required this.onTap});

  final api.TableShapeValue shape;
  final StampTouch touch;
  final VoidCallback onTap;

  @override
  State<_Stamp> createState() => _StampState();
}

class _StampState extends State<_Stamp> {
  bool _pressed = false;

  void _press({required bool pressed}) {
    if (mounted) setState(() => _pressed = pressed);
  }

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final label = context.l10n.shapeName(widget.shape);
    final mark = switch (widget.shape) {
      api.TableShapeValue.square => const Size(30, 30),
      api.TableShapeValue.circle => const Size(32, 32),
      api.TableShapeValue.long => const Size(46, 28),
    };
    return Semantics(
      button: true,
      label: context.l10n.floorEditorAddShape(label),
      onTap: widget.onTap,
      excludeSemantics: true,
      // The stamp's drag wins over the panel's scroll.
      child: RawGestureDetector(
        gestures: {
          EagerGestureRecognizer:
              GestureRecognizerFactoryWithHandlers<EagerGestureRecognizer>(
                EagerGestureRecognizer.new,
                (_) {},
              ),
        },
        child: Listener(
          behavior: HitTestBehavior.opaque,
          onPointerDown: (event) {
            _press(pressed: true);
            widget.touch.down(event, widget.shape);
          },
          onPointerMove: widget.touch.move,
          onPointerUp: (event) {
            _press(pressed: false);
            widget.touch.up(event);
          },
          onPointerCancel: (event) {
            _press(pressed: false);
            widget.touch.cancel(event);
          },
          child: Container(
            height: 84,
            decoration: BoxDecoration(
              color: _pressed ? c.accentSoft : c.surface,
              borderRadius: BorderRadius.circular(12),
              border: Border.all(color: c.line, width: 1.5),
            ),
            child: Column(
              mainAxisAlignment: MainAxisAlignment.center,
              children: [
                Container(
                  width: mark.width,
                  height: mark.height,
                  decoration: BoxDecoration(
                    color: const Color(0xFFF1F4FA),
                    border: Border.all(
                      color: const Color(0xFF64748B),
                      width: 2,
                    ),
                    borderRadius: BorderRadius.circular(
                      widget.shape == api.TableShapeValue.circle ? 16 : 6,
                    ),
                  ),
                ),
                const SizedBox(height: 8),
                Text(
                  label,
                  maxLines: 1,
                  softWrap: false,
                  style: tokens.text.xs.bold.body.copyWith(color: c.inkMuted),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

/// Nothing picked (`.k-emp.k30-none`): what to tap, by the tool in hand.
class _Nothing extends StatelessWidget {
  const new({required this.tool});

  final EditorTool tool;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 16, horizontal: 8),
      child: Column(
        mainAxisAlignment: MainAxisAlignment.center,
        children: [
          Container(
            width: 48,
            height: 48,
            alignment: Alignment.center,
            decoration: BoxDecoration(
              shape: BoxShape.circle,
              color: c.surfaceTonal,
            ),
            child: Icon(LucideIcons.pointer, size: 24, color: c.inkSubtle),
          ),
          const SizedBox(height: 8),
          Text(
            l10n.floorEditorNoneTitle,
            textAlign: TextAlign.center,
            style: tokens.text.md.heavy.body.copyWith(color: c.ink),
          ),
          const SizedBox(height: 8),
          Text(
            tool == EditorTool.hand
                ? l10n.floorEditorNoneHand
                : l10n.floorEditorNoneSelect,
            textAlign: TextAlign.center,
            style: tokens.text.sm.body.copyWith(color: c.inkSubtle),
          ),
        ],
      ),
    );
  }
}
