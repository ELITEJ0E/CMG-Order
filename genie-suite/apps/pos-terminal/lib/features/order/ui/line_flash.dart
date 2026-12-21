import 'package:flutter/foundation.dart';
import 'package:riverpod_annotation/riverpod_annotation.dart';

part 'line_flash.g.dart';

/// The ticket line an add or an edit just touched, which tints for a moment
/// and scrolls into view (the prototype's `.flash`, c07). Each flash is a
/// new [seq], so the same line flashes again on its next add; once shown it
/// clears, so a line drawn again later doesn't.
@immutable
final class FlashedLine {
  const new(this.lineId, this.seq);

  final String lineId;
  final int seq;
}

@Riverpod(keepAlive: true)
class LineFlash extends _$LineFlash {
  @override
  FlashedLine? build() => null;

  void flash(String lineId) =>
      state = FlashedLine(lineId, (state?.seq ?? 0) + 1);

  /// The line has shown flash [seq]: it won't flash again when the ticket
  /// is next drawn.
  void shown(int seq) {
    if (state?.seq == seq) state = null;
  }
}
