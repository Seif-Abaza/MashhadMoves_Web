import 'package:flutter/material.dart';

import '../theme/app_colors.dart';

/// Legacy colour names kept as aliases so every existing widget inherits the
/// cinematic design system without duplicated palette definitions.
/// New code must use [AppColors] tokens directly.
const colorPrimary = AppColors.primaryGold;
const colorPrimaryDark = AppColors.secondaryGold;
const colorAccent = AppColors.champagneGold;

const appBgColor = AppColors.deepBlack;
const secondaryBgColor = AppColors.elevatedSurface;
const authPanelBgColor = AppColors.surfaceBlack;
const complimentryColor = AppColors.secondaryGold;
const titleTextColor = AppColors.primaryText;
const descTextColor = AppColors.secondaryText;
const defaultIconColor = AppColors.mutedText;

const edtShadowColor = AppColors.border;
const secProgressColor = Color(0x80B8B5AE);

const transparent = AppColors.transparent;
const white = AppColors.primaryText;
const black = AppColors.deepBlack;
const lightBlack = AppColors.surfaceBlack;
const gray = AppColors.mutedText;
const grayDark = AppColors.elevatedSurface;
const shimmerColor = AppColors.elevatedSurface;
const shimmerItemColor = AppColors.surfaceBlack;

const successBG = AppColors.success;
const warningBG = AppColors.warning;
const infoBG = AppColors.info;
const failureBG = AppColors.error;
const redColor = AppColors.error;
const greenColor = AppColors.success;
