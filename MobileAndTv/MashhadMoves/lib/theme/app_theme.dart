import 'package:flutter/material.dart';

import 'app_colors.dart';
import 'app_radius.dart';
import 'app_spacing.dart';
import 'app_typography.dart';

/// Material 3 theme factory for Mashhad Moves.
/// Dark is the primary brand experience; light is provided architecturally.
abstract final class AppTheme {
  static ThemeData get dark => _build(
        brightness: Brightness.dark,
        colorScheme: const ColorScheme.dark(
          primary: AppColors.primaryGold,
          onPrimary: AppColors.onGold,
          primaryContainer: AppColors.secondaryGold,
          onPrimaryContainer: AppColors.onGold,
          secondary: AppColors.champagneGold,
          onSecondary: AppColors.onGold,
          tertiary: AppColors.info,
          surface: AppColors.surfaceBlack,
          onSurface: AppColors.primaryText,
          onSurfaceVariant: AppColors.secondaryText,
          outline: AppColors.border,
          outlineVariant: AppColors.elevatedSurface,
          error: AppColors.error,
          onError: AppColors.primaryText,
          surfaceTint: AppColors.transparent,
        ),
        scaffold: AppColors.deepBlack,
        card: AppColors.elevatedSurface,
        textPrimary: AppColors.primaryText,
        textSecondary: AppColors.secondaryText,
        textMuted: AppColors.mutedText,
      );

  static ThemeData get light => _build(
        brightness: Brightness.light,
        colorScheme: const ColorScheme.light(
          primary: AppColors.secondaryGold,
          onPrimary: AppColors.onGold,
          primaryContainer: AppColors.champagneGold,
          onPrimaryContainer: AppColors.onGold,
          secondary: AppColors.secondaryGold,
          onSecondary: AppColors.onGold,
          tertiary: AppColors.info,
          surface: Color(0xFFF7F4EC),
          onSurface: Color(0xFF1A1815),
          onSurfaceVariant: Color(0xFF4A463E),
          outline: Color(0xFFCFC9BB),
          outlineVariant: Color(0xFFE7E2D6),
          error: AppColors.error,
          onError: Colors.white,
          surfaceTint: AppColors.transparent,
        ),
        scaffold: const Color(0xFFF7F4EC),
        card: Colors.white,
        textPrimary: const Color(0xFF1A1815),
        textSecondary: const Color(0xFF4A463E),
        textMuted: const Color(0xFF6E6A61),
      );

