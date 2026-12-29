import 'dart:async';
import 'package:flutter/material.dart';
import 'package:sahabat_bumil_v2/utils/sizer.dart';

/// Hero at the top of the Aqiqah page, like the hero on the home page of
/// sahabataqiqah.co.id: photos that fade into each other while slowly zooming
/// in, a dark gradient and a large white heading at the bottom, above the
/// page dots.
///
/// [images] are image providers so the page passes network images and tests
/// can pass local ones.
class AqiqahHero extends StatefulWidget {
  final List<ImageProvider> images;
  final String title;
  final double height;
  final Duration slide;
  final Duration fade;

  const AqiqahHero({
    super.key,
    required this.images,
    required this.title,
    required this.height,
    this.slide = const Duration(seconds: 7),
    this.fade = const Duration(milliseconds: 1800),
  });

  @override
  State<AqiqahHero> createState() => _AqiqahHeroState();
}

class _AqiqahHeroState extends State<AqiqahHero> {
  int current = 0;
  Timer? timer;
  // How often each photo has come up; part of its key, so its zoom starts
  // again from the beginning (while it is still invisible) each time.
  late final List<int> shows = List.filled(widget.images.length, 0);
  bool precached = false;

  @override
  void initState() {
    super.initState();
    if (widget.images.length > 1) {
      timer = Timer.periodic(widget.slide, (_) {
        if (!mounted) return;
        setState(() {
          current = (current + 1) % widget.images.length;
          shows[current]++;
        });
      });
    }
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    // Load every photo up front so the next one is ready when it fades in.
    if (!precached) {
      precached = true;
      for (final image in widget.images) {
        precacheImage(image, context, onError: (_, __) {});
      }
    }
  }

  @override
  void dispose() {
    timer?.cancel();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return Container(
      height: widget.height,
      decoration: BoxDecoration(
        color: Colors.black,
        borderRadius: BorderRadius.only(bottomLeft: Radius.circular(60)),
      ),
      child: ClipRRect(
        borderRadius: BorderRadius.only(bottomLeft: Radius.circular(60)),
        child: Stack(
          fit: StackFit.expand,
          children: [
            for (var i = 0; i < widget.images.length; i++)
              AnimatedOpacity(
                opacity: i == current ? 1 : 0,
                duration: widget.fade,
                curve: Curves.easeInOut,
                child: _KenBurns(
                  key: ValueKey('$i-${shows[i]}'),
                  // Keeps zooming while it fades out.
                  duration: widget.slide + widget.fade,
                  child: Image(
                    image: widget.images[i],
                    fit: BoxFit.cover,
                    errorBuilder: (context, error, stack) => SizedBox(),
                  ),
                ),
              ),
            // Darker at the top (status bar and the page's buttons) and at the
            // bottom, under the heading.
            DecoratedBox(
              decoration: BoxDecoration(
                gradient: LinearGradient(
                  begin: Alignment.topCenter,
                  end: Alignment.bottomCenter,
                  stops: [0.0, 0.3, 0.55, 1.0],
                  colors: [
                    Colors.black.withValues(alpha: 0.55),
                    Colors.black.withValues(alpha: 0.2),
                    Colors.black.withValues(alpha: 0.3),
                    Colors.black.withValues(alpha: 0.85),
                  ],
                ),
              ),
            ),
            if (widget.title.isNotEmpty)
              Positioned(
                left: 6.6.w,
                right: 6.6.w,
                // Above the dots, with room between them.
                bottom: widget.images.length > 1 ? 14.0.w : 8.0.w,
                child: Text(
                  widget.title,
                  style: TextStyle(
                    color: Colors.white,
                    fontSize: 27.0.sp,
                    fontWeight: FontWeight.w700,
                    height: 1.12,
                    shadows: [Shadow(blurRadius: 10, color: Colors.black)],
                  ),
                ),
              ),
            if (widget.images.length > 1)
              Positioned(
                left: 0,
                right: 0,
                bottom: 5.0.w,
                child: Row(
                  mainAxisAlignment: MainAxisAlignment.center,
                  children: [
                    for (var i = 0; i < widget.images.length; i++)
                      AnimatedContainer(
                        duration: Duration(milliseconds: 300),
                        margin: EdgeInsets.symmetric(horizontal: 1.0.w),
                        width: i == current ? 5.0.w : 1.5.w,
                        height: 1.5.w,
                        decoration: BoxDecoration(
                          color: i == current ? Theme.of(context).primaryColor : Colors.white,
                          borderRadius: BorderRadius.circular(1.5.w),
                        ),
                      ),
                  ],
                ),
              ),
          ],
        ),
      ),
    );
  }
}

/// Slow zoom-in while a photo is shown (the website's "Ken Burns" effect).
class _KenBurns extends StatelessWidget {
  final Duration duration;
  final Widget child;

  const _KenBurns({super.key, required this.duration, required this.child});

  @override
  Widget build(BuildContext context) {
    return TweenAnimationBuilder<double>(
      tween: Tween(begin: 1.0, end: 1.15),
      duration: duration,
      curve: Curves.linear,
      builder: (context, scale, child) => Transform.scale(scale: scale, child: child),
      child: child,
    );
  }
}
