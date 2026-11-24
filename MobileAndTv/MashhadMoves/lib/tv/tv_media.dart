import '../model/sectionbannermodel.dart' as banner;
import '../model/sectionlistmodel.dart' as section;
import '../utils/constant.dart';

/// TV-agnostic view model built from the existing API result models.
class TvMedia {
  const TvMedia({
    required this.id,
    required this.name,
    required this.imageUrl,
    required this.videoType,
    required this.typeId,
    required this.subVideoType,
    this.description = '',
    this.videoUrl = '',
    this.videoExtension = '',
    this.trailerUrl = '',
    this.isPremium = false,
    this.isRent = false,
    this.stopTime = 0,
  });

  final int id;
  final String name;
  final String imageUrl;
  final int videoType;
  final int typeId;
  final int subVideoType;
  final String description;
  final String videoUrl;
  final String videoExtension;
  final String trailerUrl;
  final bool isPremium;
  final bool isRent;
  final int stopTime;

  bool get isHls =>
      videoExtension.toLowerCase() == 'm3u8' ||
      videoUrl.toLowerCase().contains('.m3u8') ||
      videoUrl.contains('/ipfs/');

  static String _image(String? landscape, String? thumbnail) {
    for (final String? candidate in <String?>[landscape, thumbnail]) {
      if (candidate != null && candidate.isNotEmpty && !candidate.contains('no_img')) {
        return candidate;
      }
    }
    return '';
  }

  factory TvMedia.fromSection(section.Datum d) => TvMedia(
        id: d.id ?? 0,
        name: d.name ?? '',
        imageUrl: _image(d.landscape, d.thumbnail),
        videoType: d.videoType ?? 0,
        typeId: d.typeId ?? 0,
        subVideoType: d.subVideoType ?? 0,
        description: d.description ?? '',
        videoUrl: d.video320 ?? '',
        videoExtension: d.videoExtension ?? '',
        trailerUrl: d.trailerUrl ?? '',
        isPremium: (d.isPremium ?? 0) == 1,
        isRent: (d.isRent ?? 0) == 1,
        stopTime: d.stopTime ?? 0,
      );

  factory TvMedia.fromBanner(banner.Result b) => TvMedia(
        id: b.id ?? 0,
        name: b.name ?? '',
        imageUrl: _image(b.landscape, b.thumbnail),
        videoType: b.videoType ?? 0,
        typeId: b.typeId ?? 0,
        subVideoType: b.subVideoType ?? 0,
        description: b.description ?? '',
        videoUrl: b.video320 ?? '',
        videoExtension: b.videoExtension ?? '',
        trailerUrl: b.trailerUrl ?? '',
        isPremium: (b.isPremium ?? 0) == 1,
        isRent: (b.isRent ?? 0) == 1,
      );

  bool get isShort => videoType == Constant.shortsContentType;
}
