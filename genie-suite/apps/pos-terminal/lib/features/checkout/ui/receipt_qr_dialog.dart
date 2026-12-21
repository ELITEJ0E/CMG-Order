import 'package:flutter/widgets.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/core/widgets/pos_dialog.dart';
import 'package:qr/qr.dart';

/// QR e-receipt: the code of the receipt's [url] (the device's receipt base
/// URL and the order's token), 240 square. Pops true on Done; the scrim
/// closes it with nothing recorded.
class ReceiptQrDialog extends StatelessWidget {
  const new({required this.url, super.key});

  final String url;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    return PosDialog(
      title: l10n.receiptQrTitle,
      subtitle: l10n.receiptQrSubtitle,
      width: PosDialogWidth.narrow,
      actions: [
        // `.btn.pri.big` in `.sh-foot`: 48 tall and flat.
        PosButton(
          label: l10n.receiptQrDone,
          size: PosButtonSize.lg,
          height: 48,
          variant: PosButtonVariant.primary,
          onPressed: () => Navigator.of(context).pop(true),
        ),
      ],
      body: Center(
        child: Semantics(
          image: true,
          label: url,
          child: SizedBox.square(dimension: 240, child: QrCodeView(data: url)),
        ),
      ),
    );
  }
}

/// [data] as a QR code (error correction M), black modules on white with
/// the standard four-module quiet zone, scaled to the space given.
class QrCodeView extends StatelessWidget {
  const new({required this.data, super.key});

  final String data;

  @override
  Widget build(BuildContext context) => CustomPaint(
    painter: _QrPainter(QrImage(QrCode(payload: QrPayload.fromString(data)))),
  );
}

class _QrPainter extends CustomPainter {
  const new(this.image);

  final QrImage image;

  static const _quiet = 4;

  @override
  void paint(Canvas canvas, Size size) {
    final count = image.moduleCount;
    final module = size.shortestSide / (count + 2 * _quiet);
    canvas.drawRect(
      Offset.zero & size,
      Paint()..color = const Color(0xFFFFFFFF),
    );
    final dark = Paint()..color = const Color(0xFF0F172A);
    final path = Path();
    for (var row = 0; row < count; row++) {
      for (var col = 0; col < count; col++) {
        if (!image.isDark(row, col)) continue;
        path.addRect(
          Rect.fromLTWH(
            (col + _quiet) * module,
            (row + _quiet) * module,
            module,
            module,
          ),
        );
      }
    }
    canvas.drawPath(path, dark);
  }

  @override
  bool shouldRepaint(_QrPainter oldDelegate) => oldDelegate.image != image;
}