  static ThemeData _build({
    required Brightness brightness,
    required ColorScheme colorScheme,
    required Color scaffold,
    required Color card,
    required Color textPrimary,
    required Color textSecondary,
    required Color textMuted,
  }) {
    final bool isDark = brightness == Brightness.dark;
    final BorderSide outline = BorderSide(color: colorScheme.outline);
    final BorderSide focus = BorderSide(color: colorScheme.primary, width: 1.5);
    return ThemeData(
      useMaterial3: true,
      brightness: brightness,
      colorScheme: colorScheme,
      scaffoldBackgroundColor: scaffold,
      canvasColor: scaffold,
      textTheme: AppTypography.build(
        primary: textPrimary,
        secondary: textSecondary,
        muted: textMuted,
      ),
      visualDensity: VisualDensity.standard,
      splashFactory: InkSparkle.splashFactory,
      appBarTheme: AppBarTheme(
        backgroundColor: scaffold,
        foregroundColor: textPrimary,
        surfaceTintColor: AppColors.transparent,
        elevation: 0,
        scrolledUnderElevation: 0,
        centerTitle: true,
        iconTheme: IconThemeData(color: colorScheme.primary),
        titleTextStyle: AppTypography.build(
          primary: textPrimary,
          secondary: textSecondary,
          muted: textMuted,
        ).titleLarge,
      ),
      bottomNavigationBarTheme: BottomNavigationBarThemeData(
        backgroundColor: colorScheme.surface,
        selectedItemColor: colorScheme.primary,
        unselectedItemColor: textMuted,
        showSelectedLabels: true,
        showUnselectedLabels: true,
        selectedLabelStyle: AppTypography.build(
          primary: colorScheme.primary,
          secondary: textSecondary,
          muted: textMuted,
        ).labelSmall,
        unselectedLabelStyle: AppTypography.build(
          primary: textMuted,
          secondary: textMuted,
          muted: textMuted,
        ).labelSmall,
        type: BottomNavigationBarType.fixed,
        elevation: 0,
      ),
      navigationBarTheme: NavigationBarThemeData(
        backgroundColor: colorScheme.surface,
        indicatorColor: isDark ? AppColors.goldScrim : AppColors.champagneGold,
        iconTheme: WidgetStateProperty.resolveWith<IconThemeData>((states) {
          if (states.contains(WidgetState.disabled)) {
            return IconThemeData(color: textMuted.withValues(alpha: 0.4));
          }
          if (states.contains(WidgetState.selected)) {
            return IconThemeData(color: colorScheme.primary);
          }
          return IconThemeData(color: textMuted);
        }),
        labelTextStyle: WidgetStateProperty.resolveWith<TextStyle>((states) {
          if (states.contains(WidgetState.selected)) {
            return TextStyle(color: colorScheme.primary, fontSize: 12);
          }
          return TextStyle(color: textMuted, fontSize: 12);
        }),
        surfaceTintColor: AppColors.transparent,
        elevation: 0,
      ),
      elevatedButtonTheme: ElevatedButtonThemeData(
        style: ButtonStyle(
          backgroundColor: WidgetStateProperty.resolveWith<Color>((states) {
            if (states.contains(WidgetState.disabled)) return colorScheme.outline;
            return colorScheme.primary;
          }),
          foregroundColor: WidgetStateProperty.resolveWith<Color>((states) {
            if (states.contains(WidgetState.disabled)) return textMuted;
            return colorScheme.onPrimary;
          }),
          minimumSize: WidgetStateProperty.all(
            const Size(double.infinity, 48),
          ),
          padding: WidgetStateProperty.all(
            const EdgeInsets.symmetric(horizontal: AppSpacing.lg),
          ),
          shape: WidgetStateProperty.all(
            RoundedRectangleBorder(borderRadius: AppRadius.medium),
          ),
          elevation: WidgetStateProperty.all(0),
          shadowColor: WidgetStateProperty.all(AppColors.transparent),
          overlayColor: WidgetStateProperty.all(AppColors.goldScrim),
        ),
      ),
      filledButtonTheme: FilledButtonThemeData(
        style: ElevatedButton.styleFrom(
          backgroundColor: colorScheme.primary,
          foregroundColor: colorScheme.onPrimary,
          minimumSize: const Size(double.infinity, 48),
          shape: RoundedRectangleBorder(borderRadius: AppRadius.medium),
          elevation: 0,
        ),
      ),
      outlinedButtonTheme: OutlinedButtonThemeData(
        style: OutlinedButton.styleFrom(
          foregroundColor: colorScheme.primary,
          side: focus,
          minimumSize: const Size(double.infinity, 48),
          shape: RoundedRectangleBorder(borderRadius: AppRadius.medium),
          disabledForegroundColor: textMuted,
        ),
      ),
      textButtonTheme: TextButtonThemeData(
        style: TextButton.styleFrom(
          foregroundColor: colorScheme.primary,
          disabledForegroundColor: textMuted,
          shape: RoundedRectangleBorder(borderRadius: AppRadius.small),
        ),
      ),
      inputDecorationTheme: InputDecorationTheme(
        filled: true,
        fillColor: colorScheme.surface,
        hintStyle: TextStyle(color: textMuted, fontSize: 14),
        labelStyle: TextStyle(color: textSecondary, fontSize: 14),
        floatingLabelStyle: TextStyle(color: colorScheme.primary, fontSize: 12),
        prefixIconColor: colorScheme.primary,
        suffixIconColor: textSecondary,
        contentPadding: const EdgeInsets.symmetric(
          horizontal: AppSpacing.md,
          vertical: AppSpacing.md,
        ),
        border: OutlineInputBorder(borderRadius: AppRadius.medium, borderSide: outline),
        enabledBorder: OutlineInputBorder(borderRadius: AppRadius.medium, borderSide: outline),
        focusedBorder: OutlineInputBorder(borderRadius: AppRadius.medium, borderSide: focus),
        errorBorder: OutlineInputBorder(
          borderRadius: AppRadius.medium,
          borderSide: BorderSide(color: colorScheme.error),
        ),
        focusedErrorBorder: OutlineInputBorder(
          borderRadius: AppRadius.medium,
          borderSide: BorderSide(color: colorScheme.error, width: 1.5),
        ),
      ),
      cardTheme: CardThemeData(
        color: card,
        surfaceTintColor: AppColors.transparent,
        elevation: 0,
        margin: const EdgeInsets.all(AppSpacing.sm),
        shape: RoundedRectangleBorder(
          borderRadius: AppRadius.medium,
          side: outline,
        ),
      ),
      dialogTheme: DialogThemeData(
        backgroundColor: card,
        surfaceTintColor: AppColors.transparent,
        elevation: 0,
        shape: RoundedRectangleBorder(borderRadius: AppRadius.large),
        titleTextStyle: AppTypography.build(
          primary: textPrimary,
          secondary: textSecondary,
          muted: textMuted,
        ).titleLarge,
        contentTextStyle: AppTypography.build(
          primary: textPrimary,
          secondary: textSecondary,
          muted: textMuted,
        ).bodyMedium,
      ),
      bottomSheetTheme: BottomSheetThemeData(
        backgroundColor: card,
        surfaceTintColor: AppColors.transparent,
        modalBackgroundColor: card,
        elevation: 0,
        shape: const RoundedRectangleBorder(
          borderRadius: BorderRadius.vertical(top: Radius.circular(AppRadius.lg)),
        ),
      ),
      tabBarTheme: TabBarThemeData(
        labelColor: colorScheme.primary,
        unselectedLabelColor: textMuted,
        indicatorColor: colorScheme.primary,
        indicatorSize: TabBarIndicatorSize.label,
        dividerColor: colorScheme.outline,
        labelStyle: const TextStyle(fontWeight: FontWeight.w600, fontSize: 14),
        unselectedLabelStyle: const TextStyle(fontSize: 14),
      ),
      chipTheme: ChipThemeData(
        backgroundColor: card,
        selectedColor: isDark ? AppColors.goldScrim : AppColors.champagneGold,
        disabledColor: colorScheme.surface.withValues(alpha: 0.5),
        labelStyle: TextStyle(color: textSecondary, fontSize: 12),
        secondaryLabelStyle: TextStyle(color: colorScheme.onPrimary, fontSize: 12),
        checkmarkColor: colorScheme.primary,
        side: outline,
        shape: RoundedRectangleBorder(borderRadius: AppRadius.pillRadius),
        padding: const EdgeInsets.symmetric(horizontal: AppSpacing.sm),
      ),
      progressIndicatorTheme: ProgressIndicatorThemeData(
        color: colorScheme.primary,
        linearTrackColor: colorScheme.surface,
        circularTrackColor: colorScheme.surface,
        linearMinHeight: 3,
      ),
      dividerTheme: DividerThemeData(
        color: colorScheme.outline,
        thickness: 1,
        space: 1,
      ),
      iconTheme: IconThemeData(color: textPrimary, size: 24),
      listTileTheme: ListTileThemeData(
        iconColor: colorScheme.primary,
        textColor: textPrimary,
        titleTextStyle: AppTypography.build(
          primary: textPrimary,
          secondary: textSecondary,
          muted: textMuted,
        ).bodyLarge,
        subtitleTextStyle: AppTypography.build(
          primary: textPrimary,
          secondary: textSecondary,
          muted: textMuted,
        ).bodySmall,
        shape: RoundedRectangleBorder(borderRadius: AppRadius.medium),
      ),
      sliderTheme: SliderThemeData(
        activeTrackColor: colorScheme.primary,
        inactiveTrackColor: colorScheme.outline,
        thumbColor: colorScheme.primary,
        overlayColor: AppColors.goldScrim,
        valueIndicatorColor: colorScheme.primary,
        valueIndicatorTextStyle: TextStyle(color: colorScheme.onPrimary),
      ),
      switchTheme: SwitchThemeData(
        thumbColor: WidgetStateProperty.resolveWith<Color?>((states) {
          if (states.contains(WidgetState.disabled)) return textMuted;
          if (states.contains(WidgetState.selected)) return colorScheme.onPrimary;
          return textSecondary;
        }),
        trackColor: WidgetStateProperty.resolveWith<Color?>((states) {
          if (states.contains(WidgetState.selected)) return colorScheme.primary;
          return colorScheme.outline;
        }),
      ),
      checkboxTheme: CheckboxThemeData(
        fillColor: WidgetStateProperty.resolveWith<Color?>((states) {
          if (states.contains(WidgetState.selected)) return colorScheme.primary;
          return colorScheme.outline;
        }),
        checkColor: WidgetStateProperty.all(colorScheme.onPrimary),
        shape: RoundedRectangleBorder(borderRadius: AppRadius.small),
        side: outline,
      ),
      radioTheme: RadioThemeData(
        fillColor: WidgetStateProperty.resolveWith<Color?>((states) {
          if (states.contains(WidgetState.selected)) return colorScheme.primary;
          return colorScheme.outline;
        }),
        overlayColor: WidgetStateProperty.all(AppColors.goldScrim),
      ),
      snackBarTheme: SnackBarThemeData(
        backgroundColor: card,
        contentTextStyle: TextStyle(color: textPrimary, fontSize: 14),
        behavior: SnackBarBehavior.floating,
        shape: RoundedRectangleBorder(borderRadius: AppRadius.medium),
        actionTextColor: colorScheme.primary,
      ),
      tooltipTheme: TooltipThemeData(
        decoration: BoxDecoration(
          color: card,
          borderRadius: AppRadius.small,
          border: Border.fromBorderSide(outline),
        ),
        textStyle: TextStyle(color: textPrimary, fontSize: 12),
      ),
      scrollbarTheme: ScrollbarThemeData(
        thumbColor: WidgetStateProperty.all(colorScheme.primary),
        trackColor: WidgetStateProperty.all(
          colorScheme.surface.withValues(alpha: 0.6),
        ),
        radius: const Radius.circular(AppRadius.sm),
      ),
    );
  }
}
