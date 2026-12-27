import 'dart:convert';

import 'package:http/http.dart' as http;

import 'api.dart';

/// An article as served by get_articles.php (written in the web admin).
class Article {
  final String id;
  final String title;
  final String image;
  final String content; // HTML
  final String share; // link sent by the Share button; may be empty
  final int? week;

  const Article({
    required this.id,
    required this.title,
    required this.image,
    required this.content,
    required this.share,
    this.week,
  });

  factory Article.fromJson(Map<String, dynamic> j) => Article(
        id: '${j['id']}',
        title: '${j['title'] ?? ''}',
        image: '${j['image'] ?? ''}',
        content: '${j['content'] ?? ''}',
        share: '${j['share'] ?? ''}',
        week: j['week'] is int ? j['week'] : int.tryParse('${j['week']}'),
      );
}

/// Loads the published articles once per app session and shares the result
/// between Home, Monitoring, Search, the article list and the article page.
class ArticleRepo {
  static Future<List<Article>>? _all;

  /// All published articles, newest first. A failed load is not cached, so the
  /// next screen that asks tries again.
  static Future<List<Article>> all() {
    return _all ??= _fetch().catchError((Object e) {
      _all = null;
      throw e;
    });
  }

  static Future<List<Article>> _fetch() async {
    final res = await http.get(apiUri('get_articles.php')).timeout(const Duration(seconds: 30));
    if (res.statusCode != 200) {
      throw Exception('get_articles.php: HTTP ${res.statusCode}');
    }
    final list = jsonDecode(res.body) as List;
    return [for (final j in list) Article.fromJson(Map<String, dynamic>.from(j))];
  }
}
