import 'package:flutter/material.dart';
import 'package:flutter_locales/flutter_locales.dart';
import 'package:provider/provider.dart';

import '../model/playermodel.dart';
import '../model/sectionlistmodel.dart' as sectmodel;
import '../provider/homeprovider.dart';
import '../provider/sectiondataprovider.dart' as sect;
import '../theme/app_branding.dart';
import '../theme/app_colors.dart';
import '../theme/app_radius.dart';
import '../utils/constant.dart';
import '../utils/utils.dart';
import '../widget/movie_card.dart';
import '../widget/mynetworkimg.dart';
import 'tv_components.dart';
import 'tv_details.dart';
import 'tv_focus.dart';
import 'tv_media.dart';
import 'tv_tokens.dart';

/// Dedicated 16:9 TV home — persistent sidebar, cinematic hero carousel,
/// landscape carousels and D-pad-first navigation.
class TvHome extends StatefulWidget {
  const TvHome({super.key});

  @override
  State<TvHome> createState() => _TvHomeState();
}

enum _TvPage { home, library, empty, settings }

class _TvHomeState extends State<TvHome> {
  static const List<String> _navItems = <String>[
    'Home',
    'Movies',
    'Series',
    'AI Movies',
    'Favorites',
    'Watch Later',
    'Settings',
  ];

