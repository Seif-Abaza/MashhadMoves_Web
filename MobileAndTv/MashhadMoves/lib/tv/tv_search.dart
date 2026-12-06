import 'package:flutter/material.dart';
import 'package:flutter_locales/flutter_locales.dart';

import '../theme/app_colors.dart';
import '../theme/app_radius.dart';
import '../theme/app_typography.dart';
import 'tv_components.dart';
import 'tv_focus.dart';
import 'tv_media.dart';
import 'tv_tokens.dart';

/// TV search: autofocused field plus a focusable result grid.
class TvSearchScreen extends StatefulWidget {
  const TvSearchScreen({super.key, required this.items, required this.onSelected});

  final List<TvMedia> items;
  final ValueChanged<TvMedia> onSelected;

  @override
  State<TvSearchScreen> createState() => _TvSearchScreenState();
}

class _TvSearchScreenState extends State<TvSearchScreen> {
  final TextEditingController _controller = TextEditingController();
  final FocusNode _field = FocusNode();

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) _field.requestFocus();
    });
  }

  @override
  void dispose() {
    _controller.dispose();
    _field.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final String query = _controller.text.trim().toLowerCase();
    final List<TvMedia> results = query.isEmpty
        ? widget.items
        : widget.items
            .where((TvMedia m) => m.name.toLowerCase().contains(query))
            .toList();

    return Scaffold(
      backgroundColor: AppColors.deepBlack,
      body: TvRemoteShortcuts(
        onBack: () => Navigator.of(context).maybePop(),
        child: SafeArea(
          child: Padding(
            padding: EdgeInsets.all(TvTokens.px(context, TvTokens.overscanHorizontal)),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: <Widget>[
                TextField(
                  controller: _controller,
                  focusNode: _field,
                  autofocus: true,
                  onChanged: (_) => setState(() {}),
                  style: TextStyle(
                    color: AppColors.primaryText,
                    fontSize: TvTokens.px(context, TvTokens.subtitleSize),
                  ),
                  decoration: InputDecoration(
                    hintText: Locales.string(context, 'search_here'),
                    hintStyle: TextStyle(color: AppColors.mutedText),
                    prefixIcon: const Icon(Icons.search, color: AppColors.primaryGold),
                    border: OutlineInputBorder(borderRadius: AppRadius.medium),
                    focusedBorder: OutlineInputBorder(
                      borderRadius: AppRadius.medium,
                      borderSide: const BorderSide(
                        color: AppColors.primaryGold,
                        width: 2,
                      ),
                    ),
                  ),
                ),
                SizedBox(height: TvTokens.px(context, 24)),
                Text(
                  '${results.length} ${Locales.string(context, 'results_count')}',
                  style: AppTypography.build(
                    primary: AppColors.secondaryText,
                    secondary: AppColors.secondaryText,
                    muted: AppColors.mutedText,
                  ).bodyMedium,
                ),
                SizedBox(height: TvTokens.px(context, 16)),
                Expanded(
                  child: results.isEmpty
                      ? TvEmptyState(
                          message: Locales.string(context, 'no_data_found'),
                        )
                      : GridView.builder(
                          gridDelegate: SliverGridDelegateWithFixedCrossAxisCount(
                            crossAxisCount: 5,
                            crossAxisSpacing: TvTokens.px(context, 16),
                            mainAxisSpacing: TvTokens.px(context, 16),
                            childAspectRatio: 0.72,
                          ),
                          itemCount: results.length,
                          itemBuilder: (BuildContext context, int index) =>
                              TvPosterCard(
                            media: results[index],
                            autofocus: index == 0,
                            onSelect: () => widget.onSelected(results[index]),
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
}

/// Lightweight TV empty state (uses the same design tokens as CinematicEmptyState).
class TvEmptyState extends StatelessWidget {
  const TvEmptyState({super.key, required this.message});

  final String message;

  @override
  Widget build(BuildContext context) => Center(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: <Widget>[
            Icon(Icons.search_off, size: TvTokens.px(context, 64),
                color: AppColors.secondaryGold),
            SizedBox(height: TvTokens.px(context, 16)),
            Text(
              message,
              style: TextStyle(
                color: AppColors.secondaryText,
                fontSize: TvTokens.px(context, TvTokens.bodySize),
              ),
            ),
          ],
        ),
      );
}
