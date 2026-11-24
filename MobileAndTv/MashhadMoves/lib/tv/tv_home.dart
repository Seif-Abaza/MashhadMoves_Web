import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../model/playermodel.dart';
import '../model/sectionlistmodel.dart' as sectmodel;
import '../provider/homeprovider.dart';
import '../provider/sectiondataprovider.dart' as sect;
import '../theme/app_colors.dart';
import '../theme/app_radius.dart';
import '../utils/utils.dart';
import 'tv_components.dart';
import 'tv_details.dart';
import 'tv_focus.dart';
import 'tv_media.dart';
import 'tv_profile_picker.dart';
import 'tv_search.dart';
import 'tv_tokens.dart';

/// Dedicated 16:9 TV home — vertical sidebar, cinematic hero and carousels.
class TvHome extends StatefulWidget {
  const TvHome({super.key});

  @override
  State<TvHome> createState() => _TvHomeState();
}

class _TvHomeState extends State<TvHome> {
  static const List<String> _navItems = <String>[
    'Home',
    'Search',
    'My List',
    'Profiles',
  ];

  int _navIndex = 0;
  int _tabIndex = 0;
  final ScrollController _scrollController = ScrollController();

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  Future<void> _load() async {
    final HomeProvider home = context.read<HomeProvider>();
    final sect.SectionDataProvider section = context.read<sect.SectionDataProvider>();
    await home.getSectionType();
    if (!mounted) return;
    await Future.wait<void>(<Future<void>>[
      section.getSectionBanner('0', '1'),
      section.getSectionList('0', '1', 1),
    ]);
    if (mounted && _scrollController.hasClients) {
      _scrollController.jumpTo(0);
    }
  }

  Future<void> _selectTab(int index) async {
    final HomeProvider home = context.read<HomeProvider>();
    final sect.SectionDataProvider section = context.read<sect.SectionDataProvider>();
    final List<dynamic>? types = home.sectionTypeModel.result;
    if (index == _tabIndex || types == null || index >= types.length) return;
    setState(() => _tabIndex = index);
    home.setSelectedTab(index);
    section.setTabPosition(index);
    final String tabId = index == 0 ? '0' : (types[index].id ?? 0).toString();
    final String type = index == 0 ? '1' : '2';
    await Future.wait<void>(<Future<void>>[
      section.getSectionBanner(tabId, type),
      section.getSectionList(tabId, type, 1),
    ]);
  }

