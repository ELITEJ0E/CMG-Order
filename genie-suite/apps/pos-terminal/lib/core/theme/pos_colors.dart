import 'package:flutter/widgets.dart';

/// The prototype's palette (POS Hi-Fi Prototype v0.8), as raw values.
///
/// Widgets read colours by role through `PosTokens.of(context).colors`; this
/// class is the one place a hex value is written. Sources, by group:
/// `docs/plans/pos/notes-T1.md`, "Theme tokens".
abstract final class PosColors {
  // Indigo: the primary action and focus (`--accent` and its states).
  static const indigo = Color(0xFF3A31D8);
  static const indigoInk = Color(0xFF261FA8);
  static const indigoSoft = Color(0xFFEEF0FF);
  static const indigoLine = Color(0xFFC5CBFF);
  static const indigoHover = Color(0xFF433AE3);
  static const indigoPressed = Color(0xFF2E26BA);
  static const indigoLip = Color(0xFF1D158A);

  // Emerald: confirmed or positive (`--ok`).
  static const emerald = Color(0xFF066B49);
  static const emeraldSoft = Color(0xFFDEF7EE);
  static const emeraldFill = Color(0xFF0FB07A);
  static const emeraldDot = Color(0xFF10B981);
  static const emeraldOnNavy = Color(0xFF34D399);

  // Amber: attention (the summary's #B45309; `--warn` for text on its soft
  // background).
  static const amber = Color(0xFFB45309);
  static const amberInk = Color(0xFF92400E);
  static const amberSoft = Color(0xFFFFFBEB);
  static const amberLine = Color(0xFFF3CF7A);
  static const amberDot = Color(0xFFF59E0B);
  // The Paid card's training tag (HTML 7588).
  static const trainingTag = Color(0xFFFFDF68);

  // Crimson: destructive or overdue (the summary's #BE123C / #E11D48;
  // `--bad` for text).
  static const crimson = Color(0xFFBE123C);
  static const crimsonFill = Color(0xFFE11D48);
  static const crimsonInk = Color(0xFFB01238);
  static const crimsonSoft = Color(0xFFFDE3E9);
  static const crimsonLine = Color(0xFFF2B8C6);
  static const crimsonWash = Color(0xFFFFF5F7);
  static const trashWash = Color(0xFFFEF2F2);
  static const trashLine = Color(0xFFFECACA);
  static const crimsonDot = Color(0xFFF43F5E);
  static const crimsonOnNavy = Color(0xFFFDA4AF);

  // Slate: everything else, about 90 % of the surface (Tailwind's slate
  // scale, which the prototype's CSS uses).
  static const slate50 = Color(0xFFF8FAFC);
  static const slate100 = Color(0xFFF1F5F9);
  static const slate200 = Color(0xFFE2E8F0);
  static const slate300 = Color(0xFFCBD5E1);
  static const slate400 = Color(0xFF94A3B8);
  static const slate500 = Color(0xFF64748B);
  static const slate600 = Color(0xFF475569);
  static const slate700 = Color(0xFF334155);
  static const slate900 = Color(0xFF0F172A);

  // The prototype's own neutrals, between the slate steps.
  static const ink3 = Color(0xFF4B5565);
  static const pool = Color(0xFFE5E9F1);
  static const tonal = Color(0xFFECEFF6);
  static const line = Color(0xFFDCE2EE);
  static const lineStrong = Color(0xFFC5CDDF);
  static const lineSoft = Color(0xFFEDF0F6);
  static const lineDialog = Color(0xFFEAEEF5);
  static const barEdge = Color(0xFFCBD3E2);
  static const white = Color(0xFFFFFFFF);

  // Dark navy: the side menus and the cash display (`--slate`, the dual
  // rail's outer dock and its sub-rail).
  static const navy = Color(0xFF161C30);
  static const navyDeep = Color(0xFF0E1322);
  static const navyRaised = Color(0xFF1C253B);
  static const onNavy = Color(0xFFCBD5E1);
  static const onNavyMuted = Color(0xFF94A3B8);
  static const onNavyBright = Color(0xFFE2E8F0);

  /// The scrim behind a dialog: rgba(17, 24, 39, .46).
  static const scrim = Color(0x75111827);
}
