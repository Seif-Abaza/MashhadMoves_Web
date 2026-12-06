import 'package:flutter/material.dart';
import 'package:flutter_locales/flutter_locales.dart';

import '../theme/app_colors.dart';
import 'tv_focus.dart';
import 'tv_tokens.dart';

/// TV profile selection grid using shared gold focus states.
class TvProfilePicker extends StatelessWidget {
  const TvProfilePicker({
    super.key,
    required this.profiles,
    this.selectedIndex = -1,
    this.onSelected,
  });

  final List<String> profiles;
  final int selectedIndex;
  final ValueChanged<int>? onSelected;

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: AppColors.deepBlack,
      body: TvRemoteShortcuts(
        onBack: () => Navigator.of(context).maybePop(),
        child: SafeArea(
          child: Padding(
            padding: EdgeInsets.all(TvTokens.px(context, TvTokens.overscanHorizontal)),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: <Widget>[
                LocaleText(
                  'who_is_watching',
                  style: TextStyle(
                    color: AppColors.primaryText,
                    fontSize: TvTokens.px(context, TvTokens.titleSize),
                    fontWeight: FontWeight.w700,
                  ),
                ),
                SizedBox(height: TvTokens.px(context, 48)),
                Expanded(
                  child: GridView.builder(
                    gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(
                      crossAxisCount: 4,
                      crossAxisSpacing: 24,
                      mainAxisSpacing: 24,
                      childAspectRatio: 1,
                    ),
                    itemCount: profiles.length,
                    itemBuilder: (BuildContext context, int index) => TvFocusable(
                      autofocus: index == 0,
                      selected: index == selectedIndex,
                      onSelect: () => onSelected?.call(index),
                      child: Column(
                        mainAxisAlignment: MainAxisAlignment.center,
                        children: <Widget>[
                          CircleAvatar(
                            radius: TvTokens.px(context, 72),
                            backgroundColor: AppColors.elevatedSurface,
                            child: Icon(
                              Icons.person,
                              size: TvTokens.px(context, 68),
                              color: index == selectedIndex
                                  ? AppColors.primaryGold
                                  : AppColors.secondaryText,
                            ),
                          ),
                          SizedBox(height: TvTokens.px(context, 16)),
                          Text(
                            profiles[index],
                            style: TextStyle(
                              color: index == selectedIndex
                                  ? AppColors.primaryGold
                                  : AppColors.primaryText,
                              fontSize: TvTokens.px(context, TvTokens.bodySize),
                              fontWeight: FontWeight.w600,
                            ),
                          ),
                        ],
                      ),
                    ),
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}
