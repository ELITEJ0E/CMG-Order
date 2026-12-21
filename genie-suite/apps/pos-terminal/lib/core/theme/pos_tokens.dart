import 'package:material_ui/material_ui.dart';
import 'package:pos_terminal/core/theme/pos_colors.dart';

/// The prototype's design tokens, carried by the theme.
///
/// Read them with `PosTokens.of(context)`. The values and where each comes
/// from in the prototype: `docs/plans/pos/notes-T1.md`, "Theme tokens".
@immutable
class PosTokens extends ThemeExtension<PosTokens> {
  const new({
    required this.colors,
    required this.text,
    this.space = const PosSpace(),
    this.sizes = const PosSizes(),
    this.radii = const PosRadii(),
    this.motion = const PosMotion(),
    this.shadows = const PosShadows(),
  });

  /// The one theme the prototype ships for the counter (its dark theme is a
  /// panel switch, not a product decision).
  static const light = PosTokens(
    colors: PosPalette.light,
    text: PosTextScale.urbanist,
  );

  final PosPalette colors;
  final PosTextScale text;
  final PosSpace space;
  final PosSizes sizes;
  final PosRadii radii;
  final PosMotion motion;
  final PosShadows shadows;

  static PosTokens of(BuildContext context) {
    final tokens = Theme.of(context).extension<PosTokens>();
    if (tokens == null) {
      throw FlutterError(
        'PosTokens.of() found no PosTokens in the theme. '
        'Build the app with buildPosTheme().',
      );
    }
    return tokens;
  }

  @override
  PosTokens copyWith({
    PosPalette? colors,
    PosTextScale? text,
    PosSpace? space,
    PosSizes? sizes,
    PosRadii? radii,
    PosMotion? motion,
    PosShadows? shadows,
  }) => PosTokens(
    colors: colors ?? this.colors,
    text: text ?? this.text,
    space: space ?? this.space,
    sizes: sizes ?? this.sizes,
    radii: radii ?? this.radii,
    motion: motion ?? this.motion,
    shadows: shadows ?? this.shadows,
  );

  /// Snaps halfway: the POS never animates between themes, and a tween of
  /// half of one palette into another is never a state anyone designed.
  @override
  PosTokens lerp(covariant PosTokens? other, double t) =>
      other == null || t < 0.5 ? this : other;
}

/// Colours by role.
@immutable
class PosPalette {
  const new({
    required this.accent,
    required this.accentInk,
    required this.accentSoft,
    required this.accentLine,
    required this.accentHover,
    required this.accentPressed,
    required this.accentLip,
    required this.ink,
    required this.inkMuted,
    required this.inkSubtle,
    required this.background,
    required this.surface,
    required this.surfaceTonal,
    required this.line,
    required this.lineStrong,
    required this.lineSoft,
    required this.lineDialog,
    required this.barEdge,
    required this.positive,
    required this.positiveSoft,
    required this.positiveFill,
    required this.positiveDot,
    required this.attention,
    required this.attentionInk,
    required this.attentionSoft,
    required this.attentionLine,
    required this.attentionDot,
    required this.danger,
    required this.dangerFill,
    required this.dangerInk,
    required this.dangerSoft,
    required this.dangerDot,
    required this.navy,
    required this.navyDeep,
    required this.navyRaised,
    required this.onNavy,
    required this.onNavyMuted,
    required this.onNavyBright,
    required this.onNavyPositive,
    required this.onNavyDanger,
    required this.scrim,
  });

