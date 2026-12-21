import 'package:material_ui/material_ui.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';

/// The app's theme: Material underneath, so its widgets (text fields,
/// switches, scrolling) fit in, with the prototype's tokens on top.
///
/// The POS's own widgets read [PosTokens]; this [ThemeData] only makes the
/// Material defaults agree with them.
ThemeData buildPosTheme([PosTokens tokens = PosTokens.light]) {
  final c = tokens.colors;
  final t = tokens.text;

  final scheme = ColorScheme.fromSeed(
    seedColor: c.accent,
    primary: c.accent,
    onPrimary: c.surface,
    secondary: c.navy,
    onSecondary: c.surface,
    error: c.dangerFill,
    surface: c.surface,
    onSurface: c.ink,
    onSurfaceVariant: c.inkSubtle,
    outline: c.lineStrong,
    outlineVariant: c.line,
  );

  TextStyle ink(TextStyle s) => s.copyWith(color: c.ink);

  return ThemeData(
    useMaterial3: true,
    colorScheme: scheme,
    fontFamily: PosTextScale.fontFamily,
    scaffoldBackgroundColor: c.background,
    canvasColor: c.background,
    dividerColor: c.line,
    // The prototype has no ripples: a pressed button moves (a keycap) or
    // darkens, and nothing spreads across it.
    splashFactory: NoSplash.splashFactory,
    highlightColor: Colors.transparent,
    textTheme: TextTheme(
      displayLarge: ink(t.xl),
      displayMedium: ink(t.xl),
      displaySmall: ink(t.lg),
      headlineLarge: ink(t.lg),
      headlineMedium: ink(t.lg),
      headlineSmall: ink(t.lg),
      titleLarge: ink(t.md).heavy,
      titleMedium: ink(t.md).bold,
      titleSmall: ink(t.sm).bold,
      bodyLarge: ink(t.md),
      bodyMedium: ink(t.sm),
      bodySmall: ink(t.xs),
      labelLarge: ink(t.md).bold,
      labelMedium: ink(t.sm).bold,
      labelSmall: ink(t.xs).bold,
    ),
    textSelectionTheme: TextSelectionThemeData(
      cursorColor: c.accent,
      selectionColor: c.accentLine,
      selectionHandleColor: c.accent,
    ),
    inputDecorationTheme: InputDecorationTheme(
      filled: true,
      fillColor: c.surface,
      isDense: true,
      contentPadding: EdgeInsets.symmetric(
        horizontal: tokens.space.x3,
        vertical: tokens.space.x3,
      ),
      hintStyle: t.md.copyWith(color: c.inkSubtle),
      enabledBorder: OutlineInputBorder(
        borderRadius: BorderRadius.circular(tokens.radii.card),
        borderSide: BorderSide(color: c.lineStrong, width: 1.5),
      ),
      focusedBorder: OutlineInputBorder(
        borderRadius: BorderRadius.circular(tokens.radii.card),
        borderSide: BorderSide(color: c.accent, width: 1.5),
      ),
      border: OutlineInputBorder(
        borderRadius: BorderRadius.circular(tokens.radii.card),
        borderSide: BorderSide(color: c.lineStrong, width: 1.5),
      ),
    ),
    extensions: [tokens],
  );
}
