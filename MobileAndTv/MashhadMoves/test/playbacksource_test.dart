import 'package:flutter_test/flutter_test.dart';
import 'package:yourappname/utils/playbacksource.dart';

void main() {
  group('resolvePlaybackSource', () {
    test('legacy progressive URL uses the current mode', () {
      final source = resolvePlaybackSource(
        'https://example.com/video.mp4',
        videoExtension: 'mp4',
      );
      expect(source.mode, PlaybackMode.current);
      expect(source.isHls, isFalse);
      expect(source.url, 'https://example.com/video.mp4');
    });

    test('m3u8 URL uses the VideoPipeline HLS mode', () {
      final source = resolvePlaybackSource(
        ' https://192.168.1.7/storage/app/public/content/master.m3u8 ',
      );
      expect(source.mode, PlaybackMode.videoPipeline);
      expect(source.isHls, isTrue);
      expect(source.url, startsWith('https://'));
    });

    test('IPFS gateway URL and vp_asset_id are recognized as HLS', () {
      expect(
        resolvePlaybackSource('https://192.168.1.7/ipfs/bafy...').isHls,
        isTrue,
      );
      expect(
        resolvePlaybackSource('https://example.com/video', vpAssetId: 12).mode,
        PlaybackMode.videoPipeline,
      );
    });

    test('explicit progressive extension wins over a pipeline asset id', () {
      final source = resolvePlaybackSource(
        'https://192.168.1.7/ipfs/bafy/video.mp4',
        videoExtension: 'mp4',
        vpAssetId: 12,
      );
      expect(source.mode, PlaybackMode.current);
      expect(source.isHls, isFalse);
    });

    test('uppercase extension and query strings are handled', () {
      expect(
        resolvePlaybackSource('https://example.com/MASTER.M3U8?token=1').isHls,
        isTrue,
      );
      expect(
        resolvePlaybackSource(
          'https://example.com/v',
          videoExtension: 'M3U8',
        ).mode,
        PlaybackMode.videoPipeline,
      );
    });

    test('empty URL stays in the current mode', () {
      final source = resolvePlaybackSource(null);
      expect(source.url, isEmpty);
      expect(source.mode, PlaybackMode.current);
      expect(source.isHls, isFalse);
    });
  });
}
