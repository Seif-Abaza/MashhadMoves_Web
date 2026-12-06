import 'package:flutter/material.dart';
import 'package:flutter_locales/flutter_locales.dart';

import '../theme/app_colors.dart';
import '../theme/app_gradients.dart';
import '../theme/app_radius.dart';
import '../widget/mynetworkimg.dart';
import 'tv_focus.dart';
import 'tv_media.dart';
import 'tv_tokens.dart';

/// Dedicated TV content details screen — 16:9 immersive layout.
class TvDetailsScreen extends StatelessWidget {
  const TvDetailsScreen({
    super.key,
    required this.media,
    required this.onPlay,
  });

  final TvMedia media;
  final VoidCallback onPlay;

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: AppColors.deepBlack,
      body: TvRemoteShortcuts(
        onBack: () => Navigator.of(context).maybePop(),
        child: Stack(
          fit: StackFit.expand,
          children: <Widget>[
            if (media.imageUrl.isNotEmpty)
              MyNetworkImage(
                imageUrl: media.imageUrl,
                fit: BoxFit.cover,
                width: double.infinity,
                height: double.infinity,
              )
            else
              Container(color: AppColors.elevatedSurface),
            const DecoratedBox(
              decoration: BoxDecoration(gradient: AppGradients.imageScrim),
            ),
            SafeArea(
              child: Padding(
                padding: EdgeInsets.all(
                  TvTokens.px(context, TvTokens.overscanHorizontal),
                ),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: <Widget>[
                    TvFocusable(
                      autofocus: true,
                      onSelect: () => Navigator.of(context).maybePop(),
                      child: Row(
                        mainAxisSize: MainAxisSize.min,
                        children: <Widget>[
                          Icon(Icons.arrow_back,
                              color: AppColors.primaryGold,
                              size: TvTokens.px(context, 32)),
                          SizedBox(width: TvTokens.px(context, 8)),
                          LocaleText(
                            'back',
                            style: TextStyle(
                              color: AppColors.primaryGold,
                              fontSize: TvTokens.px(context, TvTokens.bodySize),
                            ),
                          ),
                        ],
                      ),
                    ),
                    const Spacer(),
                    SizedBox(
                      width: TvTokens.px(context, 900),
                      child: Text(
                        media.name,
                        maxLines: 2,
                        overflow: TextOverflow.ellipsis,
                        style: TextStyle(
                          color: AppColors.primaryText,
                          fontSize: TvTokens.px(context, TvTokens.titleSize + 8),
                          fontWeight: FontWeight.w800,
                          height: 1.05,
                        ),
                      ),
                    ),
                    SizedBox(height: TvTokens.px(context, 16)),
                    Row(
                      children: <Widget>[
                        if (media.isPremium)
                          _chip(context, Locales.string(context, 'premium_access')),
                        if (media.isRent)
                          _chip(context, Locales.string(context, 'rent')),
                        if (media.isHls) _chip(context, 'HLS'),
                      ],
                    ),
                    if (media.description.isNotEmpty) ...<Widget>[
                      SizedBox(height: TvTokens.px(context, 16)),
                      SizedBox(
                        width: TvTokens.px(context, 820),
                        child: Text(
                          media.description,
                          maxLines: 3,
                          overflow: TextOverflow.ellipsis,
                          style: TextStyle(
                            color: AppColors.secondaryText,
                            fontSize: TvTokens.px(context, TvTokens.bodySize),
                            height: 1.4,
                          ),
                        ),
                      ),
                    ],
                    SizedBox(height: TvTokens.px(context, 32)),
                    TvFocusable(
                      onSelect: onPlay,
                      child: Container(
                        padding: EdgeInsets.symmetric(
                          horizontal: TvTokens.px(context, 40),
                          vertical: TvTokens.px(context, 18),
                        ),
                        decoration: BoxDecoration(
                          color: AppColors.primaryGold,
                          borderRadius: AppRadius.medium,
                        ),
                        child: Row(
                          mainAxisSize: MainAxisSize.min,
                          children: <Widget>[
                            Icon(Icons.play_arrow,
                                color: AppColors.onGold,
                                size: TvTokens.px(context, 34)),
                            SizedBox(width: TvTokens.px(context, 8)),
                            LocaleText(
                              'play',
                              style: TextStyle(
                                color: AppColors.onGold,
                                fontSize: TvTokens.px(context, TvTokens.bodySize),
                                fontWeight: FontWeight.w800,
                              ),
                            ),
                          ],
                        ),
                      ),
                    ),
                    SizedBox(height: TvTokens.px(context, 32)),
                  ],
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _chip(BuildContext context, String label) => Container(
        margin: EdgeInsets.only(right: TvTokens.px(context, 12)),
        padding: EdgeInsets.symmetric(
          horizontal: TvTokens.px(context, 16),
          vertical: TvTokens.px(context, 6),
        ),
        decoration: BoxDecoration(
          border: Border.all(color: AppColors.secondaryGold),
          borderRadius: AppRadius.pillRadius,
        ),
        child: Text(
          label,
          style: TextStyle(
            color: AppColors.primaryGold,
            fontSize: TvTokens.px(context, TvTokens.captionSize),
            fontWeight: FontWeight.w700,
          ),
        ),
      );
}
