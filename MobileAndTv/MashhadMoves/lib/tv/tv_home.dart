// ============================================================================
//  Mashhad Moves — الشاشة الرئيسية للتلفاز (Golden Cinema)
///  تحافظ على منطق التطبيق الأصلي (البيانات، التنقل، المشغّل) وتستبدل
//  فقط طبقة العرض بمكوّنات الهوية الجديدة.
// ============================================================================

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_locales/flutter_locales.dart';
import 'package:provider/provider.dart';

import '../core/models/content_item.dart';
import '../core/theme/app_colors.dart';
import '../core/theme/app_dimens.dart';
import '../core/theme/app_gradients.dart';
import '../core/theme/app_typography.dart';
import '../core/utils/responsive.dart';
import '../core/widgets/brand_header.dart';
import '../core/widgets/hero_carousel.dart';
import '../core/widgets/promo_banner.dart';
import '../core/widgets/section_header.dart';
import '../core/widgets/tv_content_card.dart';
import '../core/widgets/tv_sidebar.dart';
import '../model/playermodel.dart';
import '../model/sectionlistmodel.dart' as sectmodel;
import '../pages/notification_history.dart';
import '../provider/homeprovider.dart';
import '../provider/sectiondataprovider.dart' as sect;
import '../utils/constant.dart';
import '../utils/utils.dart';
import 'tv_details.dart';
import 'tv_focus.dart';
import 'tv_media.dart';

/// واجهة التلفاز الرئيسية — شريط جانبي دائم، بانر سينمائي، صفوف 16:9.
class TvHome extends StatefulWidget {
  const TvHome({super.key});

  @override
  State<TvHome> createState() => _TvHomeState();
}

class _TvHomeState extends State<TvHome> {
  int _navIndex = 0;
  int _tabIndex = 0;
  int _heroIndex = 0;
  TvSection _section = TvSection.home;
  String _libraryTitle = '';
  List<TvMedia> _libraryItems = <TvMedia>[];
  String _emptyMessage = '';
  bool _loading = true;
  String? _error;
  final ScrollController _scrollController = ScrollController();
  final PageController _heroController = PageController();

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  @override
  void dispose() {
    _scrollController.dispose();
    _heroController.dispose();
    super.dispose();
  }

