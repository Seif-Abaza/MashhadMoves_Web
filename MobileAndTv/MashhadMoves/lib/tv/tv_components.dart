import 'package:flutter/material.dart';

import '../theme/app_colors.dart';
import '../theme/app_gradients.dart';
import '../theme/app_radius.dart';
import '../theme/app_typography.dart';
import '../widget/mynetworkimg.dart';
import 'tv_focus.dart';
import 'tv_media.dart';
import 'tv_tokens.dart';

/// Persistent vertical navigation rail for TV.
class TvNavigationSidebar extends StatelessWidget {
  const TvNavigationSidebar({
    super.key,
    required this.items,
    required this.selectedIndex,
    this.onSelect,
  });

  final List<String> items;
  final int selectedIndex;
  final ValueChanged<int>? onSelect;

  @override
  Widget build(BuildContext context) {
    final double width = TvTokens.px(context, TvTokens.sidebarWidth);
    return Container(
      width: width,
      padding: EdgeInsets.symmetric(
        horizontal: TvTokens.px(context, TvTokens.overscanHorizontal),
        vertical: TvTokens.px(context, TvTokens.overscanVertical),
      ),
      decoration: const BoxDecoration(
        color: AppColors.surfaceBlack,
        border: Border(right: BorderSide(color: AppColors.border)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: <Widget>[
          Text(
            'MASHHAD\nMOVES',
            style: AppTypography.build(
              primary: AppColors.primaryGold,
              secondary: AppColors.champagneGold,
              muted: AppColors.secondaryText,
            ).titleLarge?.copyWith(
                  fontWeight: FontWeight.w800,
                  letterSpacing: 2,
                  height: 1.05,
                ),
          ),
          SizedBox(height: TvTokens.px(context, 56)),
          for (int i = 0; i < items.length; i++)
            Padding(
              padding: EdgeInsets.only(bottom: TvTokens.px(context, 12)),
              child: TvFocusable(
                selected: i == selectedIndex,
                autofocus: i == 0,
                onSelect: () => onSelect?.call(i),
                child: Padding(
                  padding: EdgeInsets.symmetric(
                    horizontal: TvTokens.px(context, 16),
                    vertical: TvTokens.px(context, 12),
                  ),
                  child: Text(
                    items[i],
                    style: TextStyle(
                      color: i == selectedIndex
                          ? AppColors.primaryGold
                          : AppColors.secondaryText,
                      fontSize: TvTokens.px(context, TvTokens.bodySize),
                      fontWeight:
                          i == selectedIndex ? FontWeight.w700 : FontWeight.w500,
                    ),
                  ),
                ),
              ),
            ),
          const Spacer(),
          Text(
            'Use ◀ ▶ ▲ ▼ to browse · OK to select',
            style: TextStyle(
              color: AppColors.mutedText,
              fontSize: TvTokens.px(context, TvTokens.captionSize - 4),
            ),
          ),
        ],
      ),
    );
  }
}

/// Large cinematic hero banner with an image scrim and gold focus ring.
class TvHeroBanner extends StatelessWidget {
  const TvHeroBanner({
    super.key,
    required this.media,
    this.onPlay,
    this.autofocus = false,
  });

  final TvMedia media;
  final VoidCallback? onPlay;
  final bool autofocus;

  @override
  Widget build(BuildContext context) {
    final double height = TvTokens.px(context, TvTokens.heroHeight);
    return SizedBox(
      height: height,
      child: TvFocusable(
        autofocus: autofocus,
        onSelect: onPlay,
        child: ClipRRect(
        borderRadius: AppRadius.large,
        child: Stack(
          fit: StackFit.expand,
          children: <Widget>[
            if (media.imageUrl.isNotEmpty)
              MyNetworkImage(
                imageUrl: media.imageUrl,
                fit: BoxFit.cover,
                width: double.infinity,
                height: height,
              )
            else
              Container(color: AppColors.elevatedSurface),
            const DecoratedBox(
              decoration: BoxDecoration(gradient: AppGradients.imageScrim),
            ),
            Padding(
              padding: EdgeInsets.all(TvTokens.px(context, 56)),
              child: Column(
                mainAxisAlignment: MainAxisAlignment.end,
                crossAxisAlignment: CrossAxisAlignment.start,
                children: <Widget>[
                  Text(
                    media.name,
                    maxLines: 2,
                    overflow: TextOverflow.ellipsis,
                    style: TextStyle(
                      color: AppColors.primaryText,
                      fontSize: TvTokens.px(context, TvTokens.titleSize),
                      fontWeight: FontWeight.w800,
                      height: 1.1,
                    ),
                  ),
                  if (media.description.isNotEmpty) ...<Widget>[
                    SizedBox(height: TvTokens.px(context, 12)),
                    SizedBox(
                      width: TvTokens.px(context, 760),
                      child: Text(
                        media.description,
                        maxLines: 2,
                        overflow: TextOverflow.ellipsis,
                        style: TextStyle(
                          color: AppColors.secondaryText,
                          fontSize: TvTokens.px(context, TvTokens.bodySize),
                        ),
                      ),
                    ),
                  ],
                  SizedBox(height: TvTokens.px(context, 24)),
                  Row(
                    mainAxisSize: MainAxisSize.min,
                    children: <Widget>[
                      Icon(
                        Icons.play_arrow_rounded,
                        color: AppColors.onGold,
                        size: TvTokens.px(context, 32),
                      ),
                      SizedBox(width: TvTokens.px(context, 8)),
                      Text(
                        'PLAY',
                        style: TextStyle(
                          color: AppColors.onGold,
                          fontWeight: FontWeight.w700,
                          fontSize: TvTokens.px(context, TvTokens.bodySize),
                        ),
                      ),
                    ],
                  ),
                ],
              ),
            ),
          ],
        ),
        ),
      ),
    );
  }
}

/// Focusable film poster/card for horizontal carousels.
class TvPosterCard extends StatelessWidget {
  const TvPosterCard({
    super.key,
    required this.media,
    required this.onSelect,
    this.selected = false,
    this.autofocus = false,
  });

