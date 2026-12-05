import 'package:flutter/gestures.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:sahabat_bumil_v2/widgets/link_text.dart';

/// Returns (text, isLink) for each span LinkText produced.
Future<List<(String, bool)>> spansOf(WidgetTester tester, String input) async {
  await tester.pumpWidget(MaterialApp(home: Scaffold(body: LinkText(input))));
  final rich = tester.widget<RichText>(find.byType(RichText));
  final out = <(String, bool)>[];
  rich.text.visitChildren((span) {
    if (span is TextSpan && span.text != null) {
      out.add((span.text!, span.recognizer is TapGestureRecognizer));
    }
    return true;
  });
  return out;
}

void main() {
  testWidgets('plain text has no links', (tester) async {
    expect(await spansOf(tester, 'Bunda, apakah normal?'), [('Bunda, apakah normal?', false)]);
  });

  testWidgets('https link in the middle of a sentence', (tester) async {
    expect(await spansOf(tester, 'Baca di https://example.com/artikel?id=5 ya'), [
      ('Baca di ', false),
      ('https://example.com/artikel?id=5', true),
      (' ya', false),
    ]);
  });

  testWidgets('trailing punctuation stays outside the link', (tester) async {
    expect(await spansOf(tester, 'Cek www.sahabataqiqah.co.id.'), [
      ('Cek ', false),
      ('www.sahabataqiqah.co.id', true),
      ('.', false),
    ]);
    expect(await spansOf(tester, '(lihat http://a.id/x),'), [
      ('(lihat ', false),
      ('http://a.id/x', true),
      ('),', false),
    ]);
  });

  testWidgets('several links and line breaks', (tester) async {
    expect(await spansOf(tester, 'https://a.id\nwww.b.id'), [
      ('https://a.id', true),
      ('\n', false),
      ('www.b.id', true),
    ]);
  });
}
