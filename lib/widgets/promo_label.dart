import 'package:flutter/material.dart';
import 'package:sahabat_bumil_v2/utils/sizer.dart';

/// Ribbon label ("Promo", "Bonus Hadiah") on product cards: a rounded bar with
/// a small tail at the bottom left, as wide as its text. Same shape as the old
/// images/bg_label.png, which had a fixed width.
class PromoLabel extends StatelessWidget {
  final String text;
  final Color color;
  final double? height;

  /// Maroon label (images/bg_label.png).
  static const Color dark = Color(0xFF410B13);

  /// Orange label (images/bg_label_light.png).
  static const Color light = Color(0xFFFF8C42);

  const PromoLabel(this.text, {super.key, this.color = dark, this.height});

  @override
  Widget build(BuildContext context) {
    final h = height ?? 7.9.w;
    return CustomPaint(
      painter: _RibbonPainter(color),
      child: SizedBox(
        height: h,
        child: Padding(
          // The text sits in the bar, above the tail.
          padding: EdgeInsets.only(left: 3.4.w, right: 3.4.w, bottom: h * _RibbonPainter.tail),
          child: Align(
            alignment: Alignment.centerLeft,
            widthFactor: 1,
            child: Text(
              text,
              maxLines: 1,
              style: TextStyle(color: Colors.white, fontSize: 9.0.sp),
            ),
          ),
        ),
      ),
    );
  }
}

class _RibbonPainter extends CustomPainter {
  final Color color;

  _RibbonPainter(this.color);

  /// Share of the height taken by the tail below the bar (26 of 115 px in the
  /// original image).
  static const double tail = 26 / 115;

  @override
  void paint(Canvas canvas, Size size) {
    // Drawn in the original image's units (115 high), the middle stretched.
    final s = size.height / 115;
    final w = size.width;
    final bar = 89 * s;
    final r = bar / 2;
    final path = Path()
      ..moveTo(40 * s, 115 * s) // tail tip
      ..lineTo(40 * s, 93 * s)
      ..quadraticBezierTo(40 * s, bar, 44 * s, bar)
      ..lineTo(w - r, bar)
      ..arcToPoint(Offset(w - r, 0), radius: Radius.circular(r), clockwise: false)
      ..lineTo(45 * s, 0)
      ..cubicTo(15 * s, 0, 0, 25 * s, 1 * s, 55 * s)
      ..cubicTo(2 * s, 85 * s, 20 * s, 105 * s, 40 * s, 115 * s)
      ..close();
    canvas.drawPath(path, Paint()..color = color..isAntiAlias = true);
  }

  @override
  bool shouldRepaint(_RibbonPainter old) => old.color != color;
}