  static const light = PosPalette(
    accent: PosColors.indigo,
    accentInk: PosColors.indigoInk,
    accentSoft: PosColors.indigoSoft,
    accentLine: PosColors.indigoLine,
    accentHover: PosColors.indigoHover,
    accentPressed: PosColors.indigoPressed,
    accentLip: PosColors.indigoLip,
    ink: PosColors.slate900,
    inkMuted: PosColors.slate700,
    inkSubtle: PosColors.ink3,
    background: PosColors.pool,
    surface: PosColors.white,
    surfaceTonal: PosColors.tonal,
    line: PosColors.line,
    lineStrong: PosColors.lineStrong,
    lineSoft: PosColors.lineSoft,
    lineDialog: PosColors.lineDialog,
    barEdge: PosColors.barEdge,
    positive: PosColors.emerald,
    positiveSoft: PosColors.emeraldSoft,
    positiveFill: PosColors.emeraldFill,
    positiveDot: PosColors.emeraldDot,
    attention: PosColors.amber,
    attentionInk: PosColors.amberInk,
    attentionSoft: PosColors.amberSoft,
    attentionLine: PosColors.amberLine,
    attentionDot: PosColors.amberDot,
    danger: PosColors.crimson,
    dangerFill: PosColors.crimsonFill,
    dangerInk: PosColors.crimsonInk,
    dangerSoft: PosColors.crimsonSoft,
    dangerDot: PosColors.crimsonDot,
    navy: PosColors.navy,
    navyDeep: PosColors.navyDeep,
    navyRaised: PosColors.navyRaised,
    onNavy: PosColors.onNavy,
    onNavyMuted: PosColors.onNavyMuted,
    onNavyBright: PosColors.onNavyBright,
    onNavyPositive: PosColors.emeraldOnNavy,
    onNavyDanger: PosColors.crimsonOnNavy,
    scrim: PosColors.scrim,
  );

  /// Indigo: the primary action and focus.
  final Color accent;
  final Color accentInk;
  final Color accentSoft;
  final Color accentLine;
  final Color accentHover;
  final Color accentPressed;

  /// The raised bottom edge of a commit button in [accent].
  final Color accentLip;

  /// Text: [ink] for content, [inkMuted] for labels, [inkSubtle] for hints.
  final Color ink;
  final Color inkMuted;
  final Color inkSubtle;

  /// The canvas behind the cards.
  final Color background;
  final Color surface;
  final Color surfaceTonal;
  final Color line;
  final Color lineStrong;
  final Color lineSoft;
  final Color lineDialog;

  /// The edge under the top bar.
  final Color barEdge;

  /// Emerald: confirmed or positive.
  final Color positive;
  final Color positiveSoft;
  final Color positiveFill;
  final Color positiveDot;

  /// Amber: attention. [attentionInk] is its text on [attentionSoft].
  final Color attention;
  final Color attentionInk;
  final Color attentionSoft;
  final Color attentionLine;
  final Color attentionDot;

  /// Crimson: destructive or overdue. [dangerInk] is its text.
  final Color danger;
  final Color dangerFill;
  final Color dangerInk;
  final Color dangerSoft;
  final Color dangerDot;

  /// Dark navy: the side rail, the toasts, the cash display.
  final Color navy;
  final Color navyDeep;
  final Color navyRaised;
  final Color onNavy;
  final Color onNavyMuted;
  final Color onNavyBright;
  final Color onNavyPositive;
  final Color onNavyDanger;

  final Color scrim;
}

/// The five type sizes: 14 / 16 / 18 / 28 / 44 (`--t-xs` … `--t-xl`), in
/// Urbanist, with 600 as the weight floor ("read at arm's length").
@immutable
class PosTextScale {
  const new({
    required this.xs,
    required this.sm,
    required this.md,
    required this.lg,
    required this.xl,
  });

  static const fontFamily = 'Urbanist';

  static const urbanist = PosTextScale(
    xs: TextStyle(
      fontFamily: fontFamily,
      fontSize: 14,
      fontWeight: FontWeight.w600,
      height: 1.25,
      letterSpacing: 0,
    ),
    sm: TextStyle(
      fontFamily: fontFamily,
      fontSize: 16,
      fontWeight: FontWeight.w600,
      height: 1.25,
      letterSpacing: 0,
    ),
    md: TextStyle(
      fontFamily: fontFamily,
      fontSize: 18,
      fontWeight: FontWeight.w600,
      height: 1.25,
      letterSpacing: 0,
    ),
    lg: TextStyle(
      fontFamily: fontFamily,
      fontSize: 28,
      fontWeight: FontWeight.w800,
      height: 1.25,
      letterSpacing: 0,
    ),
    xl: TextStyle(
      fontFamily: fontFamily,
      fontSize: 44,
      fontWeight: FontWeight.w800,
      height: 1.15,
      letterSpacing: 0,
    ),
  );

  /// 14: badges, the side rail's labels, the connection status.
  final TextStyle xs;

  /// 16: body text, tabs, small buttons.
  final TextStyle sm;

  /// 18: buttons, list rows.
  final TextStyle md;

