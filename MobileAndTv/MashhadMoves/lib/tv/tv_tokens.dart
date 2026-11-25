import 'package:flutter/material.dart';

import '../theme/app_spacing.dart';

/// TV-safe spacing and target sizes designed for a 1920x1080 panel, scaling
/// up to 4K. Overscan-safe margins keep focus rings and text away from edges.
///
/// Android TVs usually expose a 1920x1080 panel as a 960x540 dp viewport at
/// devicePixelRatio 2. Sizes here are expressed in *physical design pixels*,
/// so [scale] divides by the device pixel ratio: the design measures the same
/// at 1080p on every density, and doubles on a 4K panel.
abstract final class TvTokens {
  static const double baseWidth = 1920;
  static const double baseHeight = 1080;

  static double scale(BuildContext context) {
    final MediaQueryData media = MediaQuery.of(context);
    final double physicalWidth = media.size.width * media.devicePixelRatio;
    // 4K (3840) gets 2x; clamp so 720p and ultra-wide panels stay usable.
    return (physicalWidth / baseWidth).clamp(0.5, 2.0) /
        media.devicePixelRatio;
  }

  static double px(BuildContext context, double value) => value * scale(context);

  static const double overscanHorizontal = AppSpacing.xxl;
  static const double overscanVertical = AppSpacing.xl;

  static const double sidebarWidth = 240;
  static const double heroHeight = 560;
  static const double cardWidth = 300;
  static const double posterHeight = 430;
  static const double landscapeHeight = 169; // 16:9 at cardWidth
  static const double carouselHeight = 250;
  static const double focusTarget = 56;

  static const double titleSize = 46;
  static const double subtitleSize = 28;
  static const double bodySize = 24;
  static const double captionSize = 18;
}
