import 'package:flutter/gestures.dart';
import 'package:flutter/material.dart';
import 'package:url_launcher/url_launcher.dart';

/// Text that turns web addresses (http://, https://, www.) into tappable links
/// which open in the phone's browser.
class LinkText extends StatefulWidget {
  final String text;
  final TextStyle? style;

  const LinkText(this.text, {super.key, this.style});

  @override
  State<LinkText> createState() => _LinkTextState();
}

class _LinkTextState extends State<LinkText> {
  // Stops at whitespace and characters that can't be part of a typed URL.
  static final _urlPattern = RegExp(r'(?:https?://|www\.)[^\s<>"]+', caseSensitive: false);
  // Punctuation that usually ends the sentence rather than the URL.
  static final _trailing = RegExp(r'[.,!?:;)\]}\x27"]+$');

  final List<TapGestureRecognizer> _recognizers = [];

  @override
  void dispose() {
    _disposeRecognizers();
    super.dispose();
  }

  void _disposeRecognizers() {
    for (final r in _recognizers) {
      r.dispose();
    }
    _recognizers.clear();
  }

  Future<void> _open(String url) async {
    final uri = Uri.tryParse(url.toLowerCase().startsWith('www.') ? 'https://$url' : url);
    if (uri == null) return;
    final opened = await launchUrl(uri, mode: LaunchMode.externalApplication).catchError((_) => false);
    if (!opened && mounted) {
      ScaffoldMessenger.maybeOf(context)
          ?.showSnackBar(const SnackBar(content: Text('Tautan tidak dapat dibuka.')));
    }
  }

  @override
  Widget build(BuildContext context) {
    _disposeRecognizers();

    final text = widget.text;
    final spans = <InlineSpan>[];
    var start = 0;
    for (final m in _urlPattern.allMatches(text)) {
      var url = m.group(0)!;
      url = url.replaceFirst(_trailing, '');
      if (url.length <= 4) continue; // just "www." on its own
      if (m.start > start) spans.add(TextSpan(text: text.substring(start, m.start)));
      final recognizer = TapGestureRecognizer()..onTap = () => _open(url);
      _recognizers.add(recognizer);
      spans.add(TextSpan(
        text: url,
        style: TextStyle(
          color: Colors.blue.shade700, // readable on white, unlike the brand orange
          decoration: TextDecoration.underline,
        ),
        recognizer: recognizer,
      ));
      start = m.start + url.length;
    }
    if (start < text.length) spans.add(TextSpan(text: text.substring(start)));

    return Text.rich(TextSpan(style: widget.style, children: spans));
  }
}
