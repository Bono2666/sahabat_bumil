import 'dart:convert';

import 'package:http/http.dart' as http;

/// WhatsApp OTP login against the Sahabat Bumil API (replaces Firebase phone auth).
class AuthApi {
  static const _base = 'https://sahabataqiqah.co.id/sahabat_bumil/api';

  /// Asks the server to send a 6-digit code to [phone] via WhatsApp.
  static Future<AuthResult> sendOtp(String phone) =>
      _post('send_otp.php', {'phone': phone});

  /// Checks [code]; on success [AuthResult.token] holds the login token.
  static Future<AuthResult> verifyOtp(String phone, String code) =>
      _post('verify_otp.php', {'phone': phone, 'code': code});

  /// Revokes [token] on the server. Failures are ignored: the app forgets the
  /// token locally either way.
  static Future<void> logout(String token) async {
    if (token.isEmpty) return;
    try {
      await http
          .post(Uri.parse('$_base/logout.php'), headers: {'Authorization': 'Bearer $token'})
          .timeout(const Duration(seconds: 10));
    } catch (_) {}
  }

  static Future<AuthResult> _post(String path, Map<String, String> body) async {
    try {
      final res = await http
          .post(Uri.parse('$_base/$path'), body: body)
          .timeout(const Duration(seconds: 30));
      final data = jsonDecode(res.body);
      if (data is! Map<String, dynamic>) return AuthResult.failure();
      return AuthResult(
        success: data['success'] == true,
        message: data['message'] as String?,
        token: data['token'] as String?,
        retryAfter: data['retry_after'] as int?,
      );
    } catch (_) {
      return AuthResult.failure('Tidak dapat terhubung ke server. Periksa koneksi internet Bunda.');
    }
  }
}

class AuthResult {
  final bool success;
  final String? message;
  final String? token;
  final int? retryAfter;

  const AuthResult({required this.success, this.message, this.token, this.retryAfter});

  factory AuthResult.failure([String? message]) =>
      AuthResult(success: false, message: message ?? 'Terjadi kesalahan. Silakan coba lagi.');
}
