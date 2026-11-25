import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../theme/app_colors.dart';
import '../theme/app_radius.dart';
import 'tv_tokens.dart';

/// Gold focus/glow with a slight scale — the universal TV focus language.
class TvFocusable extends StatefulWidget {
  const TvFocusable({
    super.key,
    required this.child,
    this.onSelect,
    this.selected = false,
    this.enabled = true,
    this.autofocus = false,
    this.focusNode,
    this.focusScale = 1.03,
    this.onFocusChange,
    this.onKeyEvent,
  });

  final Widget child;
  final VoidCallback? onSelect;
  final bool selected;
  final bool enabled;
  final bool autofocus;
  final FocusNode? focusNode;

  /// Scale applied while focused. Sidebars usually pass 1.0 to avoid jitter.
  final double focusScale;

  /// Notifies callers when focus enters or leaves this target.
  final ValueChanged<bool>? onFocusChange;

  /// Lets composite targets (for example a hero carousel) consume D-pad keys.
  final KeyEventResult Function(FocusNode node, KeyEvent event)? onKeyEvent;

  @override
  State<TvFocusable> createState() => _TvFocusableState();
}

class _TvFocusableState extends State<TvFocusable> {
  late final FocusNode _node;
  bool _focused = false;

  @override
  void initState() {
    super.initState();
    _node = widget.focusNode ?? FocusNode();
    _node.addListener(_onFocusChanged);
  }

  void _onFocusChanged() {
    if (!mounted) return;
    final bool focused = _node.hasFocus;
    setState(() => _focused = focused);
    widget.onFocusChange?.call(focused);
    if (focused) {
      // Keep the focused card visible inside horizontal carousels.
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (!mounted || !_node.hasFocus) return;
        Scrollable.ensureVisible(
          context,
          alignment: 0.5,
          duration: const Duration(milliseconds: 220),
          curve: Curves.easeOutCubic,
        );
      });
    }
  }

  @override
  void dispose() {
    _node.removeListener(_onFocusChanged);
    if (widget.focusNode == null) _node.dispose();
    super.dispose();
  }

  void _activate() {
    if (widget.enabled) widget.onSelect?.call();
  }

  @override
  Widget build(BuildContext context) {
    final bool active = _focused || widget.selected;
    return Focus(
      focusNode: _node,
      autofocus: widget.autofocus,
      onKeyEvent: (FocusNode node, KeyEvent event) {
        final KeyEventResult? custom = widget.onKeyEvent?.call(node, event);
        if (custom == KeyEventResult.handled) return KeyEventResult.handled;
        if (event is! KeyDownEvent) return KeyEventResult.ignored;
        if (event.logicalKey == LogicalKeyboardKey.select ||
            event.logicalKey == LogicalKeyboardKey.enter ||
            event.logicalKey == LogicalKeyboardKey.space) {
          _activate();
          return KeyEventResult.handled;
        }
        return KeyEventResult.ignored;
      },
      child: GestureDetector(
        onTap: widget.enabled ? widget.onSelect : null,
        child: AnimatedScale(
          scale: _focused ? widget.focusScale : 1.0,
          duration: const Duration(milliseconds: 160),
          curve: Curves.easeOut,
          child: AnimatedContainer(
            duration: const Duration(milliseconds: 160),
            decoration: BoxDecoration(
              borderRadius: AppRadius.medium,
              border: Border.all(
                color: active ? AppColors.primaryGold : AppColors.transparent,
                width: _focused ? 3 : (widget.selected ? 2 : 0),
              ),
              boxShadow: _focused
                  ? const <BoxShadow>[
                      BoxShadow(
                        color: AppColors.goldScrim,
                        blurRadius: 18,
                        spreadRadius: 2,
                      ),
                    ]
                  : const <BoxShadow>[],
            ),
            padding: active ? const EdgeInsets.all(6) : const EdgeInsets.all(8),
            child: Opacity(
              opacity: widget.enabled ? 1 : 0.4,
              child: widget.child,
            ),
          ),
        ),
      ),
    );
  }
}

/// Shell-level remote shortcuts: D-pad uses default focus traversal,
/// OK is handled by [TvFocusable], Back/Play-Pause are handled here.
class TvRemoteShortcuts extends StatelessWidget {
  const TvRemoteShortcuts({
    super.key,
    required this.child,
    this.onBack,
    this.onPlayPause,
  });

  final Widget child;
  final VoidCallback? onBack;
  final VoidCallback? onPlayPause;

  @override
  Widget build(BuildContext context) {
    return CallbackShortcuts(
      bindings: <ShortcutActivator, VoidCallback>{
        const SingleActivator(LogicalKeyboardKey.escape): () => onBack?.call(),
        const SingleActivator(LogicalKeyboardKey.goBack): () => onBack?.call(),
        const SingleActivator(LogicalKeyboardKey.browserBack): () => onBack?.call(),
        const SingleActivator(LogicalKeyboardKey.mediaPlayPause): () =>
            onPlayPause?.call(),
      },
      child: FocusTraversalGroup(
        policy: OrderedTraversalPolicy(),
        child: child,
      ),
    );
  }
}

/// Suggests the first focus target when a TV screen appears.
class TvInitialFocus extends StatefulWidget {
  const TvInitialFocus({super.key, required this.child});

  final Widget child;

  @override
  State<TvInitialFocus> createState() => _TvInitialFocusState();
}

class _TvInitialFocusState extends State<TvInitialFocus> {
  final FocusNode _node = FocusNode();

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) _node.requestFocus();
    });
  }

  @override
  void dispose() {
    _node.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => Focus(
        focusNode: _node,
        child: widget.child,
      );
}

/// Minimum tap/target size helper for TV controls.
SizedBox tvTarget(BuildContext context, Widget child) => SizedBox(
      width: TvTokens.px(context, TvTokens.focusTarget),
      height: TvTokens.px(context, TvTokens.focusTarget),
      child: child,
    );