  List<TvMedia> _allMedia(sect.SectionDataProvider section) {
    final List<TvMedia> all = <TvMedia>[];
    for (final sectmodel.Result row in section.sectionList ?? <sectmodel.Result>[]) {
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

  void _onNav(int index) {
    setState(() => _navIndex = index);
    if (index == 1) {
      Navigator.of(context).push(MaterialPageRoute<void>(
        builder: (_) => TvSearchScreen(
          items: _allMedia(context.read<sect.SectionDataProvider>()),
          onSelected: _openDetails,
        ),
      ));
    } else if (index == 2) {
      Navigator.of(context).push(MaterialPageRoute<void>(
        builder: (_) => const TvEmptyStateScreen(),
      ));
    } else if (index == 3) {
      Navigator.of(context).push(MaterialPageRoute<void>(
        builder: (_) => TvProfilePicker(
          profiles: const <String>['Main Profile', 'Kids', 'Guest'],
          onSelected: (_) => Navigator.of(context).maybePop(),
        ),
      ));
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: AppColors.deepBlack,
      body: TvRemoteShortcuts(
        onBack: () => Navigator.of(context).maybePop(),
        child: SafeArea(
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: <Widget>[
              TvNavigationSidebar(
                items: _navItems,
                selectedIndex: _navIndex,
                onSelect: _onNav,
              ),
              Expanded(
                child: Consumer2<HomeProvider, sect.SectionDataProvider>(
                  builder: (BuildContext context, HomeProvider home,
                      sect.SectionDataProvider section, _) {
                    final List<TvMedia> banners = section.sectionBannerModel.result
                            ?.map(TvMedia.fromBanner)
                            .toList() ??
                        <TvMedia>[];
                    final TvMedia? hero = banners.isEmpty ? null : banners.first;
                    return SingleChildScrollView(
                      controller: _scrollController,
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.stretch,
                        children: <Widget>[
                          if (hero != null)
                            Padding(
                              padding: EdgeInsets.all(
                                TvTokens.px(context, TvTokens.overscanHorizontal),
                              ),
                              child: TvHeroBanner(
                                media: hero,
                                onPlay: () => _play(hero),
                              ),
                            ),
                          _buildTabs(home),
                          if (section.loadingBanner || section.loadingSection)
                            Padding(
                              padding: EdgeInsets.all(
                                TvTokens.px(context, TvTokens.overscanHorizontal),
                              ),
                              child: LinearProgressIndicator(
                                color: AppColors.primaryGold,
                                backgroundColor: AppColors.elevatedSurface,
                              ),
                            ),
                          for (final sectmodel.Result row
                              in section.sectionList ?? <sectmodel.Result>[])
                            TvCarousel(
                              title: row.title ?? 'Featured',
                              items: (row.data ?? <dynamic>[])
                                  .map((dynamic d) => TvMedia.fromSection(d as dynamic))
                                  .toList(),
                              onItemSelected: _openDetails,
                            ),
                          SizedBox(height: TvTokens.px(context, 80)),
                        ],
                      ),
                    );
                  },
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _buildTabs(HomeProvider home) {
    final List<dynamic> types = home.sectionTypeModel.result ?? <dynamic>[];
    if (types.isEmpty) return const SizedBox.shrink();
    return SizedBox(
      height: TvTokens.px(context, 64),
      child: ListView.separated(
        scrollDirection: Axis.horizontal,
        padding: EdgeInsets.symmetric(
          horizontal: TvTokens.px(context, TvTokens.overscanHorizontal),
        ),
        itemCount: types.length,
        separatorBuilder: (_, _) => SizedBox(width: TvTokens.px(context, 12)),
        itemBuilder: (BuildContext context, int index) => TvFocusable(
          selected: index == _tabIndex,
          onSelect: () => _selectTab(index),
          child: Padding(
            padding: EdgeInsets.symmetric(
              horizontal: TvTokens.px(context, 20),
              vertical: TvTokens.px(context, 10),
            ),
            child: Text(
              (types[index].name ?? '').toString(),
              style: TextStyle(
                color: index == _tabIndex
                    ? AppColors.primaryGold
                    : AppColors.secondaryText,
                fontSize: TvTokens.px(context, TvTokens.captionSize + 2),
                fontWeight:
                    index == _tabIndex ? FontWeight.w700 : FontWeight.w500,
              ),
            ),
          ),
        ),
      ),
    );
  }
}

/// Simple "My List" placeholder kept in the TV visual language.
class TvEmptyStateScreen extends StatelessWidget {
  const TvEmptyStateScreen({super.key});

  @override
  Widget build(BuildContext context) => Scaffold(
        backgroundColor: AppColors.deepBlack,
        body: TvRemoteShortcuts(
          onBack: () => Navigator.of(context).maybePop(),
          child: Center(
            child: Container(
              padding: EdgeInsets.all(TvTokens.px(context, 40)),
              decoration: BoxDecoration(
                color: AppColors.elevatedSurface,
                borderRadius: AppRadius.large,
                border: Border.all(color: AppColors.border),
              ),
              child: Text(
                'Your list is empty — add films from any poster.',
                style: TextStyle(
                  color: AppColors.secondaryText,
                  fontSize: TvTokens.px(context, TvTokens.bodySize),
                ),
              ),
            ),
          ),
        ),
      );
}