  // ------------------------------------------------------------- البيانات
  Future<void> _load() async {
    final HomeProvider home = context.read<HomeProvider>();
    final sect.SectionDataProvider section = context
        .read<sect.SectionDataProvider>();
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      await home.getSectionType();
      if (!mounted) return;
      await Future.wait<void>(<Future<void>>[
        section.getSectionBanner('0', '1'),
        section.getSectionList('0', '1', 1),
      ]);
    } catch (error) {
      _error = error.toString();
    }
    if (!mounted) return;
    setState(() => _loading = false);
  }

  Future<void> _selectTab(int index) async {
    final HomeProvider home = context.read<HomeProvider>();
    final sect.SectionDataProvider section = context
        .read<sect.SectionDataProvider>();
    final List<dynamic>? types = home.sectionTypeModel.result;
    if (index == _tabIndex || types == null || index >= types.length) return;
    setState(() {
      _tabIndex = index;
      _loading = true;
    });
    home.setSelectedTab(index);
    section.setTabPosition(index);
    final String tabId = index == 0 ? '0' : (types[index].id ?? 0).toString();
    final String type = index == 0 ? '1' : '2';
    try {
      await Future.wait<void>(<Future<void>>[
        section.getSectionBanner(tabId, type),
        section.getSectionList(tabId, type, 1),
      ]);
    } catch (error) {
      _error = error.toString();
    }
    if (!mounted) return;
    if (_scrollController.hasClients) _scrollController.jumpTo(0);
    setState(() => _loading = false);
  }

  List<TvMedia> _allMedia(sect.SectionDataProvider section) {
    final List<TvMedia> all = <TvMedia>[];
    for (final sectmodel.Result row
        in section.sectionList ?? <sectmodel.Result>[]) {
      for (final dynamic d in row.data ?? <dynamic>[]) {
        all.add(TvMedia.fromSection(d as dynamic));
      }
    }
    return all;
  }

  // ----------------------------------------------------------- التنقل
  int _navIndexFor(TvSection section) => switch (section) {
    TvSection.home => 0,
    TvSection.movies => 1,
    TvSection.series => 2,
    TvSection.aiFilms => 3,
    TvSection.favorites => 4,
    TvSection.watchLater => 5,
    TvSection.settings => 6,
  };

  void _onNav(int index) {
    if (index == 0) {
      setState(() {
        _navIndex = 0;
        _section = TvSection.home;
      });
      if (_scrollController.hasClients) _scrollController.jumpTo(0);
      return;
    }

    final sect.SectionDataProvider section = context
        .read<sect.SectionDataProvider>();
    final List<TvMedia> all = _allMedia(section);
    final List<TvMedia> movies = all
        .where(
          (TvMedia m) => m.videoType != Constant.showContentType && !m.isShort,
        )
        .toList();
    final List<TvMedia> series = all
        .where((TvMedia m) => m.videoType == Constant.showContentType)
        .toList();
    final List<TvMedia> ai = all
        .where(
          (TvMedia m) =>
              RegExp(
                r'(^|\s)ai(\s|$)',
                caseSensitive: false,
              ).hasMatch(m.name) ||
              m.name.contains('ذكاء') ||
              m.description.contains('ذكاء'),
        )
        .toList();

    setState(() {
      _navIndex = index;
      _section = TvSection.values[index.clamp(0, TvSection.values.length - 1)];
      switch (index) {
        case 1:
          _libraryTitle = Locales.string(context, 'movies');
          _libraryItems = movies.isNotEmpty ? movies : all;
        case 2:
          _libraryTitle = Locales.string(context, 'tvshow');
          _libraryItems = series.isNotEmpty ? series : all;
        case 3:
          _libraryTitle = Locales.string(context, 'category_ai_film');
          _libraryItems = ai;
        case 4:
          _emptyMessage = Locales.string(context, 'watchlist_empty');
        case 5:
          _emptyMessage = Locales.string(context, 'watch_later_empty');
      }
    });
  }

  void _back() {
    if (_navIndex != 0) {
      _onNav(0);
      return;
    }
    Navigator.of(context).maybePop();
  }

  void _openDetails(TvMedia media) {
    Navigator.of(context).push(
      MaterialPageRoute<void>(
        builder: (_) =>
            TvDetailsScreen(media: media, onPlay: () => _play(media)),
      ),
    );
  }

  Future<void> _play(TvMedia media) async {
    final PlayerModel model = PlayerModel(
      playType: 'Video',
      isLive: false,
      videoId: media.id,
      videoTitle: media.name,
      videoType: media.videoType,
      subVideoType: media.subVideoType,
      typeId: media.typeId,
      episodeId: 0,
      stopTime: media.stopTime,
      isPremium: media.isPremium ? 1 : 0,
      isBuy: 0,
      isRent: media.isRent ? 1 : 0,
      rentBuy: 0,
      videoUrl: media.videoUrl,
      trailerUrl: media.trailerUrl,
      uploadType: 'server_video',
      videoThumb: media.imageUrl,
      securityKey: '',
      securityIVKey: null,
      currentEpiPos: 0,
      episodeList: null,
      cipherMediaDetails: null,
      videoExtension: media.videoExtension,
    );
    if (!mounted) return;
    await Utils.openPlayer(context: context, playerModel: model);
  }

  void _playHero(List<TvMedia> banners) {
    if (banners.isEmpty) return;
    _play(banners[_heroIndex.clamp(0, banners.length - 1)]);
  }

  // -------------------------------------------------- تحويل للعرض فقط
  ContentItem _asContentItem(TvMedia media, [int variant = 0]) => ContentItem(
    id: media.id.toString(),
    title: media.name,
    category: media.isShort
        ? Locales.string(context, 'category_short_film')
        : Locales.string(context, media.isPremium ? 'exclusive' : 'movies'),
    durationMinutes: 0,
    imageUrl: media.imageUrl.isEmpty ? null : media.imageUrl,
    accent: AppColors.goldDeep,
  );

  HeroSlide _asHeroSlide(TvMedia media) => HeroSlide(
    titleLine1: Locales.string(context, 'hero_story_line1'),
    titleLine2: Locales.string(context, 'hero_story_line2'),
    subtitle: media.name,
    imageUrl: media.imageUrl.isEmpty ? null : media.imageUrl,
  );

  // ----------------------------------------------------------- البناء
  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: AppColors.background,
      body: TvCanvas(
        child: TvRemoteShortcuts(
          onBack: _back,
          child: Row(
            textDirection: TextDirection.rtl,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: <Widget>[
              Expanded(child: _buildContent()),
              TvSidebar(
                current: _section,
                onChanged: (TvSection s) => _onNav(_navIndexFor(s)),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _buildContent() {
    switch (_navIndex) {
      case 0:
        return _buildHome();
      case 1:
      case 2:
      case 3:
        return _buildLibrary();
      case 4:
      case 5:
        return _buildEmpty(message: _emptyMessage);
      case 6:
        return _buildSettings();
      default:
        return _buildHome();
    }
  }

  Widget _buildHome() {
    return Consumer2<HomeProvider, sect.SectionDataProvider>(
      builder:
          (
            BuildContext context,
            HomeProvider home,
            sect.SectionDataProvider section,
            _,
          ) {
            final List<TvMedia> banners =
                section.sectionBannerModel.result
                    ?.map(TvMedia.fromBanner)
                    .toList() ??
                <TvMedia>[];
            return SingleChildScrollView(
              controller: _scrollController,
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: <Widget>[
                  _buildHeader(),
                  if (banners.isNotEmpty)
                    TvFocusable(
                      autofocus: true,
                      focusScale: 1.01,
                      onSelect: () => _playHero(banners),
                      onKeyEvent: (node, event) {
                        if (event is! KeyDownEvent)
                          return KeyEventResult.ignored;
                        if (event.logicalKey == LogicalKeyboardKey.arrowLeft ||
                            event.logicalKey == LogicalKeyboardKey.arrowRight) {
                          final int delta =
                              event.logicalKey == LogicalKeyboardKey.arrowLeft
                              ? -1
                              : 1;
                          final int next =
                              (_heroIndex + delta + banners.length) %
                              banners.length;
                          _heroController.animateToPage(
                            next,
                            duration: AppDurations.heroSlide,
                            curve: Curves.easeInOutCubic,
                          );
                          return KeyEventResult.handled;
                        }
                        return KeyEventResult.ignored;
                      },
                      child: HeroCarousel(
                        slides: banners.map(_asHeroSlide).toList(),
                        height: 454,
                        titleSize: 44,
                        showSubtitle: true,
                        onIndexChanged: (int i) => _heroIndex = i,
                        controller: _heroController,
                        onWatch: (_) => _playHero(banners),
                      ),
                    )
                  else if (!_loading)
                    _buildEmptyHero(),
                  const SizedBox(height: 14),
                  _buildTabs(home),
                  if (_loading)
                    const Padding(
                      padding: EdgeInsets.symmetric(
                        horizontal: 26,
                        vertical: 8,
                      ),
                      child: LinearProgressIndicator(
                        color: AppColors.gold,
                        backgroundColor: AppColors.surfaceElevated,
                      ),
                    ),
                  if (_error != null)
                    Padding(
                      padding: const EdgeInsets.symmetric(horizontal: 26),
                      child: Text(
                        _error ?? '',
                        style: AppText.cardMeta().copyWith(
                          color: AppColors.error,
                        ),
                      ),
                    ),
                  for (
                    int rowIndex = 0;
                    rowIndex <
                        (section.sectionList ?? <sectmodel.Result>[]).length;
                    rowIndex++
                  )
                    _buildApiRow(
                      section.sectionList![rowIndex],
                      rowIndex,
                      section,
                    ),
                  const SizedBox(height: 18),
                  Padding(
                    padding: const EdgeInsets.symmetric(horizontal: 26),
                    child: PromoBanner(
                      variant: PromoBannerVariant.tv,
                      onDiscover: () {
                        final List<TvMedia> all = _allMedia(section);
                        if (all.isNotEmpty) _openDetails(all.first);
                      },
                    ),
                  ),
                  const SizedBox(height: 24),
                ],
              ),
            );
          },
    );
  }

  Widget _buildHeader() {
    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 26, vertical: 14),
      child: Row(
        textDirection: TextDirection.ltr,
        children: <Widget>[
          const MashhadBrandBlock(
            logoSize: 48,
            nameSize: 20,
            showDivider: true,
          ),
          const Spacer(),
          HeaderActions(
            iconSize: 24,
            showAvatar: true,
            onSearch: () => _showSearchSheet(),
            onNotifications: () => _showNotificationsSheet(),
            onProfile: () => _onNav(6),
          ),
        ],
      ),
    );
  }

  void _showSearchSheet() {
    final sect.SectionDataProvider section = context
        .read<sect.SectionDataProvider>();
    final List<TvMedia> items = _allMedia(section);
    showDialog<void>(
      context: context,
      builder: (BuildContext context) => Dialog(
        backgroundColor: AppColors.surface,
        child: Padding(
          padding: const EdgeInsets.all(24),
          child: ConstrainedBox(
            constraints: const BoxConstraints(maxWidth: 680, maxHeight: 460),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: <Widget>[
                LocaleText('search_library',
                    style: AppText.sectionTitle(size: 20)),
                const SizedBox(height: 14),
                TextField(
                  autofocus: true,
                  style: AppText.cardTitle(size: 15),
                  decoration: InputDecoration(
                    hintText: Locales.string(context, 'search_here'),
                    hintStyle: const TextStyle(color: AppColors.textMuted),
                  ),
                  onChanged: (_) => setState(() {}),
                ),
                const SizedBox(height: 12),
                Expanded(
                  child: ListView.builder(
                    itemCount: items.length,
                    itemBuilder: (BuildContext context, int i) => ListTile(
                      title: Text(items[i].name, style: AppText.cardTitle()),
                      subtitle: Text(
                        items[i].isPremium
                            ? Locales.string(context, 'exclusive')
                            : items[i].description,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: AppText.cardMeta(),
                      ),
                      onTap: () {
                        Navigator.of(context).pop();
                        _openDetails(items[i]);
                      },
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

  void _showNotificationsSheet() {
    Navigator.of(context).push<void>(
      MaterialPageRoute<void>(
        builder: (BuildContext context) => const NotificationHistoryPage(),
      ),
    );
  }

  Widget _buildApiRow(
    sectmodel.Result row,
    int rowIndex,
    sect.SectionDataProvider section,
  ) {
    final List<TvMedia> items = (row.data ?? <dynamic>[])
        .map((dynamic d) => TvMedia.fromSection(d as dynamic))
        .toList();
    if (items.isEmpty) return const SizedBox.shrink();
    return Padding(
      padding: const EdgeInsets.only(bottom: 14),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: <Widget>[
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 26),
            child: SectionHeader(
              title: rowIndex == 0
                  ? Locales.string(context, 'latest_releases')
                  : (row.title ??
                      Locales.string(context, 'top_picks_for_you')),
              fontSize: 18,
            ),
          ),
          const SizedBox(height: 12),
          SizedBox(
            height: 180,
            child: ListView.builder(
              scrollDirection: Axis.horizontal,
              padding: const EdgeInsets.symmetric(horizontal: 20),
              itemCount: items.length,
              itemBuilder: (BuildContext context, int i) => TvContentCard(
                item: _asContentItem(items[i], i),
                variant: i,
                autofocus: rowIndex == 0 && i == 0,
                onTap: () => _openDetails(items[i]),
              ),
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildTabs(HomeProvider home) {
    final List<dynamic> types = home.sectionTypeModel.result ?? <dynamic>[];
    if (types.isEmpty) return const SizedBox.shrink();
    return SizedBox(
      height: 44,
      child: ListView.separated(
        scrollDirection: Axis.horizontal,
        padding: const EdgeInsets.symmetric(horizontal: 26),
        itemCount: types.length,
        separatorBuilder: (_, _) => const SizedBox(width: 10),
        itemBuilder: (BuildContext context, int index) => TvFocusable(
          selected: index == _tabIndex,
          focusScale: 1.0,
          onSelect: () => _selectTab(index),
          child: Padding(
            padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
            child: Text(
              (types[index].name ?? '').toString(),
              style: AppText.navLabel(active: index == _tabIndex, size: 13),
            ),
          ),
        ),
      ),
    );
  }

  Widget _buildLibrary() {
    if (_libraryItems.isEmpty) {
      return _buildEmpty(
        message: Locales.string(context, 'no_section_content'),
      );
    }
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: <Widget>[
        Padding(
          padding: const EdgeInsets.symmetric(horizontal: 26, vertical: 18),
          child: Row(
            textDirection: TextDirection.rtl,
            children: <Widget>[
              TvFocusable(
                focusScale: 1.0,
                autofocus: true,
                onSelect: _back,
                child: Padding(
                  padding: const EdgeInsets.symmetric(
                    horizontal: 12,
                    vertical: 8,
                  ),
                  child: Row(
                    mainAxisSize: MainAxisSize.min,
                    children: <Widget>[
                      const Icon(
                        Icons.arrow_forward_rounded,
                        color: AppColors.gold,
                        size: 20,
                      ),
                      const SizedBox(width: 6),
                      LocaleText(
                        'back',
                        style: AppText.navLabel(active: true, size: 14),
                      ),
                    ],
                  ),
                ),
              ),
              const Spacer(),
              Text(_libraryTitle, style: AppText.sectionTitle(size: 24)),
            ],
          ),
        ),
        Expanded(
          child: LayoutBuilder(
            builder: (BuildContext context, BoxConstraints constraints) {
              const int columns = 4;
              final double cardWidth =
                  (constraints.maxWidth - 52 - (columns - 1) * 14) / columns;
              return GridView.builder(
                padding: const EdgeInsets.symmetric(horizontal: 26),
                gridDelegate: SliverGridDelegateWithFixedCrossAxisCount(
                  crossAxisCount: columns,
                  crossAxisSpacing: 14,
                  mainAxisSpacing: 14,
                  childAspectRatio: 16 / 9,
                ),
                itemCount: _libraryItems.length,
                itemBuilder: (BuildContext context, int i) => TvContentCard(
                  item: _asContentItem(_libraryItems[i], i),
                  width: cardWidth,
                  height: cardWidth * 9 / 16,
                  variant: i,
                  autofocus: i == 0,
                  onTap: () => _openDetails(_libraryItems[i]),
                ),
              );
            },
          ),
        ),
      ],
    );
  }

  Widget _buildEmpty({String? message}) {
    return Center(
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: <Widget>[
          const SizedBox(width: 92, height: 92, child: CinematicPlaceholder()),
          const SizedBox(height: 20),
          Text(message ?? _emptyMessage, style: AppText.sectionTitle(size: 18)),
          const SizedBox(height: 18),
          TvFocusable(
            autofocus: true,
            focusScale: 1.0,
            onSelect: _back,
            child: Padding(
              padding: const EdgeInsets.symmetric(horizontal: 18, vertical: 10),
              child: LocaleText(
                'goto_home',
                style: AppText.navLabel(active: true, size: 14),
              ),
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildEmptyHero() {
    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 26),
      child: Container(
        height: 454,
        decoration: BoxDecoration(
          borderRadius: BorderRadius.circular(AppRadii.card),
          border: Border.all(color: AppColors.border),
          gradient: AppGradients.darkTile,
        ),
        alignment: Alignment.center,
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: <Widget>[
            LocaleText('hero_story_full',
                style: AppText.heroTitle(size: 44)),
            const SizedBox(height: 12),
            Text(
              _error ?? Locales.string(context, 'no_data_found'),
              style: AppText.heroSubtitleTv(),
            ),
            const SizedBox(height: 18),
            TvFocusable(
              autofocus: true,
              focusScale: 1.0,
              onSelect: _load,
              child: Padding(
                padding: const EdgeInsets.symmetric(
                  horizontal: 18,
                  vertical: 10,
                ),
                child: LocaleText(
                  'retry',
                  style: AppText.navLabel(active: true, size: 14),
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _buildSettings() {
    final bool isArabic = Localizations.localeOf(context).languageCode == 'ar';
    return SingleChildScrollView(
      padding: const EdgeInsets.all(26),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: <Widget>[
          LocaleText('setting', style: AppText.sectionTitle(size: 26)),
          const SizedBox(height: 24),
          Container(
            padding: const EdgeInsets.all(20),
            decoration: BoxDecoration(
              color: AppColors.surfaceElevated,
              borderRadius: BorderRadius.circular(AppRadii.card),
              border: Border.all(color: AppColors.border),
            ),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: <Widget>[
                LocaleText('language_', style: AppText.cardMeta(size: 15)),
                const SizedBox(height: 12),
                Row(
                  children: <Widget>[
                    TvFocusable(
                      selected: isArabic,
                      focusScale: 1.0,
                      onSelect: () => context.changeLocale('ar'),
                      child: Padding(
                        padding: const EdgeInsets.symmetric(
                          horizontal: 18,
                          vertical: 10,
                        ),
                        child: LocaleText(
                          'arabic',
                          style: AppText.navLabel(active: isArabic, size: 14),
                        ),
                      ),
                    ),
                    const SizedBox(width: 12),
                    TvFocusable(
                      selected: !isArabic,
                      focusScale: 1.0,
                      onSelect: () => context.changeLocale('en'),
                      child: Padding(
                        padding: const EdgeInsets.symmetric(
                          horizontal: 18,
                          vertical: 10,
                        ),
                        child: LocaleText(
                          'english',
                          style: AppText.navLabel(active: !isArabic, size: 14),
                        ),
                      ),
                    ),
                  ],
                ),
              ],
            ),
          ),
          const SizedBox(height: 16),
          Container(
            padding: const EdgeInsets.all(20),
            decoration: BoxDecoration(
              color: AppColors.surfaceElevated,
              borderRadius: BorderRadius.circular(AppRadii.card),
              border: Border.all(color: AppColors.border),
            ),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: <Widget>[
                Text('Mashhad Moves', style: AppText.brandName(size: 20)),
                const SizedBox(height: 6),
                LocaleText('brand_tagline', style: AppText.tagline()),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

/// Small decorative mark for empty states (avoids a flat empty surface).
class CinematicPlaceholder extends StatelessWidget {
  const CinematicPlaceholder({super.key});

  @override
  Widget build(BuildContext context) {
    return DecoratedBox(
      decoration: BoxDecoration(
        gradient: AppGradients.darkTile,
        borderRadius: BorderRadius.circular(AppRadii.card),
        border: Border.all(color: AppColors.border),
      ),
      child: const Icon(
        Icons.movie_outlined,
        color: AppColors.goldSoft,
        size: 40,
      ),
    );
  }
}
