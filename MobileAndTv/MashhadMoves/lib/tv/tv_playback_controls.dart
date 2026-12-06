import 'package:flutter/material.dart';
import 'package:flutter_locales/flutter_locales.dart';

import '../theme/app_colors.dart';
import '../theme/app_radius.dart';
import 'tv_focus.dart';
import 'tv_tokens.dart';

/// Remote-friendly playback bar overlaid on the video surface for TV.
class TvPlaybackControls extends StatelessWidget {
  const TvPlaybackControls({
    super.key,
    required this.isPlaying,
    required this.position,
    required this.duration,
    required this.onTogglePlay,
    required this.onSeek,
  });

  final bool isPlaying;
  final Duration position;
  final Duration duration;
  final VoidCallback onTogglePlay;
  final ValueChanged<Duration> onSeek;

  static String _label(Duration d) {
    final int minutes = d.inMinutes.remainder(60);
    final int seconds = d.inSeconds.remainder(60);
    return '${d.inHours > 0 ? '${d.inHours}:' : ''}'
        '${minutes.toString().padLeft(2, '0')}:${seconds.toString().padLeft(2, '0')}';
  }

  @override
  Widget build(BuildContext context) {
    final double max = duration.inMilliseconds.toDouble();
    final double value = max <= 0
        ? 0
        : position.inMilliseconds.clamp(0, duration.inMilliseconds).toDouble();

    return Container(
      margin: EdgeInsets.all(TvTokens.px(context, 32)),
      padding: EdgeInsets.symmetric(
        horizontal: TvTokens.px(context, 24),
        vertical: TvTokens.px(context, 16),
      ),
      decoration: BoxDecoration(
        color: AppColors.deepBlack.withValues(alpha: 0.82),
        borderRadius: AppRadius.medium,
        border: Border.all(color: AppColors.border),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: <Widget>[
          TvFocusable(
            onSelect: onTogglePlay,
            child: Icon(
              isPlaying ? Icons.pause_circle : Icons.play_circle,
              color: AppColors.primaryGold,
              size: TvTokens.px(context, 44),
            ),
          ),
          SizedBox(width: TvTokens.px(context, 20)),
          Text(
            _label(position),
            style: TextStyle(
              color: AppColors.secondaryText,
              fontSize: TvTokens.px(context, TvTokens.captionSize),
            ),
          ),
          SizedBox(
            width: TvTokens.px(context, 420),
            child: Slider(
              value: value,
              max: max <= 0 ? 1 : max,
              onChanged: (double v) => onSeek(Duration(milliseconds: v.round())),
              activeColor: AppColors.primaryGold,
              inactiveColor: AppColors.border,
            ),
          ),
          Text(
            _label(duration),
            style: TextStyle(
              color: AppColors.secondaryText,
              fontSize: TvTokens.px(context, TvTokens.captionSize),
            ),
          ),
          SizedBox(width: TvTokens.px(context, 16)),
          LocaleText(
            'tv_playback_hint',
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
