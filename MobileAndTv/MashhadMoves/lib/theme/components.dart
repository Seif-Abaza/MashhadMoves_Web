import 'package:flutter/material.dart';

import 'app_colors.dart';
import 'app_radius.dart';
import 'app_spacing.dart';
import 'app_typography.dart';

/// Gold primary action. Text/icon are always dark for WCAG AA contrast.
class CinematicPrimaryButton extends StatelessWidget {
  const CinematicPrimaryButton({
    super.key,
    required this.label,
    this.icon,
    this.onPressed,
    this.isLoading = false,
    this.expanded = true,
  });

  final String label;
  final IconData? icon;
  final VoidCallback? onPressed;
  final bool isLoading;
  final bool expanded;

  @override
  Widget build(BuildContext context) {
    final Widget child = isLoading
        ? const SizedBox(
            height: 20,
            width: 20,
            child: CircularProgressIndicator(strokeWidth: 2),
          )
        : Row(
            mainAxisSize: expanded ? MainAxisSize.max : MainAxisSize.min,
            mainAxisAlignment: MainAxisAlignment.center,
            children: <Widget>[
              if (icon != null) ...<Widget>[
                Icon(icon, size: 18),
                const SizedBox(width: AppSpacing.sm),
              ],
              Text(label, style: AppTypography.build(
                primary: AppColors.onGold,
                secondary: AppColors.onGold,
                muted: AppColors.onGold,
              ).labelLarge),
            ],
          );

    final ButtonStyle style = ElevatedButton.styleFrom(
      backgroundColor: AppColors.primaryGold,
      foregroundColor: AppColors.onGold,
      disabledBackgroundColor: AppColors.border,
      disabledForegroundColor: AppColors.mutedText,
      minimumSize: Size(expanded ? double.infinity : 0, 48),
      shape: RoundedRectangleBorder(borderRadius: AppRadius.medium),
      elevation: 0,
    );

    return expanded
        ? SizedBox(width: double.infinity, child: ElevatedButton(
            onPressed: isLoading ? null : onPressed,
            style: style,
            child: child,
          ))
        : ElevatedButton(
            onPressed: isLoading ? null : onPressed,
            style: style,
            child: child,
          );
  }
}

/// Dark surface, gold outline/text action for secondary operations.
class CinematicSecondaryButton extends StatelessWidget {
  const CinematicSecondaryButton({
    super.key,
    required this.label,
    this.icon,
    this.onPressed,
    this.expanded = true,
  });

  final String label;
  final IconData? icon;
  final VoidCallback? onPressed;
  final bool expanded;

  @override
  Widget build(BuildContext context) {
    final Widget child = Row(
      mainAxisSize: expanded ? MainAxisSize.max : MainAxisSize.min,
      mainAxisAlignment: MainAxisAlignment.center,
      children: <Widget>[
        if (icon != null) ...<Widget>[
          Icon(icon, size: 18),
          const SizedBox(width: AppSpacing.sm),
        ],
        Text(label),
      ],
    );
    final ButtonStyle style = OutlinedButton.styleFrom(
      foregroundColor: AppColors.primaryGold,
      disabledForegroundColor: AppColors.mutedText,
      side: const BorderSide(color: AppColors.secondaryGold),
      minimumSize: Size(expanded ? double.infinity : 0, 48),
      shape: RoundedRectangleBorder(borderRadius: AppRadius.medium),
    );
    return expanded
        ? SizedBox(width: double.infinity, child: OutlinedButton(
            onPressed: onPressed,
            style: style,
            child: child,
          ))
        : OutlinedButton(onPressed: onPressed, style: style, child: child);
  }
}

/// Elevated dark card with a subtle border — artwork stays the focus.
class CinematicCard extends StatelessWidget {
  const CinematicCard({
    super.key,
    required this.child,
    this.onTap,
    this.padding = AppSpacing.md,
  });

  final Widget child;
  final VoidCallback? onTap;
  final double padding;

  @override
  Widget build(BuildContext context) {
    final Widget content = Container(
      padding: EdgeInsets.all(padding),
      decoration: BoxDecoration(
        color: AppColors.elevatedSurface,
        borderRadius: AppRadius.medium,
        border: Border.all(color: AppColors.border),
      ),
      child: child,
    );
    if (onTap == null) return content;
    return Material(
      color: AppColors.transparent,
      borderRadius: AppRadius.medium,
      child: InkWell(
        onTap: onTap,
        borderRadius: AppRadius.medium,
        child: content,
      ),
    );
  }
}

/// Reserved gold separator for sections and brand moments.
class CinematicDivider extends StatelessWidget {
  const CinematicDivider({super.key, this.indent = 0, this.endIndent = 0});

  final double indent;
  final double endIndent;

  @override
  Widget build(BuildContext context) {
    return Divider(
      color: AppColors.secondaryGold.withValues(alpha: 0.55),
      height: 1,
      thickness: 1,
      indent: indent,
      endIndent: endIndent,
    );
  }
}

/// Consistent empty state for lists and search results.
class CinematicEmptyState extends StatelessWidget {
  const CinematicEmptyState({
    super.key,
    required this.message,
    this.icon = Icons.movie_outlined,
    this.actionLabel,
    this.onAction,
  });

  final String message;
  final IconData icon;
  final String? actionLabel;
  final VoidCallback? onAction;

  @override
  Widget build(BuildContext context) {
    return Center(
      child: Padding(
        padding: const EdgeInsets.all(AppSpacing.xl),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: <Widget>[
            Icon(icon, size: 48, color: AppColors.secondaryGold),
            const SizedBox(height: AppSpacing.lg),
            Text(
              message,
              textAlign: TextAlign.center,
              style: AppTypography.build(
                primary: AppColors.primaryText,
                secondary: AppColors.secondaryText,
                muted: AppColors.mutedText,
              ).bodyMedium,
            ),
            if (actionLabel != null && onAction != null) ...<Widget>[
              const SizedBox(height: AppSpacing.lg),
              CinematicSecondaryButton(
                label: actionLabel!,
                onPressed: onAction,
                expanded: false,
              ),
            ],
          ],
        ),
      ),
    );
  }
}