  final TvMedia media;
  final VoidCallback onSelect;
  final bool selected;
  final bool autofocus;

  @override
  Widget build(BuildContext context) {
    final double width = TvTokens.px(context, TvTokens.cardWidth);
    return TvFocusable(
      autofocus: autofocus,
      selected: selected,
      onSelect: onSelect,
      child: SizedBox(
        width: width,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: <Widget>[
            ClipRRect(
              borderRadius: AppRadius.medium,
              child: SizedBox(
                height: TvTokens.px(context, TvTokens.posterHeight),
                width: width,
                child: media.imageUrl.isNotEmpty
                    ? MyNetworkImage(
                        imageUrl: media.imageUrl,
                        fit: BoxFit.cover,
                        width: width,
                        height: TvTokens.px(context, TvTokens.posterHeight),
                      )
                    : Container(color: AppColors.elevatedSurface),
              ),
            ),
            SizedBox(height: TvTokens.px(context, 12)),
            Text(
              media.name,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: TextStyle(
                color: AppColors.primaryText,
                fontSize: TvTokens.px(context, TvTokens.subtitleSize - 6),
                fontWeight: FontWeight.w600,
              ),
            ),
            if (media.isPremium || media.isRent)
              Text(
                media.isPremium ? 'PREMIUM' : 'RENT',
                style: TextStyle(
                  color: AppColors.primaryGold,
                  fontSize: TvTokens.px(context, TvTokens.captionSize - 2),
                  fontWeight: FontWeight.w700,
                ),
              ),
          ],
        ),
      ),
    );
  }
}

/// Horizontally scrolling, remote-friendly content row.
class TvCarousel extends StatelessWidget {
  const TvCarousel({
    super.key,
    required this.title,
    required this.items,
    required this.onItemSelected,
    this.autofocusFirst = false,
  });

  final String title;
  final List<TvMedia> items;
  final ValueChanged<TvMedia> onItemSelected;
  final bool autofocusFirst;

  @override
  Widget build(BuildContext context) {
    if (items.isEmpty) return const SizedBox.shrink();
    return Padding(
      padding: EdgeInsets.symmetric(vertical: TvTokens.px(context, 16)),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          Padding(
            padding: EdgeInsets.symmetric(
              horizontal: TvTokens.px(context, TvTokens.overscanHorizontal),
            ),
            child: Row(
              children: <Widget>[
                Container(
                  width: 4,
                  height: TvTokens.px(context, 28),
                  color: AppColors.primaryGold,
                ),
                SizedBox(width: TvTokens.px(context, 12)),
                Text(
                  title,
                  style: TextStyle(
                    color: AppColors.primaryText,
                    fontSize: TvTokens.px(context, TvTokens.subtitleSize),
                    fontWeight: FontWeight.w700,
                  ),
                ),
              ],
            ),
          ),
          SizedBox(height: TvTokens.px(context, 16)),
          SizedBox(
            height: TvTokens.px(context, TvTokens.carouselHeight),
            child: ListView.separated(
              scrollDirection: Axis.horizontal,
              padding: EdgeInsets.symmetric(
                horizontal: TvTokens.px(context, TvTokens.overscanHorizontal),
              ),
              itemCount: items.length,
              separatorBuilder: (_, _) =>
                  SizedBox(width: TvTokens.px(context, 20)),
              itemBuilder: (BuildContext context, int index) => TvPosterCard(
                media: items[index],
                onSelect: () => onItemSelected(items[index]),
              ),
            ),
          ),
        ],
      ),
    );
  }
}
