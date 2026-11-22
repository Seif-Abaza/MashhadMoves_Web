{{--
    VideoPipeline player (Blade component).
    Usage is documented in README.md (components are registered as
    videopipeline-player). Keep Blade/component syntax out of this comment:
    it is parsed even though the comment is not rendered.

    Self-hosted hls.js (Apache-2.0) — vendored at public/vendor/vp/hls.min.js
    (published via `php artisan vendor:publish --tag=videopipeline-assets`).
    Safari/iOS uses native HLS automatically (hls.js only where MSE exists).
    Works on desktop, mobile and TV browsers (Tizen / webOS / Android TV).
--}}
@props(['assetId'])

<div id="vp-player-{{ $assetId }}" class="vp-player" data-asset="{{ $assetId }}">
    <video id="vp-video-{{ $assetId }}" class="vp-video" controls playsinline preload="metadata"></video>
</div>

@once
    <script src="{{ config('videopipeline.player.hls_js', '/vendor/vp/hls.min.js') }}"></script>
    <script src="{{ asset('vendor/vp/vp-player.js') }}"></script>
@endonce

<script>
    document.addEventListener('DOMContentLoaded', function () {
        VpPlayer.mount('vp-video-{{ $assetId }}', '/vp/manifest/{{ $assetId }}');
    });
</script>
