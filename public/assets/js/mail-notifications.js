/*
 * Global internal-mail notifications for the Admin Panel and Producer Portal.
 *
 * Loaded by both layouts on every authenticated page (the mail page itself is
 * skipped — it runs its own listener). Shows the header unread badge and, when
 * a new mail arrives, plays the message sound and raises a browser/toast
 * notification. Works over Echo (Reverb) with a polling fallback.
 */
(function () {
    'use strict';

    var cfg = window.MailNotifyConfig || {};

    function boot() {
        if (!cfg.unread || document.getElementById('mail-app')) {
            return;
        }

        var lastUnread = null;
        var muted = false;
        var audio = null;

        function playSound() {
            if (muted) {
                return;
            }
            try {
                if (!audio) {
                    audio = new Audio(cfg.sound || '/assets/sound/message.mp3');
                    audio.preload = 'auto';
                }
                audio.currentTime = 0;
                var promise = audio.play();
                if (promise && promise.catch) {
                    promise.catch(function () {
                        // Autoplay is blocked until the user interacts with the page.
                    });
                }
            } catch (error) {
                // Sound is optional.
            }
        }

        function notify(title, body) {
            if ('Notification' in window && window.Notification.permission === 'granted') {
                try {
                    new window.Notification(title, { body: body });
                    return;
                } catch (error) {
                    // Fall through to toastr.
                }
            }
            if (window.toastr) {
                window.toastr.info(title + (body ? ': ' + body : ''));
            }
        }

        function setBadge(count) {
            var badge = document.querySelector('[data-mail-unread]');
            if (!badge) {
                return;
            }
            badge.textContent = count > 0 ? String(count) : '';
            badge.style.display = count > 0 ? '' : 'none';
        }

        function loadSettings() {
            if (!cfg.settings) {
                return;
            }
            fetch(cfg.settings, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin'
            })
                .then(function (response) {
                    return response.json();
                })
                .then(function (data) {
                    muted = !!(data.settings && data.settings.muted);
                })
                .catch(function () {
                    // Defaults are fine.
                });
        }

        function checkUnread() {
            fetch(cfg.unread, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin'
            })
                .then(function (response) {
                    return response.json();
                })
                .then(function (data) {
                    var count = Number(data.unread || 0);
                    setBadge(count);

                    if (lastUnread !== null && count > lastUnread) {
                        playSound();
                        notify(cfg.labels.new_mail, cfg.labels.you_have_new_mail);
                    }
                    lastUnread = count;
                })
                .catch(function () {
                    // Silent: the next tick retries.
                });
        }

        function connectEcho() {
            if (!window.Echo || !cfg.user) {
                return;
            }
            try {
                window.Echo.private('mail.' + cfg.user.type + '.' + cfg.user.id)
                    .listen('App\\Events\\MailReceived', function (event) {
                        playSound();
                        notify(event.sender_name || cfg.labels.new_mail, event.subject || '');
                        checkUnread();
                    });
            } catch (error) {
                // Polling fallback keeps notifications alive when Reverb is down.
            }
        }

        loadSettings();
        checkUnread();
        connectEcho();
        window.setInterval(checkUnread, 15000);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();
