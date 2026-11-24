import 'package:flutter/material.dart';

import 'app_colors.dart';

/// Limited gradients — reserved for brand marks, image scrims and highlights.
abstract final class AppGradients {
  /// Metallic gold. Use only for the brand/logo and primary emphasis.
  static const LinearGradient metallicGold = LinearGradient(
    colors: <Color>[
      AppColors.secondaryGold,
      AppColors.primaryGold,
      AppColors.champagneGold,
    ],
    stops: <double>[0, 0.55, 1],
  );

  /// Dark-to-transparent scrim behind text on artwork.
  static const LinearGradient imageScrim = LinearGradient(
    begin: Alignment.topCenter,
    end: Alignment.bottomCenter,
    colors: <Color>[
      AppColors.transparent,
      Color(0x990B0B0D),
      AppColors.deepBlack,
    ],
    stops: <double>[0.25, 0.7, 1],
  );

  /// Very subtle surface lift for hero panels.
  static const LinearGradient surfaceLift = LinearGradient(
    begin: Alignment.topLeft,
    end: Alignment.bottomRight,
    colors: <Color>[AppColors.elevatedSurface, AppColors.surfaceBlack],
  );
}
