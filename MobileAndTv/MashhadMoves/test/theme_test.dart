import 'dart:math' as math;

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:yourappname/theme/app_colors.dart';
import 'package:yourappname/theme/app_radius.dart';
import 'package:yourappname/theme/app_spacing.dart';
import 'package:yourappname/theme/app_theme.dart';
import 'package:yourappname/theme/app_typography.dart';
import 'package:yourappname/theme/components.dart';
import 'package:yourappname/utils/color.dart' as legacy;

double _contrast(Color a, Color b) {
  double channel(double v) => v <= 0.03928
      ? v / 12.92
      : math.pow((v + 0.055) / 1.055, 2.4).toDouble();
  double luminance(Color c) =>
      0.2126 * channel(c.r) + 0.7152 * channel(c.g) + 0.0722 * channel(c.b);

  final double l1 = luminance(a);
  final double l2 = luminance(b);
  return (l1 > l2 ? l1 + 0.05 : l2 + 0.05) /
      (l1 > l2 ? l2 + 0.05 : l1 + 0.05);
}

void main() {
  group('Design tokens', () {
    test('brand palette is metallic gold on deep matte black', () {
      expect(AppColors.primaryGold, const Color(0xFFD4AF37));
      expect(AppColors.deepBlack, const Color(0xFF0B0B0D));
      expect(AppColors.surfaceBlack, const Color(0xFF141416));
      expect(AppColors.elevatedSurface, const Color(0xFF1C1C20));
    });

    test('primary text and gold-on-dark meet WCAG AA contrast', () {
      expect(_contrast(AppColors.primaryText, AppColors.deepBlack), greaterThan(4.5));
      expect(_contrast(AppColors.primaryGold, AppColors.deepBlack), greaterThan(4.5));
      expect(_contrast(AppColors.mutedText, AppColors.surfaceBlack), greaterThan(4.5));
      expect(_contrast(AppColors.onGold, AppColors.primaryGold), greaterThan(4.5));
    });

    test('spacing, radius, typography include Arabic fallback', () {
      expect(AppSpacing.lg, 16);
      expect(AppRadius.medium, BorderRadius.all(Radius.circular(12)));
      expect(AppTypography.fontFamilyFallback, contains('Cairo'));
      expect(AppTypography.build(
        primary: AppColors.primaryText,
        secondary: AppColors.secondaryText,
        muted: AppColors.mutedText,
      ).bodyLarge?.fontWeight, FontWeight.w400);
    });

    test('legacy colour aliases resolve to the new tokens', () {
      expect(legacy.colorPrimary, AppColors.primaryGold);
      expect(legacy.appBgColor, AppColors.deepBlack);
      expect(legacy.titleTextColor, AppColors.primaryText);
      expect(legacy.failureBG, AppColors.error);
    });
  });

  group('AppTheme', () {
    test('dark is Material 3 with gold primary and black canvas', () {
      final ThemeData theme = AppTheme.dark;
      expect(theme.useMaterial3, isTrue);
      expect(theme.colorScheme.primary, AppColors.primaryGold);
      expect(theme.scaffoldBackgroundColor, AppColors.deepBlack);
      expect(theme.appBarTheme.elevation, 0);
      expect(theme.cardTheme.elevation, 0);
      expect(theme.bottomNavigationBarTheme.selectedItemColor,
          AppColors.primaryGold);
      expect(
        theme.elevatedButtonTheme.style?.backgroundColor
            ?.resolve(<WidgetState>{}),
        AppColors.primaryGold,
      );
    });

    test('light theme exists architecturally without gold-on-gold text', () {
      final ThemeData theme = AppTheme.light;
      expect(theme.colorScheme.brightness, Brightness.light);
      expect(theme.colorScheme.surface, isNot(AppColors.deepBlack));
      expect(theme.textTheme.bodyLarge?.color, isNotNull);
    });
  });

  group('Cinematic components', () {
    testWidgets('primary button uses dark text on gold and disables on loading',
        (WidgetTester tester) async {
      await tester.pumpWidget(MaterialApp(
        theme: AppTheme.dark,
        home: const Scaffold(
          body: CinematicPrimaryButton(label: 'PLAY', isLoading: true),
        ),
      ));
      final ElevatedButton button = tester.widget<ElevatedButton>(
        find.byType(ElevatedButton),
      );
      expect(button.onPressed, isNull);
      expect(
        button.style?.foregroundColor?.resolve(<WidgetState>{}),
        AppColors.onGold,
      );
      expect(find.byType(CircularProgressIndicator), findsOneWidget);
    });

    testWidgets('card and empty state use tokens', (WidgetTester tester) async {
      await tester.pumpWidget(MaterialApp(
        theme: AppTheme.dark,
        home: const Scaffold(
          body: CinematicEmptyState(message: 'No films yet'),
        ),
      ));
      expect(find.text('No films yet'), findsOneWidget);
      final Icon icon = tester.widget<Icon>(
        find.byIcon(Icons.movie_outlined),
      );
      expect(icon.color, AppColors.secondaryGold);
    });
  });
}
