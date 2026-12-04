(function ($, window, document) {
    'use strict';

    if (!$) {
        return;
    }

    var state = {
        portal: 'admin',
        conversationId: 0,
        channel: '',
        currentUserId: 0,
        pollUrl: '',
        unreadUrl: '',
        seed: [],
        lastId: 0,
        echoChannel: null,
        pollTimer: null,
        audio: null,
        audioUnlocked: false,
        objectUrls: [],
        composer: null
    };

    // Chatty schedules its tag chain with window.setTimeout. Track those timer
    // ids so a re-render can cancel the previous chain instead of interleaving.
    var chattyTimers = [];
    var originalSetTimeout = window.setTimeout;
    window.setTimeout = function (fn, delay) {
        var id = originalSetTimeout.apply(window, arguments);
        if (fn && fn.name === 'nextTag') {
            chattyTimers.push(id);
        }
        return id;
    };

    function clearChattyTimers() {
        $.each(chattyTimers, function (_, id) {
            window.clearTimeout(id);
        });
        chattyTimers = [];
    }

    function escapeHtml(value) {
        return String(value == null ? '' : value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function csrfToken() {
        return escapeHtml($('meta[name="csrf-token"]').attr('content') || '');
    }

    function bodyForDisplay(message) {
        // Server-rendered seed bodies are already escaped by Blade.
        // Live Echo/poll bodies are plain text and must be escaped here.
        return message.body_escaped === true ? message.body : escapeHtml(message.body);
    }

    function previewType(mime, fallback) {
        if (fallback) {
            return fallback;
        }
        var type = String(mime || '');
        if (type.indexOf('image/') === 0) {
            return 'image';
        }
        if (type.indexOf('audio/') === 0) {
            return 'audio';
        }
        if (type.indexOf('video/') === 0) {
            return 'video';
        }
        return 'file';
    }

    function attachmentHtml(attachment) {
        if (!attachment || !attachment.download_url) {
            return '';
        }

        var url = escapeHtml(attachment.download_url);
        var name = escapeHtml(attachment.original_name || 'attachment');
        var kind = previewType(attachment.mime, attachment.preview_type);
        var tag = '<a class="message-attachment" href="' + url + '" target="_blank" rel="noopener">';

        if (kind === 'image') {
            return tag + '<img src="' + url + '" alt="' + name + '"><span>' + name + '</span></a>';
        }
        if (kind === 'audio') {
            return tag + '<audio controls src="' + url + '"></audio><span>' + name + '</span></a>';
        }
        if (kind === 'video') {
            return tag + '<video controls src="' + url + '"></video><span>' + name + '</span></a>';
        }

        return tag + '<i class="fa-solid fa-paperclip"></i> ' + name + '</a>';
    }

    function messageTag(message) {
        var parts = [];
        var who = message.sender_type === state.portal
            ? 'You'
            : escapeHtml(message.sender_name || (message.sender_type === 'admin' ? 'Admin' : 'Producer'));

        parts.push('<small class="message-meta">' + who + '</small>');
        parts.push(bodyForDisplay(message));

        if (message.attachments && message.attachments.length) {
            $.each(message.attachments, function (_, attachment) {
                var html = attachmentHtml(attachment);
                if (html) {
                    parts.push('<div class="message-attachment-item">' + html + '</div>');
                }
            });
        } else if (message.attachment_count) {
            parts.push('<small class="message-meta">' + escapeHtml(message.attachment_count) + ' attachment(s)</small>');
        }

        if (message.sender_type !== state.portal) {
            parts.push('<small class="message-meta read-status" data-message-id="' + escapeHtml(message.id) + '">' +
                (message.is_read ? escapeHtml('Read') : escapeHtml('Unread')) + '</small>');
        }

        // Chatty treats 0 as falsy and falls back to 1000ms, so use 1ms.
        return {
            type: 'msg',
            'chat-msg': parts.join('<br>'),
            delay: 1
        };
    }

    function alignBubbles() {
        $('#chat .chat-response').each(function (index) {
            var message = state.seed[index];
            if (!message) {
                return;
            }
            if (message.sender_type === state.portal) {
                $(this).removeClass('robot').addClass('user');
            } else {
                $(this).removeClass('user').addClass('robot');
            }
        });
    }

    function renderThread() {
        if (typeof Chat === 'undefined' || !Chat.start) {
            return;
        }

        clearChattyTimers();
        var tags = $.map(state.seed, messageTag);
        Chat.start($('#chat-context'), tags);
        alignBubbles();
        injectComposer();
        bindComposer();
    }

    function injectComposer() {
        var control = $('#ui-control');
        if (control.length && state.composer && state.composer.length) {
            // Append a fresh clone each render. The original stays detached, so
            // Chatty's context.empty() can never destroy the composer.
            control.append(state.composer.clone());
        }
    }

    function bindComposer() {
        var submit = $('#ui-submit');
        var input = $('#response-text');

        submit.off('click.messaging').on('click.messaging', function (event) {
            event.preventDefault();
            event.stopImmediatePropagation();
            sendFromComposer();
        });

        input.off('keydown.messaging').on('keydown.messaging', function (event) {
            if (event.which === 13) {
                event.preventDefault();
                event.stopImmediatePropagation();
                sendFromComposer();
            }
        });

        input.trigger('focus');

        $('input[data-messaging-files]').each(function () {
            var $input = $(this);
            if (!$input.data('messaging-initialized')) {
                $input.data('messaging-initialized', true);
                if ($.fn.fileinput) {
                    $input.fileinput({
                        title: 'Attach files',
                        multipleText: '{0} files',
                        showMultipleNames: true,
                        buttonClass: 'btn btn-default'
                    });
                }
            }
        });
    }

    function clearPreviews() {
        $.each(state.objectUrls, function (_, url) {
            window.URL.revokeObjectURL(url);
        });
        state.objectUrls = [];
        var previews = $('#file-previews')[0];
        if (previews) {
            while (previews.firstChild) {
                previews.removeChild(previews.firstChild);
            }
        }
    }

    function renderPreviews(input) {
        clearPreviews();
        var files = input && input.files ? input.files : [];
        var container = $('#file-previews')[0];
        if (!container) {
            return;
        }

        $.each(files, function (_, file) {
            var row = document.createElement('div');
            row.className = 'messaging-file-preview';

            var name = document.createElement('span');
            name.className = 'messaging-file-name';
            name.textContent = file.name;
            row.appendChild(name);

            if (file.type && file.type.indexOf('image/') === 0) {
                var url = window.URL.createObjectURL(file);
                state.objectUrls.push(url);
                var img = document.createElement('img');
                img.src = url;
                img.alt = file.name;
                row.appendChild(img);
            }

            container.appendChild(row);
        });
    }

    $(document).on('change', 'input[data-messaging-files]', function () {
        renderPreviews(this);
    });

    $(document).on('click', '.fileinput-clear', function () {
        window.setTimeout(clearPreviews, 0);
    });

    $(document).on('ChatResponseLoaded', '#ui-options', alignBubbles);

    function sendFromComposer() {
        var text = $.trim($('#response-text').val() || '');
        var form = $('#reply_form')[0];
        if (!form) {
            return;
        }
        if (!text && !form.querySelector('input[type=file]').files.length) {
            return;
        }
        form.querySelector('input[name=body]').value = text;
        send(form);
    }

    function normalizeServerMessage(message) {
        var attachments = $.map(message.attachments || [], function (attachment) {
            return {
                id: attachment.id,
                original_name: attachment.original_name,
                mime: attachment.mime,
                download_url: attachment.download_url || '',
                preview_type: previewType(attachment.mime)
            };
        });

        return {
            id: message.id,
            sender_type: message.sender_type,
            sender_name: message.sender_name || '',
            body: message.body,
            body_escaped: false,
            created_at: message.created_at,
            is_read: Boolean(message.is_read),
            attachment_count: attachments.length,
            attachments: attachments
        };
    }

    function upsertMessage(message) {
        var exists = false;
        $.each(state.seed, function (_, item) {
            if (item.id === message.id) {
                exists = true;
                return false;
            }
        });
        if (exists) {
            return false;
        }
        state.seed.push(message);
        state.seed.sort(function (a, b) { return a.id - b.id; });
        state.lastId = Math.max(state.lastId, Number(message.id) || 0);
        return true;
    }

    function send(form) {
        var $form = $(form);
        var action = $form.attr('action');
        if (!action) {
            return;
        }

        $('#dvloader').show();
        $.ajax({
            type: 'POST',
            url: action,
            data: new FormData(form),
            cache: false,
            contentType: false,
            processData: false,
            success: function (response) {
                $('#dvloader').hide();
                if (typeof response === 'string' && response.indexOf('<!DOCTYPE html') !== -1) {
                    window.location.reload();
                    return;
                }
                if (response && response.status === 200 && response.message) {
                    upsertMessage(normalizeServerMessage(response.message));
                } else if (response && response.errors) {
                    if (window.toastr) {
                        window.toastr.error($.isArray(response.errors) ? response.errors.join(', ') : String(response.errors));
                    }
                    return;
                } else {
                    window.location.reload();
                    return;
                }

                $('#response-text').val('');
                form.reset();
                clearPreviews();
                renderThread();
            },
            error: function (xhr, status, error) {
                $('#dvloader').hide();
                if (window.toastr) {
                    window.toastr.error(error || status);
                }
            }
        });
    }

    function playSound() {
        if (!state.audio || !state.audioUnlocked) {
            return;
        }
        try {
            state.audio.currentTime = 0;
            var promise = state.audio.play();
            if (promise && promise.catch) {
                promise.catch(function () {});
            }
        } catch (error) {
            // Autoplay is best-effort; never break the chat.
        }
    }

    function notify(text) {
        if (window.toastr) {
            window.toastr.info(text);
        }
        playSound();
    }

    function initAudio() {
        try {
            state.audio = new Audio('/assets/sound/message.mp3');
            var unlock = function () {
                if (state.audioUnlocked) {
                    return;
                }
                var promise = state.audio.play();
                if (promise && promise.then) {
                    promise.then(function () {
                        state.audio.pause();
                        state.audioUnlocked = true;
                    }).catch(function () {});
                } else {
                    state.audioUnlocked = true;
                }
            };
            $(document).one('click keydown touchstart', unlock);
        } catch (error) {
            state.audio = null;
        }
    }

    function echoConnected() {
        try {
            return !!(window.Echo && window.Echo.connector && window.Echo.connector.pusher
                && window.Echo.connector.pusher.connection
                && window.Echo.connector.pusher.connection.state === 'connected');
        } catch (error) {
            return false;
        }
    }

    function updateBadges() {
        if (!state.unreadUrl) {
            return;
        }
        $.getJSON(state.unreadUrl, function (response) {
            if (!response || response.status !== 200) {
                return;
            }
            var count = Number(response.unread) || 0;
            $('[data-message-unread]').each(function () {
                var node = $(this)[0];
                if (node) {
                    node.textContent = count > 0 ? String(count) : '';
                }
            });
        });
    }

    function pollMessages() {
        if (!state.pollUrl) {
            return;
        }
        $.getJSON(state.pollUrl, { after_id: state.lastId }, function (response) {
            if (!response || response.status !== 200 || !$.isArray(response.messages)) {
                return;
            }
            var added = false;
            $.each(response.messages, function (_, message) {
                if (upsertMessage(normalizeServerMessage(message))) {
                    added = true;
                    notify('New message received');
                }
            });
            if (added) {
                renderThread();
            }
        });
    }

    var MessagingPolling = {
        start: function () {
            if (state.pollTimer) {
                return;
            }
            state.pollTimer = window.setInterval(function () {
                updateBadges();
                if (!echoConnected()) {
                    pollMessages();
                }
            }, 10000);
        },
        stop: function () {
            if (state.pollTimer) {
                window.clearInterval(state.pollTimer);
                state.pollTimer = null;
            }
        }
    };

    function listenForRealtime() {
        if (!window.Echo || !state.channel) {
            state.echoChannel = null;
            return;
        }

        state.echoChannel = window.Echo.private(state.channel)
            .listen('.App\\Events\\MessageSent', function (event) {
                if (Number(event.conversation_id) !== state.conversationId) {
                    return;
                }
                if (upsertMessage({
                    id: Number(event.message_id),
                    sender_type: event.sender_type,
                    sender_name: event.sender_name,
                    body: escapeHtml(event.body_excerpt),
                    body_escaped: true,
                    created_at: event.created_at,
                    is_read: false,
                    attachment_count: Number(event.attachment_count) || 0,
                    attachments: []
                })) {
                    renderThread();
                    notify('New message received');
                }
            })
            .listen('.App\\Events\\MessageRead', function (event) {
                if (Number(event.conversation_id) !== state.conversationId) {
                    return;
                }
                $('.read-status[data-message-id="' + Number(event.message_id) + '"]').each(function () {
                    this.textContent = 'Read';
                });
            });
    }

    var MessagingApp = {
        init: function (options) {
            options = options || {};
            var app = $('#message-app');
            var data = app.data() || {};

            state.portal = options.portal || data.portal || 'admin';
            state.conversationId = Number(options.conversationId || data.conversationId || 0);
            state.channel = options.channel || data.channel || '';
            state.currentUserId = Number(options.currentUserId || data.currentUserId || 0);
            state.pollUrl = data.pollUrl || '';
            state.unreadUrl = data.unreadUrl || '';
            state.seed = Array.isArray(window.MessagingSeed) ? window.MessagingSeed : [];
            state.composer = $('#reply_form').detach();

            state.lastId = 0;
            $.each(state.seed, function (_, message) {
                state.lastId = Math.max(state.lastId, Number(message.id) || 0);
            });

            initAudio();
            renderThread();
            listenForRealtime();
            MessagingPolling.start();
        },
        renderThread: renderThread,
        send: send
    };

    window.MessagingApp = MessagingApp;
    window.MessagingPolling = MessagingPolling;
})(jQuery, window, document);
