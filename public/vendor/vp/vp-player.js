/**
 * VideoPipeline player — vanilla JS, no build step, no CDN.
 *
 * Fetches the JSON manifest (/vp/manifest/{id}), then plays master.m3u8 via:
 *  - native HLS on Safari/iOS/TV browsers that support it directly,
 *  - hls.js (self-hosted, Apache-2.0) everywhere MSE is available,
 * with ABR and low-latency fast start (starts at the lowest rendition,
 * lets ABR ramp up), plus error recovery.
 *
 * Native apps should skip this file entirely and consume the manifest JSON
 * (ExoPlayer MediaItem / AVPlayer URL = master_url).
 */
window.VpPlayer = (function () {
    'use strict';

    // Start conservatively: hls.js ABR estimates begin around 800 kbps, so the
    // first segments come from the lowest rendition and ramp up quickly.
    // (Master playlists are ordered high -> low, so startLevel: 0 would start
    // at the HIGHEST rendition and hurt time-to-first-frame.)
    var HLS_START_LEVEL = -1;

    function recover(hls, data, video) {
        if (!hls) return;
        if (data.fatal) {
            switch (data.type) {
                case hls.ErrorTypes.NETWORK_ERROR:
                    // Temporary network issue — try to recover.
                    hls.startLoad();
                    break;
                case hls.ErrorTypes.MEDIA_ERROR:
                    hls.recoverMediaError();
                    break;
                default:
                    hls.destroy();
                    video.dispatchEvent(new CustomEvent('vp:fatal'));
            }
        }
    }

    function attachHls(video, manifest, sources) {
        var hls = new Hls({
            startLevel: HLS_START_LEVEL,
            abrEwmaDefaultEstimate: 800000,
            capLevelToPlayerSize: true
        });
        hls.loadSource(manifest.master_url);
        hls.attachMedia(video);
        hls.on(Hls.Events.ERROR, function (_e, data) { recover(hls, data, video); });
        sources.hls = hls;
        return hls;
    }

    function mount(videoId, manifestUrl) {
        var video = document.getElementById(videoId);
        if (!video) return null;

        fetch(manifestUrl, { headers: { Accept: 'application/json' } })
            .then(function (r) {
                if (!r.ok) throw new Error('manifest ' + r.status);
                return r.json();
            })
            .then(function (manifest) {
                var sources = { hls: null };

                var canNative = video.canPlayType('application/vnd.apple.mpegurl');
                var mse = window.MediaSource || window.WebKitMediaSource;

                if (window.Hls && Hls.isSupported() && mse && !/iPhone|iPad|iPod/.test(navigator.userAgent)) {
                    attachHls(video, manifest, sources);
                } else if (canNative) {
                    // Safari / iOS / TV browser: native HLS.
                    video.src = manifest.master_url;
                } else {
                    video.dispatchEvent(new CustomEvent('vp:unsupported'));
                    return;
                }

                // manifest.thumbnails.vtt is available for hosts that render
                // their own seek-preview UI; the bare player keeps no overlay.

                video.addEventListener('vp:fatal', function () {
                    video.dispatchEvent(new CustomEvent('vp:error'));
                });

                video._vpSources = sources;
                video._vpManifest = manifest;
                video.dispatchEvent(new CustomEvent('vp:ready', { detail: manifest }));
            })
            .catch(function (err) {
                console.error('[vp-player] failed to load manifest:', err);
                video.dispatchEvent(new CustomEvent('vp:error', { detail: err }));
            });

        return video;
    }

    function parseTs(ts) {
        var p = ts.split(':');
        var s = parseFloat(p[2] || '0');
        return (parseFloat(p[0]) * 3600) + (parseFloat(p[1] || '0') * 60) + s;
    }

    function unmount(videoId) {
        var video = document.getElementById(videoId);
        if (video && video._vpSources && video._vpSources.hls) {
            video._vpSources.hls.destroy();
        }
    }

    return { mount: mount, unmount: unmount, parseTs: parseTs };
})();