  int _navIndex = 0;
  int _tabIndex = 0;
  _TvPage _page = _TvPage.home;
  String _libraryTitle = '';
  List<TvMedia> _libraryItems = <TvMedia>[];
  String _emptyMessage = '';
  bool _loading = true;
  String? _error;
  final ScrollController _scrollController = ScrollController();

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  @override
  void dispose() {
    _scrollController.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    final HomeProvider home = context.read<HomeProvider>();
    final sect.SectionDataProvider section =
        context.read<sect.SectionDataProvider>();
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
    final sect.SectionDataProvider section =
        context.read<sect.SectionDataProvider>();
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
    if (_scrollController.hasClients) {
      _scrollController.jumpTo(0);
    }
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

  void _openDetails(TvMedia media) {
    Navigator.of(context).push(
      MaterialPageRoute<void>(
        builder: (_) => TvDetailsScreen(
          media: media,
          onPlay: () => _play(media),
        ),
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

  void _back() {
    if (_page != _TvPage.home) {
      setState(() {
        _page = _TvPage.home;
        _navIndex = 0;
      });
      return;
    }
    Navigator.of(context).maybePop();
  }

  void _onNav(int index) {
    if (index == 0) {
      setState(() {
        _page = _TvPage.home;
        _navIndex = 0;
      });
      if (_scrollController.hasClients) _scrollController.jumpTo(0);
      return;
    }

    final sect.SectionDataProvider section =
        context.read<sect.SectionDataProvider>();
    final List<TvMedia> all = _allMedia(section);
    final List<TvMedia> movies = all
        .where((TvMedia m) =>
            m.videoType != Constant.showContentType && !m.isShort)
        .toList();
    final List<TvMedia> series = all
        .where((TvMedia m) => m.videoType == Constant.showContentType)
        .toList();
    final List<TvMedia> ai = all
        .where((TvMedia m) =>
            RegExp(r'(^|\s)ai(\s|$)', caseSensitive: false)
                .hasMatch(m.name) ||
            m.name.contains('ذكاء') ||
            m.description.contains('ذكاء'))
        .toList();

    setState(() {
      _navIndex = index;
      switch (index) {
        case 1:
          _page = _TvPage.library;
          _libraryTitle = 'أفلام';
          _libraryItems = movies.isNotEmpty ? movies : all;
        case 2:
          _page = _TvPage.library;
          _libraryTitle = 'مسلسلات';
          _libraryItems = series.isNotEmpty ? series : all;
        case 3:
          _page = _TvPage.library;
          _libraryTitle = 'أفلام AI';
          _libraryItems = ai;
        case 4:
          _page = _TvPage.empty;
          _emptyMessage = 'قائمتك فارغة — أضف أفلاماً من أي بطاقة.';
        case 5:
          _page = _TvPage.empty;
          _emptyMessage = 'ستظهر هنا الأعمال التي تحفظها للمشاهدة لاحقاً.';
        case 6:
          _page = _TvPage.settings;
        default:
          _page = _TvPage.home;
      }
    });
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: AppColors.deepBlack,
      body: TvRemoteShortcuts(
        onBack: _back,
        child: SafeArea(
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: <Widget>[
              TvNavigationSidebar(
                items: _navItems,
                selectedIndex: _navIndex,
                onSelect: _onNav,
              ),
              Expanded(child: _buildPage()),
            ],
          ),
        ),
      ),
    );
  }

  Widget _buildPage() {
    switch (_page) {
      case _TvPage.library:
        return _buildLibrary();
      case _TvPage.empty:
        return _buildEmpty();
      case _TvPage.settings:
        return _buildSettings();
      case _TvPage.home:
        return _buildHome();
    }
  }

  Widget _buildHome() {
    return Consumer2<HomeProvider, sect.SectionDataProvider>(
      builder: (BuildContext context, HomeProvider home,
          sect.SectionDataProvider section, _) {
        final List<TvMedia> banners = section.sectionBannerModel.result
                ?.map(TvMedia.fromBanner)
                .toList() ??
            <TvMedia>[];
        return SingleChildScrollView(
          controller: _scrollController,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: <Widget>[
              if (banners.isNotEmpty)
                Padding(
                  padding: EdgeInsets.all(
                    TvTokens.px(context, TvTokens.overscanHorizontal),
                  ),
                  child: TvHeroCarousel(
                    items: banners,
                    onPlay: _play,
                  ),
                )
              else if (!_loading)
                _buildEmptyHero(),
              _buildTabs(home),
              if (_loading)
                Padding(
                  padding: EdgeInsets.symmetric(
                    horizontal: TvTokens.px(
                      context,
                      TvTokens.overscanHorizontal,
                    ),
                    vertical: TvTokens.px(context, 12),
                  ),
                  child: LinearProgressIndicator(
                    color: AppColors.primaryGold,
                    backgroundColor: AppColors.elevatedSurface,
                  ),
                ),
              if (_error != null)
                Padding(
                  padding: EdgeInsets.all(
                    TvTokens.px(context, TvTokens.overscanHorizontal),
                  ),
                  child: _buildError(),
                ),
              for (final sectmodel.Result row
                  in section.sectionList ?? <sectmodel.Result>[])
                TvCarousel(
                  title: row.title ?? 'مختارات',
                  items: (row.data ?? <dynamic>[])
                      .map((dynamic d) => TvMedia.fromSection(d as dynamic))
                      .toList(),
                  onItemSelected: _openDetails,
                ),
              _buildFooterBanner(),
              SizedBox(height: TvTokens.px(context, 40)),
            ],
          ),
        );
      },
    );
  }

  Widget _buildTabs(HomeProvider home) {
    final List<dynamic> types = home.sectionTypeModel.result ?? <dynamic>[];
    if (types.isEmpty) return const SizedBox.shrink();
    return SizedBox(
      height: TvTokens.px(context, 42),
      child: ListView.separated(
        scrollDirection: Axis.horizontal,
        padding: EdgeInsets.symmetric(
          horizontal: TvTokens.px(context, TvTokens.overscanHorizontal),
        ),
        itemCount: types.length,
        separatorBuilder: (_, _) => SizedBox(width: TvTokens.px(context, 10)),
        itemBuilder: (BuildContext context, int index) => TvFocusable(
          selected: index == _tabIndex,
          focusScale: 1.0,
          onSelect: () => _selectTab(index),
          child: Padding(
            padding: EdgeInsets.symmetric(
              horizontal: TvTokens.px(context, 16),
              vertical: TvTokens.px(context, 8),
            ),
            child: Text(
              (types[index].name ?? '').toString(),
              style: TextStyle(
                color: index == _tabIndex
                    ? AppColors.primaryGold
                    : AppColors.secondaryText,
                fontSize: TvTokens.px(context, 14),
                fontWeight:
                    index == _tabIndex ? FontWeight.w700 : FontWeight.w500,
              ),
            ),
          ),
        ),
      ),
    );
  }

  Widget _buildLibrary() {
    if (_libraryItems.isEmpty) {
      return _buildEmpty(message: 'لا توجد أعمال في هذا القسم بعد.');
    }
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: <Widget>[
        Padding(
          padding: EdgeInsets.fromLTRB(
            TvTokens.px(context, TvTokens.overscanHorizontal),
            TvTokens.px(context, 24),
            TvTokens.px(context, TvTokens.overscanHorizontal),
            TvTokens.px(context, 16),
          ),
          child: Row(
            children: <Widget>[
              TvFocusable(
                focusScale: 1.0,
                onSelect: _back,
                child: Padding(
                  padding: EdgeInsets.symmetric(
                    horizontal: TvTokens.px(context, 12),
                    vertical: TvTokens.px(context, 8),
                  ),
                  child: Row(
                    mainAxisSize: MainAxisSize.min,
                    children: <Widget>[
                      Icon(
                        Icons.arrow_back_rounded,
                        color: AppColors.primaryGold,
                        size: TvTokens.px(context, 20),
                      ),
                      SizedBox(width: TvTokens.px(context, 6)),
                      Text(
                        'رجوع',
                        style: TextStyle(
                          color: AppColors.primaryGold,
                          fontSize: TvTokens.px(context, 14),
                        ),
                      ),
                    ],
                  ),
                ),
              ),
              SizedBox(width: TvTokens.px(context, 20)),
              Expanded(
                child: Text(
                  _libraryTitle,
                  style: TextStyle(
                    color: AppColors.primaryText,
                    fontSize: TvTokens.px(context, 30),
                    fontWeight: FontWeight.w800,
                  ),
                ),
              ),
            ],
          ),
        ),
        Expanded(
          child: GridView.builder(
            padding: EdgeInsets.fromLTRB(
              TvTokens.px(context, TvTokens.overscanHorizontal),
              0,
              TvTokens.px(context, TvTokens.overscanHorizontal),
              TvTokens.px(context, 32),
            ),
            gridDelegate: SliverGridDelegateWithFixedCrossAxisCount(
              crossAxisCount: 4,
              crossAxisSpacing: TvTokens.px(context, 18),
              mainAxisSpacing: TvTokens.px(context, 18),
              childAspectRatio: 16 / 9,
            ),
            itemCount: _libraryItems.length,
            itemBuilder: (BuildContext context, int index) => TvFocusable(
              focusScale: 1.05,
              autofocus: index == 0,
              onSelect: () => _openDetails(_libraryItems[index]),
              child: MovieCard(
                imageUrl: _libraryItems[index].imageUrl,
                title: _libraryItems[index].name,
                tag: _libraryItems[index].isShort ? 'فيلم قصير' : null,
                isTV: true,
                onTap: () => _openDetails(_libraryItems[index]),
              ),
            ),
          ),
        ),
      ],
    );
  }

