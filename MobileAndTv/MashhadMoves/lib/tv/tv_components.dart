import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_locales/flutter_locales.dart';
import 'package:flutter/services.dart';

import '../theme/app_branding.dart';
import '../theme/app_colors.dart';
import '../theme/app_gradients.dart';
import '../theme/app_radius.dart';
import '../widget/movie_card.dart';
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
    this.showLogo = true,
  });

  final List<String> items;
  final int selectedIndex;
  final ValueChanged<int>? onSelect;
  final bool showLogo;

  static const List<IconData> _icons = <IconData>[
    Icons.home_rounded,
    Icons.movie_rounded,
    Icons.tv_rounded,
    Icons.auto_awesome_rounded,
    Icons.favorite_rounded,
    Icons.schedule_rounded,
    Icons.settings_rounded,
  ];

  @override
  Widget build(BuildContext context) {
    final double width = TvTokens.px(context, TvTokens.sidebarWidth);
    return Container(
      width: width,
      decoration: const BoxDecoration(
        color: AppColors.surfaceBlack,
        border: Border(right: BorderSide(color: AppColors.border)),
      ),
      child: SafeArea(
        right: false,
        child: SingleChildScrollView(
          padding: EdgeInsets.symmetric(
            horizontal: TvTokens.px(context, 24),
            vertical: TvTokens.px(context, 24),
          ),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: <Widget>[
              if (showLogo) ...<Widget>[
                ClipRRect(
                  borderRadius: AppRadius.small,
                  child: SizedBox(
                    height: TvTokens.px(context, 132),
                    child: Image.asset(
                      AppBranding.logo,
                      fit: BoxFit.cover,
                      alignment: Alignment.topCenter,
                    ),
                  ),
                ),
                SizedBox(height: TvTokens.px(context, 8)),
                Text(
                  AppBranding.nameUpper,
                  textAlign: TextAlign.center,
                  style: TextStyle(
                    color: AppColors.primaryGold,
                    fontSize: TvTokens.px(context, 15),
                    fontWeight: FontWeight.w700,
                    letterSpacing: 2,
                  ),
                ),
                SizedBox(height: TvTokens.px(context, 36)),
              ],
              for (int i = 0; i < items.length; i++)
                Padding(
                  padding: EdgeInsets.only(
                    bottom: TvTokens.px(context, 8),
                  ),
                  child: TvFocusable(
                    selected: i == selectedIndex,
                    autofocus: i == 0,
                    focusScale: 1.0,
                    onSelect: () => onSelect?.call(i),
                    child: Container(
                      padding: EdgeInsets.symmetric(
                        horizontal: TvTokens.px(context, 10),
                        vertical: TvTokens.px(context, 10),
                      ),
                      decoration: BoxDecoration(
                        color: i == selectedIndex
                            ? AppColors.primaryGold.withValues(alpha: 0.10)
                            : AppColors.transparent,
                        borderRadius: AppRadius.small,
                      ),
                      child: Row(
                        children: <Widget>[
                          Container(
                            width: TvTokens.px(context, 3),
                            height: TvTokens.px(context, 28),
                            decoration: BoxDecoration(
                              color: i == selectedIndex
                                  ? AppColors.primaryGold
                                  : AppColors.transparent,
                              borderRadius: BorderRadius.circular(2),
                            ),
                          ),
                          SizedBox(width: TvTokens.px(context, 10)),
                          Icon(
                            _icons[i % _icons.length],
                            size: TvTokens.px(context, 22),
                            color: i == selectedIndex
                                ? AppColors.primaryGold
                                : AppColors.mutedText,
                          ),
                          SizedBox(width: TvTokens.px(context, 10)),
                          Expanded(
                            child: Text(
                              items[i],
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: TextStyle(
                                color: i == selectedIndex
                                    ? AppColors.primaryGold
                                    : AppColors.secondaryText,
                                fontSize: TvTokens.px(context, 18),
                                fontWeight: i == selectedIndex
                                    ? FontWeight.w700
                                    : FontWeight.w500,
                              ),
                            ),
                          ),
                        ],
                      ),
                    ),
                  ),
                ),
              SizedBox(height: TvTokens.px(context, 20)),
              LocaleText(
                'tv_nav_hint',
                textAlign: TextAlign.center,
                style: TextStyle(
                  color: AppColors.mutedText,
                  fontSize: TvTokens.px(context, 11),
                  height: 1.4,
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// Single cinematic hero slide, also usable standalone.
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
    return SizedBox(
      height: TvTokens.px(context, TvTokens.heroHeight),
      child: TvFocusable(
        autofocus: autofocus,
        focusScale: 1.01,
        onSelect: onPlay,
        child: _HeroSlide(media: media),
      ),
    );
  }
}

/// Auto-advancing hero carousel with D-pad page switching and pagination dots.
class TvHeroCarousel extends StatefulWidget {
  const TvHeroCarousel({
    super.key,
    required this.items,
    required this.onPlay,
  });

  final List<TvMedia> items;
  final ValueChanged<TvMedia> onPlay;

  @override
  State<TvHeroCarousel> createState() => _TvHeroCarouselState();
}

class _TvHeroCarouselState extends State<TvHeroCarousel> {
  final PageController _controller = PageController();
  Timer? _timer;
  int _index = 0;
  bool _focused = false;

  @override
  void initState() {
    super.initState();
    _restartTimer();
  }

  @override
  void dispose() {
    _timer?.cancel();
    _controller.dispose();
    super.dispose();
  }

  void _restartTimer() {
    _timer?.cancel();
    if (widget.items.length < 2 || _focused) return;
    _timer = Timer.periodic(const Duration(seconds: 8), (_) {
      if (!mounted || !_controller.hasClients) return;
      _goTo(1);
    });
  }

  void _goTo(int delta) {
    if (widget.items.length < 2) return;
    final int next = (_index + delta) % widget.items.length;
    _index = next < 0 ? next + widget.items.length : next;
    _controller.animateToPage(
      _index,
      duration: const Duration(milliseconds: 450),
      curve: Curves.easeInOutCubic,
    );
    if (mounted) setState(() {});
    _restartTimer();
  }

  @override
  Widget build(BuildContext context) {
    if (widget.items.isEmpty) return const SizedBox.shrink();
    final TvMedia current = widget.items[_index.clamp(0, widget.items.length - 1)];
    return SizedBox(
      height: TvTokens.px(context, TvTokens.heroHeight),
      child: TvFocusable(
        focusScale: 1.01,
        onSelect: () => widget.onPlay(current),
        onFocusChange: (bool focused) {
          _focused = focused;
          _restartTimer();
        },
        onKeyEvent: (FocusNode node, KeyEvent event) {
          if (event is! KeyDownEvent) return KeyEventResult.ignored;
          if (event.logicalKey == LogicalKeyboardKey.arrowLeft) {
            _goTo(-1);
            return KeyEventResult.handled;
          }
          if (event.logicalKey == LogicalKeyboardKey.arrowRight) {
            _goTo(1);
            return KeyEventResult.handled;
          }
          return KeyEventResult.ignored;
        },
        child: Stack(
          fit: StackFit.expand,
          children: <Widget>[
            PageView.builder(
              controller: _controller,
              physics: const NeverScrollableScrollPhysics(),
              itemCount: widget.items.length,
              onPageChanged: (int index) => setState(() => _index = index),
              itemBuilder: (BuildContext context, int index) =>
                  _HeroSlide(media: widget.items[index]),
            ),
            if (widget.items.length > 1)
              Positioned(
                bottom: TvTokens.px(context, 22),
                left: 0,
                right: 0,
                child: Row(
                  mainAxisAlignment: MainAxisAlignment.center,
                  children: <Widget>[
                    for (int i = 0; i < widget.items.length; i++)
                      AnimatedContainer(
                        duration: const Duration(milliseconds: 220),
                        margin: EdgeInsets.symmetric(
                          horizontal: TvTokens.px(context, 4),
                        ),
                        width: TvTokens.px(
                          context,
                          i == _index ? 26 : 8,
                        ),
                        height: TvTokens.px(context, 8),
                        decoration: BoxDecoration(
                          color: i == _index
                              ? AppColors.primaryGold
                              : AppColors.primaryText.withValues(alpha: 0.35),
                          borderRadius: BorderRadius.circular(4),
                        ),
                      ),
                  ],
                ),
              ),
          ],
        ),
      ),
    );
  }
}

class _HeroSlide extends StatelessWidget {
  const _HeroSlide({required this.media});

  final TvMedia media;

  @override
  Widget build(BuildContext context) {
    final double height = TvTokens.px(context, TvTokens.heroHeight);
    return ClipRRect(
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
          Positioned(
            left: 0,
            right: 0,
            bottom: 0,
            top: 0,
            child: Padding(
              padding: EdgeInsets.all(TvTokens.px(context, 48)),
              child: Directionality(
                textDirection: TextDirection.rtl,
                child: Column(
                  mainAxisAlignment: MainAxisAlignment.end,
                  crossAxisAlignment: CrossAxisAlignment.end,
                  children: <Widget>[
                    Text(
                      AppBranding.nameUpper,
                      style: TextStyle(
                        color: AppColors.primaryGold,
                        fontSize: TvTokens.px(context, 13),
                        fontWeight: FontWeight.w700,
                        letterSpacing: 4,
                      ),
                    ),
                    SizedBox(height: TvTokens.px(context, 8)),
                    Text(
                      AppBranding.heroTagline,
                      textAlign: TextAlign.right,
                      style: TextStyle(
                        color: AppColors.primaryText,
                        fontSize: TvTokens.px(context, TvTokens.titleSize),
                        fontWeight: FontWeight.w800,
                        height: 1.15,
                      ),
                    ),
                    SizedBox(height: TvTokens.px(context, 10)),
                    Text(
                      media.name,
                      textAlign: TextAlign.right,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: TextStyle(
                        color: AppColors.champagneGold,
                        fontSize: TvTokens.px(context, TvTokens.bodySize),
                        fontWeight: FontWeight.w600,
                      ),
                    ),
                    if (media.description.isNotEmpty) ...<Widget>[
                      SizedBox(height: TvTokens.px(context, 6)),
                      SizedBox(
                        width: TvTokens.px(context, 760),
                        child: Text(
                          media.description,
                          textAlign: TextAlign.right,
                          maxLines: 2,
                          overflow: TextOverflow.ellipsis,
                          style: TextStyle(
                            color: AppColors.secondaryText,
                            fontSize: TvTokens.px(context, 16),
                            height: 1.35,
                          ),
                        ),
                      ),
                    ],
                    SizedBox(height: TvTokens.px(context, 20)),
                    Container(
                      padding: EdgeInsets.symmetric(
                        horizontal: TvTokens.px(context, 22),
                        vertical: TvTokens.px(context, 12),
                      ),
                      decoration: BoxDecoration(
                        color: AppColors.primaryGold,
                        borderRadius: AppRadius.medium,
                      ),
                      child: Row(
                        mainAxisSize: MainAxisSize.min,
                        children: <Widget>[
                          Icon(
                            Icons.play_arrow_rounded,
                            color: AppColors.onGold,
                            size: TvTokens.px(context, 24),
                          ),
                          SizedBox(width: TvTokens.px(context, 8)),
                          Text(
                            AppBranding.watchNow,
                            style: TextStyle(
                              color: AppColors.onGold,
                              fontWeight: FontWeight.w700,
                              fontSize: TvTokens.px(context, 16),
                            ),
                          ),
                        ],
                      ),
                    ),
                  ],
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }
}

/// Focusable 16:9 film still for horizontal carousels.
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
    final String? meta = media.isPremium
        ? Locales.string(context, 'premium_access')
        : (media.isRent ? Locales.string(context, 'rent') : null);
    return TvFocusable(
      autofocus: autofocus,
      selected: selected,
      focusScale: 1.06,
      onSelect: onSelect,
      child: MovieCard(
        width: width,
        imageUrl: media.imageUrl,
        title: media.name,
        subtitle: meta,
        tag: media.isShort
            ? Locales.string(context, 'category_short_film')
            : null,
        isTV: true,
        onTap: onSelect,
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
      padding: EdgeInsets.symmetric(vertical: TvTokens.px(context, 14)),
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
                  width: TvTokens.px(context, 4),
                  height: TvTokens.px(context, 24),
                  color: AppColors.primaryGold,
                ),
                SizedBox(width: TvTokens.px(context, 10)),
                Expanded(
                  child: Text(
                    title,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: TextStyle(
                      color: AppColors.primaryText,
                      fontSize: TvTokens.px(context, 20),
                      fontWeight: FontWeight.w700,
                    ),
                  ),
                ),
              ],
            ),
          ),
          SizedBox(height: TvTokens.px(context, 12)),
          SizedBox(
            height: TvTokens.px(context, TvTokens.carouselHeight),
            child: ListView.separated(
              scrollDirection: Axis.horizontal,
              padding: EdgeInsets.symmetric(
                horizontal: TvTokens.px(context, TvTokens.overscanHorizontal),
              ),
              itemCount: items.length,
              separatorBuilder: (_, _) =>
                  SizedBox(width: TvTokens.px(context, 18)),
              itemBuilder: (BuildContext context, int index) => TvPosterCard(
                media: items[index],
                autofocus: autofocusFirst && index == 0,
                onSelect: () => onItemSelected(items[index]),
              ),
            ),
          ),
        ],
      ),
    );
  }
}
