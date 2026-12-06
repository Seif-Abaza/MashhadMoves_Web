/// Decides which playback path the app must use for a content URL.
///
/// The legacy path is a progressive MP4 (or an external/youtube URL). The
/// VideoPipeline path is an HLS master playlist, either a `.m3u8` URL served by
/// Laravel or an IPFS gateway URL. Both paths use `video_player`, but knowing
/// which one is active lets the player label quality correctly and show a
/// useful retry when HLS initialization fails.
enum PlaybackMode { current, videoPipeline }

class PlaybackSource {
  const PlaybackSource({
    required this.url,
    required this.mode,
    required this.isHls,
  });

  final String url;
  final PlaybackMode mode;
  final bool isHls;
}

PlaybackSource resolvePlaybackSource(
  String? url, {
  String? videoExtension,
  int? vpAssetId,
}) {
  final String clean = (url ?? '').trim();
  final String lower = clean.toLowerCase();
  final String extension = (videoExtension ?? '').toLowerCase().trim();
  final bool byExtension = extension == 'm3u8';
  // An explicit progressive extension wins over the pipeline hint: a
  // VideoPipeline asset may itself be a plain MP4 served by the gateway.
  final bool explicitProgressive = <String>[
    'mp4',
    'mov',
    'm4v',
    'webm',
  ].contains(extension);
  final bool byUrl =
      lower.endsWith('.m3u8') ||
      lower.contains('.m3u8?') ||
      lower.contains('/ipfs/');
  final bool isHls =
      clean.isNotEmpty &&
      !explicitProgressive &&
      (byExtension || byUrl || vpAssetId != null);

  return PlaybackSource(
    url: clean,
    mode: isHls ? PlaybackMode.videoPipeline : PlaybackMode.current,
    isHls: isHls,
  );
}
