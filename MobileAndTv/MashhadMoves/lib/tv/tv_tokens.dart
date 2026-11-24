import 'package:flutter/material.dart';

import '../theme/app_spacing.dart';

/// TV-safe spacing and target sizes for 1920x1080, scaling up to 4K.
/// Overscan-safe margins keep focus rings and text away from screen edges.
abstract final class TvTokens {
  static const double baseWidth = 1920;
  static const double baseHeight = 1080;

  static double scale(BuildContext context) {
    final double width = MediaQuery.of(context).size.width;
    if (width <= baseWidth) return 1.0;
    // 4K (3840) gets 2x; clamp so ultra-wide displays stay sane.
    return (width / baseWidth).clamp(1.0, 2.0);
  }

  static double px(BuildContext context, double value) => value * scale(context);

  static const double overscanHorizontal = AppSpacing.xxl;
  static const double overscanVertical = AppSpacing.xl;

  static const double sidebarWidth = 240;
  static const double heroHeight = 560;
  static const double cardWidth = 300;
  static const double posterHeight = 430;
  static const double landscapeHeight = 200;
  static const double carouselHeight = 480;
  static const double focusTarget = 56;

  static const double titleSize = 46;
  static const double subtitleSize = 28;
  static const double bodySize = 24;
  static const double captionSize = 18;
}
