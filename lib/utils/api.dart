import '../main.dart';

/// Address of an API endpoint with its query values URL-encoded, so text such
/// as names, titles or notes containing "&", "#", "+" or spaces reaches the
/// server intact. Null values are left out.
Uri apiUri(String endpoint, [Map<String, Object?> params = const {}]) {
  return Uri.https('sahabataqiqah.co.id', '/sahabat_bumil/api/$endpoint', {
    for (final e in params.entries)
      if (e.value != null) e.key: '${e.value}',
  });
}

/// Header with the WhatsApp login token, for endpoints that need a logged-in user.
Map<String, String> authHeaders() => {'Authorization': 'Bearer ${prefs.getAuthToken}'};
