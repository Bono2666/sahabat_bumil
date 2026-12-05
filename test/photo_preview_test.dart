import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:sahabat_bumil_v2/widgets/photo_preview.dart';

// 1x1 transparent PNG.
final _png = base64Decode(
    'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=');

void main() {
  testWidgets('tapping a photo opens the full-screen preview and ✕ closes it', (tester) async {
    await tester.pumpWidget(MaterialApp(
      home: Scaffold(
        body: Builder(
          builder: (context) => GestureDetector(
            onTap: () => PhotoPreview.open(context, MemoryImage(_png)),
            child: const Text('thumbnail'),
          ),
        ),
      ),
    ));

    expect(find.byType(PhotoPreview), findsNothing);
    await tester.tap(find.text('thumbnail'));
    await tester.pumpAndSettle();
    expect(find.byType(PhotoPreview), findsOneWidget);
    expect(find.byType(InteractiveViewer), findsOneWidget);

    await tester.tap(find.byTooltip('Tutup'));
    await tester.pumpAndSettle();
    expect(find.byType(PhotoPreview), findsNothing);
  });
}
