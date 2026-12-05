import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter_spinkit/flutter_spinkit.dart';

/// Full-screen photo viewer with pinch-to-zoom.
class PhotoPreview extends StatelessWidget {
  final ImageProvider image;

  const PhotoPreview({super.key, required this.image});

  static Future<void> open(BuildContext context, ImageProvider image) {
    return Navigator.of(context).push(PageRouteBuilder(
      opaque: false,
      transitionDuration: const Duration(milliseconds: 200),
      reverseTransitionDuration: const Duration(milliseconds: 200),
      pageBuilder: (_, __, ___) => PhotoPreview(image: image),
      transitionsBuilder: (_, animation, __, child) => FadeTransition(opacity: animation, child: child),
    ));
  }

  /// Preview for a photo URL from the server.
  static Future<void> openUrl(BuildContext context, String url) => open(context, NetworkImage(url));

  /// Preview for a photo picked on the phone (not uploaded yet).
  static Future<void> openFile(BuildContext context, File file) => open(context, FileImage(file));

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: Colors.black,
      body: Stack(
        children: [
          Positioned.fill(
            child: InteractiveViewer(
              minScale: 1,
              maxScale: 5,
              child: Center(
                child: Image(
                  image: image,
                  fit: BoxFit.contain,
                  loadingBuilder: (context, child, progress) => progress == null
                      ? child
                      : const SpinKitDoubleBounce(color: Colors.white),
                  errorBuilder: (context, error, stack) => const Text(
                    'Foto tidak dapat ditampilkan.',
                    style: TextStyle(color: Colors.white),
                  ),
                ),
              ),
            ),
          ),
          SafeArea(
            child: Align(
              alignment: Alignment.topRight,
              child: IconButton(
                tooltip: 'Tutup',
                icon: const Icon(Icons.close, color: Colors.white, size: 30),
                onPressed: () => Navigator.of(context).pop(),
              ),
            ),
          ),
        ],
      ),
    );
  }
}

/// Drop-in for Image.network that opens [PhotoPreview] when tapped.
class PreviewNetworkImage extends StatelessWidget {
  final String url;
  final double? height, width;
  final BoxFit? fit;
  final ImageLoadingBuilder? loadingBuilder;

  const PreviewNetworkImage(this.url,
      {super.key, this.height, this.width, this.fit, this.loadingBuilder});

  @override
  Widget build(BuildContext context) {
    return GestureDetector(
      onTap: () => PhotoPreview.openUrl(context, url),
      child: Image.network(url, height: height, width: width, fit: fit, loadingBuilder: loadingBuilder),
    );
  }
}

/// Drop-in for Image.file that opens [PhotoPreview] when tapped.
class PreviewFileImage extends StatelessWidget {
  final File file;
  final double? height, width;
  final BoxFit? fit;

  const PreviewFileImage(this.file, {super.key, this.height, this.width, this.fit});

  @override
  Widget build(BuildContext context) {
    return GestureDetector(
      onTap: () => PhotoPreview.openFile(context, file),
      child: Image.file(file, height: height, width: width, fit: fit),
    );
  }
}