  /// 28: page and dialog titles.
  final TextStyle lg;

  /// 44: totals and the cash display.
  final TextStyle xl;
}

/// Weights and figures on top of a [PosTextScale] style.
extension PosTextStyleX on TextStyle {
  TextStyle get bold => copyWith(fontWeight: FontWeight.w700);
  TextStyle get heavy => copyWith(fontWeight: FontWeight.w800);

  /// Tabular figures, so a clock or an amount does not shift as it changes.
  TextStyle get tabular =>
      copyWith(fontFeatures: const [FontFeature.tabularFigures()]);

  /// The page's line height (`body { line-height: 1.45 }`), with the
  /// leading shared above and below as CSS does.
  TextStyle get body => lineHeight(1.45);

  /// A rule's own line height, the leading shared evenly.
  TextStyle lineHeight(double height) => copyWith(
    height: height,
    leadingDistribution: TextLeadingDistribution.even,
  );
}

/// The 4px grid.
@immutable
class PosSpace {
  const new();

  static const double unit = 4;

  double call(int steps) => unit * steps;

  double get x1 => 4;
  double get x2 => 8;
  double get x3 => 12;
  double get x4 => 16;
  double get x5 => 20;
  double get x6 => 24;
}

/// Fixed sizes from the prototype.
@immutable
class PosSizes {
  const new();

  /// The size the prototype is designed at, in logical pixels.
  Size get design => const Size(1280, 800);

  /// Button heights: 40 / 48 / 56 (`--b-sm`, `--b-md`, `--b-lg`).
  double get buttonSm => 40;
  double get buttonMd => 48;
  double get buttonLg => 56;

  double get topBar => 62;
  double get rail => 88;
  double get banner => 48;
  double get icon => 20;
  double get railIcon => 24;
  double get avatar => 28;
}

@immutable
class PosRadii {
  const new();

  double get chip => 8;
  double get small => 10;
  double get card => 12;
  double get rail => 16;
  double get dialog => 18;
  double get sheet => 20;
}

/// Motion: a keycap presses in 45ms and springs back in 160ms.
@immutable
class PosMotion {
  const new();

  Duration get press => const Duration(milliseconds: 45);
  Curve get pressCurve => const Cubic(0.4, 0, 0.2, 1);
  Duration get release => const Duration(milliseconds: 160);
  Curve get releaseCurve => const Cubic(0.22, 1.4, 0.36, 1);

  /// Dialogs and menus enter with opacity and a short rise only.
  Duration get enter => const Duration(milliseconds: 180);
  Curve get enterCurve => Curves.easeOut;

  /// How long a toast stays: 2.6s, or 5s when it offers Undo.
  Duration get toast => const Duration(milliseconds: 2600);
  Duration get toastWithAction => const Duration(seconds: 5);
}

@immutable
class PosShadows {
  const new();

  List<BoxShadow> get topBar => const [
    BoxShadow(
      color: Color(0x1A0F172A),
      offset: Offset(0, 6),
      blurRadius: 18,
      spreadRadius: -10,
    ),
  ];

  List<BoxShadow> get card => const [
    BoxShadow(color: Color(0x06111118), offset: Offset(0, 1), blurRadius: 1),
    BoxShadow(
      color: Color(0x0F111118),
      offset: Offset(0, 3),
      blurRadius: 6,
      spreadRadius: -3,
    ),
  ];

  /// The picked row in a list of choices (the lock's staff picker): a soft
  /// indigo glow under it.
  List<BoxShadow> get selected => const [
    BoxShadow(
      color: Color(0x473A31D8),
      offset: Offset(0, 6),
      blurRadius: 16,
      spreadRadius: -8,
    ),
  ];

  List<BoxShadow> get modal => const [
    BoxShadow(
      color: Color(0x1A111118),
      offset: Offset(0, 4),
      blurRadius: 8,
      spreadRadius: -4,
    ),
    BoxShadow(
      color: Color(0x52111118),
      offset: Offset(0, 28),
      blurRadius: 48,
      spreadRadius: -20,
    ),
  ];

  List<BoxShadow> get toast => const [
    BoxShadow(
      color: Color(0x7A0F172A),
      offset: Offset(0, 16),
      blurRadius: 36,
      spreadRadius: -10,
    ),
  ];
}
