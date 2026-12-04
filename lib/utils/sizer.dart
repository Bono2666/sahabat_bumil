// Drop-in replacement for `package:sizer/sizer.dart`.
//
// All font sizes in this app were tuned against the XD design with sizer 2.x,
// where `.sp` was linear in screen width (`value * width / 300`). sizer 3.x
// changed `.sp` to a formula that multiplies the value by itself, which
// shrinks body text (13.sp: 15.6 -> ~9) and enlarges headings. Import this
// file instead of the package so `.sp` keeps the sizer 2 behaviour.
import 'package:sizer/sizer.dart' show Device;

export 'package:sizer/sizer.dart' hide SizerExt;

extension SizerCompat on num {
  /// Percentage of the screen height.
  double get h => this * Device.height / 100;

  /// Percentage of the screen width.
  double get w => this * Device.width / 100;

  /// Scalable font size, same formula as sizer 2.x.
  double get sp => this * (Device.width / 3) / 100;
}
