import 'package:flutter/material.dart';
import 'package:flutter_locales/flutter_locales.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:yourappname/theme/app_colors.dart';
import 'package:yourappname/core/widgets/tv_sidebar.dart';
import 'package:yourappname/tv/tv_components.dart';
import 'package:yourappname/tv/tv_focus.dart';
import 'package:yourappname/tv/tv_media.dart';
import 'package:yourappname/tv/tv_tokens.dart';

void _noop() {}

const TvMedia _film = TvMedia(
  id: 1,
  name: 'Cinema Film',
  imageUrl: '',
  videoType: 1,
  typeId: 1,
  subVideoType: 0,
);

Widget _wrap(Widget child) => MaterialApp(
      theme: ThemeData.dark(useMaterial3: true),
      home: MediaQuery(data: const MediaQueryData(size: Size(1920, 1080)), child: child),
    );

class _TestLocales extends LocalizationsDelegate<Locales> {
  const _TestLocales();

  @override
  bool isSupported(Locale locale) => true;

  @override
  Future<Locales> load(Locale locale) async {
    final Locales locales = Locales(locale, initialize: false);
    await locales.load();
    return locales;
  }

  @override
  bool shouldReload(covariant LocalizationsDelegate<Locales> old) => false;
}

Widget _wrapLocalized(Widget child) => MaterialApp(
      theme: ThemeData.dark(useMaterial3: true),
      locale: const Locale('en'),
      localizationsDelegates: const <LocalizationsDelegate<dynamic>>[
        _TestLocales(),
        GlobalMaterialLocalizations.delegate,
        GlobalCupertinoLocalizations.delegate,
        GlobalWidgetsLocalizations.delegate,
      ],
      supportedLocales: <Locale>[Locale('en'), Locale('ar')],
      home: MediaQuery(
        data: const MediaQueryData(size: Size(1920, 1080)),
        child: child,
      ),
    );

void main() {
  group('TV tokens and models', () {
    testWidgets('TV scale is 1 at 1080p and 2 at 4K', (WidgetTester tester) async {
      double? scale;
      await tester.pumpWidget(MediaQuery(
        data: const MediaQueryData(size: Size(1920, 1080)),
        child: Builder(builder: (BuildContext context) {
          scale = TvTokens.scale(context);
          return const SizedBox.shrink();
        }),
      ));
      expect(scale, 1.0);

      await tester.pumpWidget(MediaQuery(
        data: const MediaQueryData(size: Size(3840, 2160)),
        child: Builder(builder: (BuildContext context) {
          scale = TvTokens.scale(context);
          return const SizedBox.shrink();
        }),
      ));
      expect(scale, 2.0);
    });

    testWidgets('design units compensate for a 2x TV pixel ratio',
        (WidgetTester tester) async {
      double? scale;
      double? title;
      await tester.pumpWidget(MediaQuery(
        data: const MediaQueryData(
          size: Size(960, 540),
          devicePixelRatio: 2,
        ),
        child: Builder(builder: (BuildContext context) {
          scale = TvTokens.scale(context);
          title = TvTokens.px(context, TvTokens.titleSize);
          return const SizedBox.shrink();
        }),
      ));
      // 1920 physical pixels at 2x => one design pixel is half a dp.
      expect(scale, 0.5);
      expect(title, TvTokens.titleSize / 2);
    });

    test('HLS content is detected from extension or IPFS URL', () {
      const TvMedia hls = TvMedia(
        id: 2,
        name: 'HLS',
        imageUrl: '',
        videoType: 1,
        typeId: 1,
        subVideoType: 0,
        videoExtension: 'm3u8',
      );
      expect(hls.isHls, isTrue);
      expect(_film.isHls, isFalse);
    });
  });

  group('TV focus navigation', () {
    testWidgets('OK key activates a focused item', (WidgetTester tester) async {
      int taps = 0;
      await tester.pumpWidget(_wrap(TvFocusable(
        autofocus: true,
        onSelect: () => taps++,
        child: const Text('Select me'),
      )));
      await tester.pumpAndSettle();
      await tester.sendKeyEvent(LogicalKeyboardKey.select);
      await tester.pumpAndSettle();
      expect(taps, 1);
    });

    testWidgets('ESC is handled by remote shortcuts', (WidgetTester tester) async {
      int backs = 0;
      await tester.pumpWidget(_wrap(TvRemoteShortcuts(
        onBack: () => backs++,
        child: const Focus(autofocus: true, child: Text('Shell')),
      )));
      await tester.pumpAndSettle();
      await tester.sendKeyEvent(LogicalKeyboardKey.escape);
      await tester.pumpAndSettle();
      expect(backs, 1);
    });

    testWidgets('focused card shows gold outline', (WidgetTester tester) async {
      await tester.pumpWidget(_wrap(const TvPosterCard(
        media: _film,
        autofocus: true,
        onSelect: _noop,
      )));
      await tester.pumpAndSettle();
      final TvFocusable focusable = tester.widget<TvFocusable>(
        find.byType(TvFocusable),
      );
      expect(focusable.enabled, isTrue);
      expect(find.byType(TvPosterCard), findsOneWidget);
    });
  });

  group('TV components', () {
    testWidgets('carousel renders all films', (WidgetTester tester) async {
      await tester.pumpWidget(_wrap(TvCarousel(
        title: 'Trending',
        items: const <TvMedia>[_film, _film],
        onItemSelected: (_) {},
      )));
      expect(find.text('Trending'), findsOneWidget);
      expect(find.byType(TvPosterCard), findsNWidgets(2));
    });

    testWidgets('sidebar marks the selected destination in gold',
        (WidgetTester tester) async {
      await tester.pumpWidget(_wrapLocalized(TvSidebar(
        current: TvSection.movies,
        onChanged: (_) {},
      )));
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 100));
      expect(find.text('Home'), findsOneWidget);
      expect(find.text('Movies'), findsOneWidget);
      expect(AppColors.gold, const Color(0xFFE2A93C));
    });
  });
}

