import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';

/// Typography scale: elegant headings, neutral body, compact captions.
/// Arabic and Latin share the same metric-friendly stack (no decorative body font).
abstract final class AppTypography {
  static const String fontFamily = 'Cairo';
  static const List<String> fontFamilyFallback = <String>[
    'Cairo',
    'Noto Sans Arabic',
    'Roboto',
    'Arial',
  ];

  static TextStyle _style({
    required double size,
    required FontWeight weight,
    required Color color,
    double height = 1.25,
    double letterSpacing = 0,
  }) {
    return GoogleFonts.cairo(
      textStyle: TextStyle(
        fontFamily: fontFamily,
        fontFamilyFallback: fontFamilyFallback,
        fontSize: size,
        fontWeight: weight,
        color: color,
        height: height,
        letterSpacing: letterSpacing,
        locale: const Locale('ar'),
      ),
    );
  }

  static TextTheme build({
    required Color primary,
    required Color secondary,
    required Color muted,
  }) {
    return TextTheme(
      displayLarge: _style(
        size: 40,
        weight: FontWeight.w700,
        color: primary,
        height: 1.1,
        letterSpacing: -0.5,
      ),
      displayMedium: _style(
        size: 32,
        weight: FontWeight.w700,
        color: primary,
        height: 1.12,
      ),
      displaySmall: _style(
        size: 28,
        weight: FontWeight.w600,
        color: primary,
        height: 1.15,
      ),
      headlineLarge: _style(
        size: 26,
        weight: FontWeight.w600,
        color: primary,
        height: 1.2,
      ),
      headlineMedium: _style(
        size: 22,
        weight: FontWeight.w600,
        color: primary,
      ),
      headlineSmall: _style(
        size: 18,
        weight: FontWeight.w600,
        color: primary,
      ),
      titleLarge: _style(
        size: 20,
        weight: FontWeight.w600,
        color: primary,
      ),
      titleMedium: _style(
        size: 16,
        weight: FontWeight.w600,
        color: primary,
      ),
      titleSmall: _style(
        size: 14,
        weight: FontWeight.w500,
        color: primary,
      ),
      bodyLarge: _style(size: 16, weight: FontWeight.w400, color: primary),
      bodyMedium: _style(size: 14, weight: FontWeight.w400, color: secondary),
      bodySmall: _style(size: 12, weight: FontWeight.w400, color: muted),
      labelLarge: _style(
        size: 14,
        weight: FontWeight.w600,
        color: primary,
        letterSpacing: 0.2,
      ),
      labelMedium: _style(size: 12, weight: FontWeight.w600, color: secondary),
      labelSmall: _style(size: 11, weight: FontWeight.w500, color: muted),
    );
  }
}
