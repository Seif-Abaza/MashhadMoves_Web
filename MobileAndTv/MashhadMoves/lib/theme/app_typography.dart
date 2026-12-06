import 'package:flutter/material.dart';

import '../core/theme/app_typography.dart';
export '../core/theme/app_typography.dart';

/// Legacy typography API used by the older widgets and theme tests.
abstract final class AppTypography {
  static const String fontFamily = 'Cairo';
  static const List<String> fontFamilyFallback = <String>[
    'Cairo',
    'Noto Sans Arabic',
    'Roboto',
    'Arial',
  ];

  static TextTheme build({
    required Color primary,
    required Color secondary,
    required Color muted,
  }) {
    return TextTheme(
      displayLarge: AppText.heroTitle(size: 40, color: primary),
      displayMedium: AppText.heroTitle(size: 32, color: primary),
      displaySmall: AppText.heroTitle(size: 28, color: primary),
      headlineLarge: AppText.sectionTitle(size: 26).copyWith(color: primary),
      headlineMedium: AppText.sectionTitle(size: 22).copyWith(color: primary),
      headlineSmall: AppText.sectionTitle(size: 18).copyWith(color: primary),
      titleLarge: AppText.sectionTitle(size: 20).copyWith(color: primary),
      titleMedium: AppText.cardTitle(size: 16).copyWith(color: primary),
      titleSmall: AppText.cardTitle(size: 14).copyWith(color: primary),
      bodyLarge: TextStyle(
        fontFamily: fontFamily,
        fontFamilyFallback: fontFamilyFallback,
        fontSize: 16,
        fontWeight: FontWeight.w400,
        color: primary,
      ),
      bodyMedium: AppText.cardMeta(size: 14).copyWith(color: secondary),
      bodySmall: AppText.cardMeta(size: 12).copyWith(color: muted),
      labelLarge: AppText.buttonLabel(size: 14, color: primary),
      labelMedium: AppText.cardMeta(size: 12).copyWith(color: secondary),
      labelSmall: AppText.cardMeta(size: 11).copyWith(color: muted),
    );
  }
}
