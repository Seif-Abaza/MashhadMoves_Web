import 'package:flutter/material.dart';

/// Centralized colour tokens for the Mashhad Moves cinematic identity.
///
/// Metallic gold on deep matte black. Gold is an accent for identity and
/// emphasis — never a default background. Values may be tuned here only.
abstract final class AppColors {
  // Core brand
  static const Color primaryGold = Color(0xFFD4AF37);
  static const Color secondaryGold = Color(0xFFB8860B);
  static const Color champagneGold = Color(0xFFF1DFA8);

  // Surfaces
  static const Color deepBlack = Color(0xFF0B0B0D);
  static const Color surfaceBlack = Color(0xFF141416);
  static const Color elevatedSurface = Color(0xFF1C1C20);
  static const Color border = Color(0xFF303034);

  // Text
  static const Color primaryText = Color(0xFFF5F3EE);
  static const Color secondaryText = Color(0xFFB8B5AE);
  // Slightly lifted from the brief's #77746F for WCAG AA on deep backgrounds.
  static const Color mutedText = Color(0xFF8B8882);
  static const Color onGold = Color(0xFF111111);

  // Semantic
  static const Color success = Color(0xFF4CAF82);
  static const Color warning = Color(0xFFE5AD45);
  static const Color error = Color(0xFFD65B5B);
  static const Color info = Color(0xFF6FA8D8);

  // Utilities
  static const Color transparent = Color(0x00000000);
  static const Color scrim = Color(0xB3000000);
  static const Color goldScrim = Color(0x26D4AF37);
}