  Widget _buildEmpty({String? message}) {
    return Center(
      child: Container(
        padding: EdgeInsets.all(TvTokens.px(context, 32)),
        decoration: BoxDecoration(
          color: AppColors.elevatedSurface,
          borderRadius: AppRadius.large,
          border: Border.all(color: AppColors.border),
        ),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: <Widget>[
            Icon(
              Icons.movie_outlined,
              color: AppColors.primaryGold,
              size: TvTokens.px(context, 44),
            ),
            SizedBox(height: TvTokens.px(context, 14)),
            Text(
              message ?? _emptyMessage,
              textAlign: TextAlign.center,
              style: TextStyle(
                color: AppColors.secondaryText,
                fontSize: TvTokens.px(context, 18),
              ),
            ),
            SizedBox(height: TvTokens.px(context, 18)),
            TvFocusable(
              autofocus: true,
              focusScale: 1.0,
              onSelect: _back,
              child: Padding(
                padding: EdgeInsets.symmetric(
                  horizontal: TvTokens.px(context, 18),
                  vertical: TvTokens.px(context, 10),
                ),
                child: Text(
                  'العودة للرئيسية',
                  style: TextStyle(
                    color: AppColors.primaryGold,
                    fontSize: TvTokens.px(context, 14),
                    fontWeight: FontWeight.w600,
                  ),
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _buildEmptyHero() {
    return Padding(
      padding: EdgeInsets.all(
        TvTokens.px(context, TvTokens.overscanHorizontal),
      ),
      child: Container(
        height: TvTokens.px(context, TvTokens.heroHeight),
        decoration: BoxDecoration(
          borderRadius: AppRadius.large,
          border: Border.all(color: AppColors.border),
          gradient: const LinearGradient(
            begin: Alignment.topLeft,
            end: Alignment.bottomRight,
            colors: <Color>[Color(0xFF1B1B1F), Color(0xFF0B0B0D)],
          ),
        ),
        padding: EdgeInsets.all(TvTokens.px(context, 40)),
        child: Column(
          mainAxisAlignment: MainAxisAlignment.center,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: <Widget>[
            Text(
              AppBranding.heroTagline,
              style: TextStyle(
                color: AppColors.primaryText,
                fontSize: TvTokens.px(context, TvTokens.titleSize),
                fontWeight: FontWeight.w800,
              ),
            ),
            SizedBox(height: TvTokens.px(context, 12)),
            Text(
              _error ?? 'لا توجد بيانات لعرضها حالياً.',
              style: TextStyle(
                color: AppColors.secondaryText,
                fontSize: TvTokens.px(context, 16),
              ),
            ),
            SizedBox(height: TvTokens.px(context, 18)),
            TvFocusable(
              autofocus: true,
              focusScale: 1.0,
              onSelect: _load,
              child: Padding(
                padding: EdgeInsets.symmetric(
                  horizontal: TvTokens.px(context, 18),
                  vertical: TvTokens.px(context, 10),
                ),
                child: Text(
                  'إعادة المحاولة',
                  style: TextStyle(
                    color: AppColors.primaryGold,
                    fontSize: TvTokens.px(context, 14),
                    fontWeight: FontWeight.w700,
                  ),
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _buildError() {
    return Text(
      _error ?? '',
      style: TextStyle(
        color: AppColors.error,
        fontSize: TvTokens.px(context, 13),
      ),
    );
  }

  Widget _buildSettings() {
    final bool isArabic =
        Localizations.localeOf(context).languageCode == 'ar';
    return SingleChildScrollView(
      padding: EdgeInsets.all(
        TvTokens.px(context, TvTokens.overscanHorizontal),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          Text(
            'Settings',
            style: TextStyle(
              color: AppColors.primaryText,
              fontSize: TvTokens.px(context, 30),
              fontWeight: FontWeight.w800,
            ),
          ),
          SizedBox(height: TvTokens.px(context, 24)),
          Container(
            padding: EdgeInsets.all(TvTokens.px(context, 20)),
            decoration: BoxDecoration(
              color: AppColors.elevatedSurface,
              borderRadius: AppRadius.large,
              border: Border.all(color: AppColors.border),
            ),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: <Widget>[
                Text(
                  'Language / اللغة',
                  style: TextStyle(
                    color: AppColors.secondaryText,
                    fontSize: TvTokens.px(context, 15),
                    fontWeight: FontWeight.w600,
                  ),
                ),
                SizedBox(height: TvTokens.px(context, 12)),
                Row(
                  children: <Widget>[
                    TvFocusable(
                      selected: isArabic,
                      focusScale: 1.0,
                      onSelect: () => context.changeLocale('ar'),
                      child: Padding(
                        padding: EdgeInsets.symmetric(
                          horizontal: TvTokens.px(context, 18),
                          vertical: TvTokens.px(context, 10),
                        ),
                        child: Text(
                          'العربية',
                          style: TextStyle(
                            color: isArabic
                                ? AppColors.primaryGold
                                : AppColors.secondaryText,
                            fontSize: TvTokens.px(context, 15),
                            fontWeight: FontWeight.w600,
                          ),
                        ),
                      ),
                    ),
                    SizedBox(width: TvTokens.px(context, 12)),
                    TvFocusable(
                      selected: !isArabic,
                      focusScale: 1.0,
                      onSelect: () => context.changeLocale('en'),
                      child: Padding(
                        padding: EdgeInsets.symmetric(
                          horizontal: TvTokens.px(context, 18),
                          vertical: TvTokens.px(context, 10),
                        ),
                        child: Text(
                          'English',
                          style: TextStyle(
                            color: !isArabic
                                ? AppColors.primaryGold
                                : AppColors.secondaryText,
                            fontSize: TvTokens.px(context, 15),
                            fontWeight: FontWeight.w600,
                          ),
                        ),
                      ),
                    ),
                  ],
                ),
              ],
            ),
          ),
          SizedBox(height: TvTokens.px(context, 16)),
          Container(
            width: double.infinity,
            padding: EdgeInsets.all(TvTokens.px(context, 20)),
            decoration: BoxDecoration(
              color: AppColors.elevatedSurface,
              borderRadius: AppRadius.large,
              border: Border.all(color: AppColors.border),
            ),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: <Widget>[
                Text(
                  'Mashhad Moves',
                  style: TextStyle(
                    color: AppColors.primaryGold,
                    fontSize: TvTokens.px(context, 18),
                    fontWeight: FontWeight.w700,
                    letterSpacing: 1,
                  ),
                ),
                SizedBox(height: TvTokens.px(context, 6)),
                Text(
                  'قصص... تتجاوز الشاشة',
                  style: TextStyle(
                    color: AppColors.secondaryText,
                    fontSize: TvTokens.px(context, 14),
                  ),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildFooterBanner() {
    return Padding(
      padding: EdgeInsets.symmetric(
        horizontal: TvTokens.px(context, TvTokens.overscanHorizontal),
        vertical: TvTokens.px(context, 16),
      ),
      child: ClipRRect(
        borderRadius: AppRadius.large,
        child: SizedBox(
          height: TvTokens.px(context, 210),
          child: Stack(
            fit: StackFit.expand,
            children: <Widget>[
              Image.asset(AppBranding.logo, fit: BoxFit.cover),
              DecoratedBox(
                decoration: BoxDecoration(
                  gradient: LinearGradient(
                    begin: Alignment.centerRight,
                    end: Alignment.centerLeft,
                    colors: <Color>[
                      AppColors.deepBlack.withValues(alpha: 0.85),
                      AppColors.deepBlack.withValues(alpha: 0.25),
                    ],
                  ),
                ),
              ),
              Positioned(
                left: TvTokens.px(context, 28),
                bottom: TvTokens.px(context, 24),
                child: Text(
                  'قصص... تتجاوز الشاشة',
                  style: TextStyle(
                    color: AppColors.champagneGold,
                    fontSize: TvTokens.px(context, 20),
                    fontWeight: FontWeight.w700,
                  ),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// Lightweight 16:9 still used by the TV details page.
class TvLandscapeStill extends StatelessWidget {
  const TvLandscapeStill({super.key, required this.imageUrl});

  final String imageUrl;

  @override
  Widget build(BuildContext context) {
    return ClipRRect(
      borderRadius: AppRadius.large,
      child: imageUrl.isEmpty
          ? Container(color: AppColors.elevatedSurface)
          : MyNetworkImage(
              imageUrl: imageUrl,
              fit: BoxFit.cover,
              width: double.infinity,
              height: double.infinity,
            ),
    );
  }
}
