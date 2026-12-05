/*
 * Internal Mail — Vue 3 + Quill 2 client for the Admin Panel and Producer Portal.
 *
 * Loaded from resources/views/partials/mail/app.blade.php after the Vue and
 * Quill CDN bundles. The layout loads jQuery, Echo and fileinput later in the
 * document, so all integration is deferred to DOMContentLoaded.
 */
(function () {
    'use strict';

    var cfg = window.MailConfig || {};
    var labels = cfg.labels || {};
    var endpoints = cfg.endpoints || {};
    var SOUND_URL = cfg.sound || '/assets/sound/message.mp3';
    var SKELETON_CLASS = 'mail-skeleton';
    var DIRECTION = window.MailConfig.dir || cfg.dir || 'ltr';
    var csrf = cfg.csrf || (document.querySelector('meta[name="csrf-token"]') || {}).content || '';

    endpoints.settings = endpoints.settings || ((cfg.portal || 'admin') + '/mail/settings');
    endpoints.settingsUpdate = endpoints.settingsUpdate || endpoints.settings;

    function url(path) {
        if (!path) {
            return '';
        }
        return path.replace(/\/+$/, '');
    }

    function jsonRequest(method, target, body) {
        var options = {
            method: method,
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrf
            }
        };

        if (body instanceof FormData) {
            options.body = body;
        } else if (body !== undefined) {
            options.headers['Content-Type'] = 'application/json';
            options.body = JSON.stringify(body);
        }

        return fetch(target, options).then(function (response) {
            return response.json().catch(function () {
                return { status: response.status };
            }).then(function (data) {
                if (!response.ok) {
                    var error = new Error(data.message || t('request_failed'));
                    error.response = data;
                    error.status = response.status;
                    throw error;
                }
                return data;
            });
        });
    }

    function boot() {
        if (!window.Vue || !document.getElementById('mail-app')) {
            return;
        }

        var Vue = window.Vue;
        var reactive = Vue.reactive;
        var computed = Vue.computed;
        var nextTick = Vue.nextTick;

        var quiet = false;
        var sound = null;
        var autosaveTimer = null;
        var searchTimer = null;
        var typingTimer = null;
        var lastTypingAt = 0;
        var pollingTimer = null;
        var subscribedThreadId = null;
        var attachmentInputReady = false;

        var state = reactive({
            folders: {},
            labels: [],
            threads: [],
            page: 1,
            hasMore: false,
            loading: false,
            activeThread: null,
            mails: [],
            selection: [],
            filters: { folder: 'inbox', q: '', label_id: null },
            compose: {
                open: false,
                minimized: false,
                draftId: null,
                mode: 'new',
                subject: '',
                priority: 'normal',
                readReceipt: false,
                to: [],
                cc: [],
                bcc: [],
                attachments: []
            },
            recipient: {
                to: { query: '', results: [] },
                cc: { query: '', results: [] },
                bcc: { query: '', results: [] }
            },
            replyBody: '',
            settings: { signature: '', muted: false },
            toast: '',
            autosavedAt: '',
            sending: false,
            typing: [],
            lightbox: null,
            zip: { polling: false },
            echoConnected: false,
            mobileListOnly: false,
            dir: DIRECTION,
            quill: null
        });

        function t(key) {
            return labels[key] || key;
        }

        function toast(message) {
            state.toast = message || '';
            if (!message) {
                return;
            }
            if (window.toastr) {
                window.toastr.info(message);
            }
            window.setTimeout(function () {
                if (state.toast === message) {
                    state.toast = '';
                }
            }, 4000);
        }

        function formatDate(value) {
            if (!value) {
                return '';
            }
            var date = new Date(value);
            if (isNaN(date.getTime())) {
                return '';
            }
            return date.toLocaleString(cfg.locale || undefined, {
                year: 'numeric',
                month: 'short',
                day: '2-digit',
                hour: '2-digit',
                minute: '2-digit'
            });
        }

        function formatSize(bytes) {
            var size = Number(bytes) || 0;
            if (size < 1024) {
                return size + ' B';
            }
            if (size < 1048576) {
                return (size / 1024).toFixed(1) + ' KB';
            }
            return (size / 1048576).toFixed(1) + ' MB';
        }

        function initials(name) {
            return String(name || '?')
                .trim()
                .split(/\s+/)
                .slice(0, 2)
                .map(function (part) {
                    return part.charAt(0).toUpperCase();
                })
                .join('');
        }

        function attachmentIcon(mime) {
            var type = String(mime || '');
            if (type.indexOf('image') === 0) {
                return 'fa-regular fa-image';
            }
            if (type.indexOf('video') === 0) {
                return 'fa-solid fa-video';
            }
            if (type.indexOf('audio') === 0) {
                return 'fa-solid fa-music';
            }
            if (type.indexOf('pdf') !== -1) {
                return 'fa-regular fa-file-pdf';
            }
            return 'fa-regular fa-file';
        }

        function attachmentKind(mime) {
            var type = String(mime || '');
            if (type.indexOf('image') === 0) {
                return 'image';
            }
            if (type.indexOf('video') === 0) {
                return 'video';
            }
            if (type.indexOf('audio') === 0) {
                return 'audio';
            }
            if (type.indexOf('pdf') !== -1) {
                return 'pdf';
            }
            return 'file';
        }

        function folderList() {
            var keys = ['inbox', 'starred', 'important', 'snoozed', 'sent', 'drafts', 'archive', 'spam', 'trash'];
            var icons = {
                inbox: 'fa-regular fa-inbox',
                starred: 'fa-regular fa-star',
                important: 'fa-solid fa-bolt',
                snoozed: 'fa-regular fa-clock',
                sent: 'fa-regular fa-paper-plane',
                drafts: 'fa-regular fa-file-lines',
                archive: 'fa-solid fa-box-archive',
                spam: 'fa-solid fa-triangle-exclamation',
                trash: 'fa-regular fa-trash-can'
            };

            return keys.map(function (key) {
                return {
                    key: key,
                    label: t(key),
                    icon: icons[key],
                    count: Number(state.folders[key] || 0)
                };
            });
        }

        function queryString(params) {
            var query = [];
            Object.keys(params).forEach(function (key) {
                var value = params[key];
                if (value === null || value === undefined || value === '') {
                    return;
                }
                query.push(encodeURIComponent(key) + '=' + encodeURIComponent(value));
            });
            return query.length ? '?' + query.join('&') : '';
        }

        function loadFolders() {
            return jsonRequest('GET', endpoints.folders).then(function (data) {
                state.folders = data.folders || {};
                state.labels = data.labels || [];
            }).catch(function () {
                // Counts are cosmetic; the thread list already surfaces real errors.
            });
        }

        function loadSettings() {
            return jsonRequest('GET', endpoints.settings).then(function (data) {
                state.settings.signature = (data.settings && data.settings.signature) || '';
                state.settings.muted = !!(data.settings && data.settings.muted);
            }).catch(function () {
                // Defaults are fine when the settings table is not ready yet.
            });
        }

        function loadThreads(reset) {
            if (reset) {
                state.page = 1;
                state.threads = [];
            }
            state.loading = true;

            var params = {
                folder: state.filters.folder,
                q: state.filters.q,
                label_id: state.filters.label_id,
                page: state.page
            };

            return jsonRequest('GET', url(endpoints.threads) + queryString(params)).then(function (data) {
                var rows = data.threads || [];
                state.threads = reset ? rows : state.threads.concat(rows);
                state.hasMore = !!data.has_more;
                state.page = Number(data.page || state.page) + 1;
            }).catch(function (error) {
                toast(error.message);
            }).then(function () {
                state.loading = false;
            });
        }

        function loadMore() {
            return loadThreads(false);
        }

        function reloadThreads() {
            return loadThreads(true);
        }

        function onSearchInput() {
            window.clearTimeout(searchTimer);
            searchTimer = window.setTimeout(function () {
                loadThreads(true);
            }, 300);
        }

        function selectFolder(folder) {
            state.filters.folder = folder;
            state.filters.label_id = null;
            state.selection = [];
            state.activeThread = null;
            state.mails = [];
            loadThreads(true);
            loadFolders();
        }

        function selectLabel(label) {
            state.filters.folder = 'inbox';
            state.filters.label_id = label.id;
            state.selection = [];
            state.activeThread = null;
            state.mails = [];
            loadThreads(true);
        }

        function markRowRead(threadId) {
            state.threads = state.threads.map(function (thread) {
                if (thread.id === threadId) {
                    thread.unread = false;
                }
                return thread;
            });
        }

        function openThread(threadId) {
            if (!threadId) {
                return;
            }
            state.mobileListOnly = true;

            return jsonRequest('GET', url(endpoints.threadBase) + '/' + threadId).then(function (data) {
                state.activeThread = data.thread || null;
                state.mails = data.mails || [];
                // state.replyBody = '';
                markRowRead(Number(threadId));
                subscribeThread(Number(threadId));
                loadFolders();
            }).catch(function (error) {
                toast(error.message);
            });
        }

        function closeThread() {
            state.activeThread = null;
            state.mails = [];
            // state.replyBody = '';
            state.typing = [];
        }

        function subscribeThread(threadId) {
            if (!window.Echo || subscribedThreadId === threadId) {
                return;
            }
            if (subscribedThreadId !== null) {
                try {
                    window.Echo.leave('mail-thread.' + subscribedThreadId);
                } catch (error) {
                    // Channel may already be gone after a reconnect.
                }
            }

            subscribedThreadId = threadId;
            try {
                var channel = window.Echo.private('mail-thread.' + threadId);
                channel.listen('App\\Events\\MailTyping', function (event) {
                    if (!event || Number(event.user_id) === Number(cfg.user && cfg.user.id)) {
                        return;
                    }
                    var name = event.user_name || t('someone');
                    if (state.typing.indexOf(name) === -1) {
                        state.typing.push(name);
                    }
                    window.clearTimeout(typingTimer);
                    typingTimer = window.setTimeout(function () {
                        state.typing = [];
                    }, 4000);
                });
            } catch (error) {
                // Polling fallback keeps the mailbox usable when Reverb is down.
            }
        }

        function notifyTyping() {
            if (!state.activeThread) {
                return;
            }
            var now = Date.now();
            if (now - lastTypingAt < 2000) {
                return;
            }
            lastTypingAt = now;
            jsonRequest('POST', url(endpoints.threadBase) + '/' + state.activeThread.id + '/typing').catch(function () {
                // Typing is best-effort.
            });
        }

        function toggleSelection(threadId) {
            var index = state.selection.indexOf(threadId);
            if (index === -1) {
                state.selection.push(threadId);
            } else {
                state.selection.splice(index, 1);
            }
        }

        function afterBulk() {
            state.selection = [];
            loadThreads(true);
            loadFolders();
            if (state.activeThread) {
                openThread(state.activeThread.id);
            }
        }

        function bulk(action, extra) {
            if (!state.selection.length) {
                return Promise.resolve();
            }
            var payload = { threads: state.selection.slice(), action: action };
            if (extra) {
                Object.keys(extra).forEach(function (key) {
                    payload[key] = extra[key];
                });
            }
            return jsonRequest('POST', endpoints.bulk, payload).then(afterBulk).catch(function (error) {
                toast(error.message);
            });
        }

        function bulkForActive(action) {
            if (!state.activeThread) {
                return Promise.resolve();
            }
            var payload = { threads: [state.activeThread.id], action: action };
            return jsonRequest('POST', endpoints.bulk, payload).then(function () {
                loadFolders();
                openThread(state.activeThread.id);
            }).catch(function (error) {
                toast(error.message);
            });
        }

        function resetCompose() {
            state.compose.draftId = null;
            state.compose.subject = '';
            state.compose.priority = 'normal';
            state.compose.readReceipt = false;
            state.compose.to = [];
            state.compose.cc = [];
            state.compose.bcc = [];
            state.compose.attachments = [];
            state.compose.mode = 'new';
            state.recipient.to = { query: '', results: [] };
            state.recipient.cc = { query: '', results: [] };
            state.recipient.bcc = { query: '', results: [] };
            state.autosavedAt = '';
        }

        function selfKey() {
            return (cfg.user && cfg.user.type ? cfg.user.type : '') + ':' + (cfg.user && cfg.user.id ? cfg.user.id : '');
        }

        function recipientFromRow(row) {
            return { type: row.type, id: row.id, name: row.name || row.email || '' };
        }

        function openCompose(mode) {
            ensureNotificationPermission();

            if (mode === 'new') {
                resetCompose();
                state.compose.open = true;
                nextTick(function () {
                    initEditor('<p><br></p>' + (state.settings.signature || ''));
                    initAttachmentInput();
                });
                return;
            }

            if (!state.activeThread || !state.mails.length) {
                return;
            }

            var last = state.mails[state.mails.length - 1];
            var me = selfKey();
            resetCompose();
            state.compose.mode = mode || 'reply';

            if (state.compose.mode === 'forward') {
                state.compose.subject = 'Fwd: ' + (state.activeThread.subject || last.subject || '');
            } else {
                state.compose.subject = /^re:/i.test(state.activeThread.subject || '')
                    ? state.activeThread.subject
                    : 'Re: ' + (state.activeThread.subject || last.subject || '');

                var sender = {
                    type: last.sender.type,
                    id: last.sender.id,
                    name: last.sender.name || ''
                };

                if (sender.type + ':' + sender.id !== me) {
                    state.compose.to.push(recipientFromRow(sender));
                }

                if (state.compose.mode === 'reply_all') {
                    (last.recipients || []).forEach(function (recipient) {
                        if (recipient.kind === 'bcc') {
                            return;
                        }
                        if (recipient.recipient_type + ':' + recipient.recipient_id === me) {
                            return;
                        }
                        if (state.compose.to.some(function (row) {
                            return row.type === recipient.recipient_type && Number(row.id) === Number(recipient.recipient_id);
                        })) {
                            return;
                        }
                        state.compose.to.push({
                            type: recipient.recipient_type,
                            id: recipient.recipient_id,
                            name: recipient.recipient_name || ''
                        });
                    });
                }
            }


            state.compose.open = true;
            nextTick(function () {
                initEditor('<p><br></p>' + (state.settings.signature || ''));
                initAttachmentInput();
            });
        }

        function escapeHtml(value) {
            return String(value || '').replace(/[&<>"']/g, function (character) {
                return {
                    '&': '&amp;',
                    '<': '&lt;',
                    '>': '&gt;',
                    '"': '&quot;',
                    "'": '&#39;'
                }[character];
            });
        }

        function initEditor(html) {
            if (!window.Quill) {
                return;
            }
            if (!state.quill) {
                var element = document.getElementById('compose-editor');
                if (!element) {
                    return;
                }
                state.quill = new window.Quill(element, {
                    theme: 'snow',
                    placeholder: t('compose_placeholder'),
                    modules: {
                        toolbar: {
                            container: [
                                [{ header: [1, 2, 3, false] }],
                                ['bold', 'italic', 'underline', 'strike'],
                                [{ list: 'ordered' }, { list: 'bullet' }],
                                [{ color: [] }, { background: [] }],
                                ['blockquote', 'code-block', 'link', 'attachment'],
                                ['clean']
                            ],
                            handlers: {
                                attachment: function () {
                                    triggerAttachment();
                                }
                            }
                        }
                    }
                });
                state.quill.on('text-change', function (source) {
                    if (source === 'user') {
                        scheduleAutosave();
                    }
                });

                var attachmentButton = element.querySelector('.ql-toolbar .ql-attachment');
                if (attachmentButton) {
                    attachmentButton.type = 'button';
                    attachmentButton.title = t('attachment');
                    attachmentButton.setAttribute('aria-label', t('attachment'));
                    attachmentButton.classList.add('ql-attachment-button');
                    attachmentButton.innerHTML = '<svg viewBox="0 0 1792 1792" xmlns="http://www.w3.org/2000/svg" fill="currentColor" aria-hidden="true" focusable="false"><path d="M1585 1215q-39 125-123 250-129 196-257 196-49 0-140-32-86-32-151-32-61 0-142 33-81 34-132 34-152 0-301-259-147-261-147-503 0-228 113-374 113-144 284-144 72 0 177 30 104 30 138 30 45 0 143-34 102-34 173-34 119 0 213 65 52 36 104 100-79 67-114 118-65 94-65 207 0 124 69 223t158 126zm-376-1173q0 61-29 136-30 75-93 138-54 54-108 72-37 11-104 17 3-149 78-257 74-107 250-148 1 3 2.5 11t2.5 11q0 4 .5 10t.5 10z"/></svg>';
                }
            }
            if (html !== undefined) {
                state.quill.root.innerHTML = html;
            }
        }

        function triggerAttachment() {
            var input = document.getElementById('compose-file-input');
            if (input) {
                input.click();
            }
        }

        function initAttachmentInput() {
            if (attachmentInputReady) {
                return;
            }
            attachmentInputReady = true;

            var input = document.getElementById('compose-file-input');
            if (!input) {
                return;
            }

            input.addEventListener('change', function (event) {
                var files = event.target.files;
                if (files && files.length) {
                    uploadFiles(files);
                }
                event.target.value = '';
            });
        }

        function uploadFiles(files) {
            var list = Array.prototype.slice.call(files || []);
            if (!list.length) {
                return;
            }

            var form = new FormData();
            list.forEach(function (file) {
                var entry = {
                    id: 'pending-' + file.name + '-' + Date.now(),
                    original_name: file.name,
                    mime: file.type,
                    size: file.size,
                    progress: 0
                };
                state.compose.attachments.push(entry);
                form.append('files[]', file);
            });

            var xhr = new XMLHttpRequest();
            xhr.open('POST', endpoints.attachments, true);
            xhr.setRequestHeader('Accept', 'application/json');
            xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
            xhr.setRequestHeader('X-CSRF-TOKEN', csrf);

            xhr.upload.onprogress = function (event) {
                if (!event.lengthComputable) {
                    return;
                }
                var progress = Math.round((event.loaded / event.total) * 100);
                state.compose.attachments.forEach(function (attachment) {
                    if (String(attachment.id).indexOf('pending-') === 0) {
                        attachment.progress = progress < 96 ? progress : 96;
                    }
                });
            };

            xhr.onload = function () {
                var data = {};
                try {
                    data = JSON.parse(xhr.responseText || '{}');
                } catch (error) {
                    data = {};
                }

                state.compose.attachments = state.compose.attachments.filter(function (attachment) {
                    return String(attachment.id).indexOf('pending-') !== 0;
                });

                if (xhr.status >= 200 && xhr.status < 300 && data.attachments) {
                    data.attachments.forEach(function (attachment) {
                        attachment.progress = 100;
                        state.compose.attachments.push(attachment);
                    });
                } else {
                    toast((data && data.message) || t('upload_failed'));
                }
            };

            xhr.onerror = function () {
                toast(t('upload_failed'));
            };

            xhr.send(form);
        }

        function removeAttachment(index) {
            state.compose.attachments.splice(index, 1);
        }

        function removeRecipient(field, index) {
            state.compose[field].splice(index, 1);
        }

        function searchRecipients(field) {
            var query = state.recipient[field].query.trim();
            if (query.length < 2) {
                state.recipient[field].results = [];
                return;
            }
            window.clearTimeout(searchTimer);
            searchTimer = window.setTimeout(function () {
                jsonRequest('GET', url(endpoints.recipients) + '?q=' + encodeURIComponent(query)).then(function (data) {
                    state.recipient[field].results = data.recipients || [];
                }).catch(function () {
                    state.recipient[field].results = [];
                });
            }, 250);
        }

        function addRecipient(field, row) {
            var exists = state.compose[field].some(function (recipient) {
                return recipient.type === row.type && Number(recipient.id) === Number(row.id);
            });
            if (!exists) {
                state.compose[field].push(recipientFromRow(row));
            }
            state.recipient[field].query = '';
            state.recipient[field].results = [];
            scheduleAutosave();
        }

        function pickFirstRecipient(field) {
            if (state.recipient[field].results.length) {
                addRecipient(field, state.recipient[field].results[0]);
            }
        }

        function composePayload() {
            var html = state.quill ? state.quill.root.innerHTML : '';
            return {
                draft_id: state.compose.draftId,
                to: state.compose.to.map(function (recipient) {
                    return { type: recipient.type, id: recipient.id };
                }),
                cc: state.compose.cc.map(function (recipient) {
                    return { type: recipient.type, id: recipient.id };
                }),
                bcc: state.compose.bcc.map(function (recipient) {
                    return { type: recipient.type, id: recipient.id };
                }),
                subject: state.compose.subject,
                body_html: html,
                priority: state.compose.priority,
                read_receipt: state.compose.readReceipt,
                attachment_ids: state.compose.attachments.map(function (attachment) {
                    return attachment.id;
                }).filter(function (id) {
                    return typeof id === 'number';
                })
            };
        }

        function scheduleAutosave() {
            window.clearTimeout(autosaveTimer);
            autosaveTimer = window.setTimeout(function () {
                saveDraft(false);
            }, 5000);
        }

        function draftPayload() {
            var payload = composePayload();
            delete payload.read_receipt;
            if (!payload.subject && !payload.to.length && !(state.quill && state.quill.getText().trim())) {
                return null;
            }
            return payload;
        }

        function saveDraft(manual) {
            var payload = draftPayload();
            if (!payload) {
                return Promise.resolve();
            }

            var isUpdate = !!state.compose.draftId;
            var target = isUpdate
                ? url(endpoints.draftBase) + '/' + state.compose.draftId
                : endpoints.drafts;

            return jsonRequest(isUpdate ? 'PUT' : 'POST', target, payload).then(function (data) {
                state.compose.draftId = data.draft_id || state.compose.draftId;
                state.autosavedAt = new Date().toLocaleTimeString(cfg.locale || undefined);
                if (manual) {
                    toast(t('drafts'));
                }
                loadFolders();
            }).catch(function (error) {
                if (manual) {
                    toast(error.message);
                }
            });
        }

        function sendMail() {
            if (state.sending) {
                return;
            }
            if (!state.compose.to.length) {
                toast(t('to') + ' *');
                return;
            }

            state.sending = true;
            var payload = composePayload();

            var request = state.compose.mode === 'new'
                ? jsonRequest('POST', endpoints.compose, payload)
                : jsonRequest('POST', (state.compose.threadId
                    ? url(endpoints.threadBase) + '/' + state.compose.threadId + '/reply'
                    : url(endpoints.threadBase) + '/' + (state.activeThread ? state.activeThread.id : 0) + '/reply'), payload);

            request.then(function (data) {
                state.compose.open = false;
                // state.replyBody = '';
                state.compose.attachments = [];
                toast(t('sent'));
                loadThreads(true);
                loadFolders();
                if (state.activeThread) {
                    openThread(state.activeThread.id);
                } else if (data.thread_id) {
                    openThread(data.thread_id);
                }
            }).catch(function (error) {
                var errors = error.response && error.response.errors;
                if (errors) {
                    Object.keys(errors).forEach(function (key) {
                        toast(errors[key][0] || errors[key]);
                    });
                } else {
                    toast(error.message);
                }
            }).then(function () {
                state.sending = false;
            });
        }

        function toggleComposeMinimize() {
            state.compose.minimized = !state.compose.minimized;
        }

        function closeCompose() {
            if (state.compose.open) {
                saveDraft(false);
            }
            state.compose.open = false;
            state.compose.minimized = false;
        }

        function requestZip() {
            if (!state.activeThread || state.zip.polling) {
                return;
            }
            state.zip.polling = true;
            jsonRequest('POST', url(endpoints.threadBase) + '/' + state.activeThread.id + '/zip').then(function (data) {
                var statusUrl = data.status_url
                    || (url(endpoints.threadBase) + '/' + state.activeThread.id + '/zip/' + data.token + '/status');
                pollZip(statusUrl);
            }).catch(function (error) {
                state.zip.polling = false;
                toast(error.message);
            });
        }

        function pollZip(statusUrl) {
            jsonRequest('GET', statusUrl).then(function (data) {
                if (data.ready && data.url) {
                    state.zip.polling = false;
                    window.location.href = data.url;
                    return;
                }
                window.setTimeout(function () {
                    pollZip(statusUrl);
                }, 1500);
            }).catch(function (error) {
                state.zip.polling = false;
                toast(error.message);
            });
        }

        function previewAttachment(attachment) {
            state.lightbox = {
                name: attachment.original_name,
                url: attachment.download_url || attachment.url || '#',
                kind: attachmentKind(attachment.mime)
            };
        }

        function closePreview() {
            state.lightbox = null;
        }

        function playSound() {
            if (state.settings.muted) {
                return;
            }
            try {
                if (!sound) {
                    sound = new Audio(SOUND_URL);
                    sound.preload = 'auto';
                }
                sound.currentTime = 0;
                var promise = sound.play();
                if (promise && promise.catch) {
                    promise.catch(function () {
                        // Autoplay is blocked until the user interacts with the page.
                    });
                }
            } catch (error) {
                // Audio is optional.
            }
        }

        function ensureNotificationPermission() {
            if (!('Notification' in window)) {
                return;
            }
            if (window.Notification.permission === 'default') {
                window.Notification.requestPermission().catch(function () {});
            }
        }

        function notify(title, body) {
            if ('Notification' in window && window.Notification.permission === 'granted') {
                try {
                    new window.Notification(title, { body: body, icon: cfg.icon || undefined });
                    return;
                } catch (error) {
                    // Fall through to toastr.
                }
            }
            toast(title + (body ? ': ' + body : ''));
        }

        function toggleMute() {
            state.settings.muted = !state.settings.muted;
            jsonRequest('POST', endpoints.settingsUpdate, { muted: state.settings.muted }).catch(function () {
                state.settings.muted = !state.settings.muted;
            });
        }

        function connectEcho() {
            if (!window.Echo || !cfg.user) {
                return;
            }
            try {
                var channel = window.Echo.private('mail.' + cfg.user.type + '.' + cfg.user.id);
                channel.listen('App\\Events\\MailReceived', function (event) {
                    if (!event || state.settings.muted === false) {
                        playSound();
                    }
                    notify(event.sender_name || t('inbox'), event.subject || '');
                    loadFolders();
                    loadThreads(true);
                    if (state.activeThread && Number(state.activeThread.id) === Number(event.thread_id)) {
                        openThread(event.thread_id);
                    }
                });
                if (window.Echo.connector && window.Echo.connector.pusher) {
                    window.Echo.connector.pusher.connection.bind('connected', function () {
                        state.echoConnected = true;
                    });
                    window.Echo.connector.pusher.connection.bind('disconnected', function () {
                        state.echoConnected = false;
                    });
                } else {
                    state.echoConnected = true;
                }
            } catch (error) {
                state.echoConnected = false;
            }
        }

        function pollUnread() {
            jsonRequest('GET', endpoints.unread).then(function (data) {
                var count = Number(data.unread || 0);
                state.folders.unread = count;

                var sidebarBadge = document.querySelector('[data-message-unread]');
                if (sidebarBadge) {
                    sidebarBadge.textContent = count > 0 ? String(count) : '';
                }

                var headerBadge = document.querySelector('[data-mail-unread]');
                if (headerBadge) {
                    headerBadge.textContent = count > 0 ? String(count) : '';
                    headerBadge.style.display = count > 0 ? '' : 'none';
                }
            }).catch(function () {
                // Silent: the next tick retries.
            });
        }

        function pollingFallback() {
            pollingTimer = window.setInterval(function () {
                pollUnread();
                if (!state.echoConnected) {
                    loadFolders();
                    if (!state.compose.open) {
                        loadThreads(true);
                    }
                }
            }, 10000);
        }

        function handleShortcut(event) {
            var target = event.target || {};
            var tag = (target.tagName || '').toLowerCase();
            var typing = tag === 'input' || tag === 'textarea' || target.isContentEditable;

            if (event.key === 'Escape') {
                if (state.lightbox) {
                    closePreview();
                } else if (state.compose.open) {
                    closeCompose();
                }
                return;
            }

            if (typing || event.metaKey || event.ctrlKey || event.altKey) {
                return;
            }

            if (event.code === 'KeyC') {
                event.preventDefault();
                openCompose('new');
            } else if (event.code === 'KeyR' && state.activeThread) {
                event.preventDefault();
                openCompose('reply');
            } else if (event.code === 'Slash') {
                event.preventDefault();
                var input = document.getElementById('mail-search-input');
                if (input) {
                    input.focus();
                }
            }
        }

        document.addEventListener('keydown', handleShortcut);
        window.addEventListener('beforeunload', function () {
            if (state.compose.open) {
                saveDraft(false);
            }
        });

        var shared = {
            state: state,
            t: t,
            toast: toast,
            formatDate: formatDate,
            formatSize: formatSize,
            initials: initials,
            attachmentIcon: attachmentIcon,
            folderList: computed(folderList),
            loadMore: loadMore,
            reloadThreads: reloadThreads,
            onSearchInput: onSearchInput,
            selectFolder: selectFolder,
            selectLabel: selectLabel,
            openThread: openThread,
            closeThread: closeThread,
            toggleSelection: toggleSelection,
            bulk: bulk,
            bulkForActive: bulkForActive,
            openCompose: openCompose,
            toggleComposeMinimize: toggleComposeMinimize,
            closeCompose: closeCompose,
            sendMail: sendMail,
            saveDraft: saveDraft,
            removeAttachment: removeAttachment,
            removeRecipient: removeRecipient,
            searchRecipients: searchRecipients,
            addRecipient: addRecipient,
            pickFirstRecipient: pickFirstRecipient,
            notifyTyping: notifyTyping,
            requestZip: requestZip,
            previewAttachment: previewAttachment,
            closePreview: closePreview,
            toggleMute: toggleMute
        };

        function component(templateId, extra) {
            return {
                template: (document.getElementById(templateId) || {}).innerHTML || '<div></div>',
                setup: function () {
                    return Object.assign({}, shared, extra || {});
                },
                mounted: function () {
                    if (extra && typeof extra.onMounted === 'function') {
                        extra.onMounted.call(this);
                    }
                }
            };
        }

        var sidebar = component('tpl-mail-sidebar');
        var threadList = component('tpl-mail-thread-list', {
            onMounted: function () {
                window.clearTimeout(searchTimer);
            }
        });
        var threadView = component('tpl-mail-thread-view');
        var compose = component('tpl-mail-compose', {
            onMounted: function () {
                initAttachmentInput();
            }
        });
        var previewer = component('tpl-mail-attachment-previewer');

        var app = window.Vue.createApp({
            template: (document.getElementById('mail-app-template') || {}).innerHTML || document.getElementById('mail-app').innerHTML,
            setup: function () {
                return shared;
            },
            mounted: function () {
                loadSettings().then(function () {
                    return loadFolders();
                }).then(function () {
                    return loadThreads(true);
                });
                connectEcho();
                pollingFallback();
                pollUnread();
            }
        });

        app.config.compilerOptions.delimiters = ['[[', ']]'];
        app.config.compilerOptions.whitespace = 'condense';

        app.component('mail-sidebar', sidebar);
        app.component('mail-thread-list', threadList);
        app.component('mail-thread-view', threadView);
        app.component('mail-compose', compose);
        app.component('mail-attachment-previewer', previewer);

        var mountPoint = document.getElementById('mail-app');
        var innerTemplate = mountPoint.innerHTML;
        var holder = document.createElement('div');
        holder.id = 'mail-app-template';
        holder.style.display = 'none';
        holder.innerHTML = innerTemplate;
        document.body.appendChild(holder);

        app.mount(mountPoint);

        window.MailApp = {
            state: state,
            mount: mountPoint,
            refresh: function () {
                loadFolders();
                loadThreads(true);
            }
        };
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();
