import 'package:flutter/material.dart';

import 'app_colors.dart';

/// Restrained shadows — depth, not decoration. Prefer borders over shadows.
abstract final class AppShadows {
  static const List<Shadow> textGlow = <Shadow>[
    Shadow(color: AppColors.deepBlack, offset: Offset(0, 1), blurRadius: 4),
  ];

  static const List<BoxShadow> subtle = <BoxShadow>[
    BoxShadow(
      color: Color(0x66000000),
      offset: Offset(0, 2),
      blurRadius: 8,
    ),
  ];

  static const List<BoxShadow> raised = <BoxShadow>[
    BoxShadow(
      color: Color(0x80000000),
      offset: Offset(0, 6),
      blurRadius: 18,
    ),
  ];
}
