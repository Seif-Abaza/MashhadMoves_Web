@php
    $portal = $portal ?? (request()->routeIs('admin.*') ? 'admin' : 'producer');
    $mailUser = app(\App\Services\MailUserResolver::class)->resolve();
    $mailAccount = $mailUser->type() === \App\Support\MailUser::TYPE_ADMIN
        ? \App\Models\Admin::find($mailUser->id())
        : \App\Models\Producer::find($mailUser->id());
    $mailName = $mailAccount->full_name ?? $mailAccount->user_name ?? '';
    $mailDir = app()->getLocale() === 'ar' ? 'rtl' : 'ltr';
    $mailBase = url('/'.$portal.'/mail');
@endphp

<link href="{{ asset('assets/css/mail.css') }}" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/quill@2/dist/quill.snow.css" rel="stylesheet">

<div id="mail-app"
     data-portal="{{ $portal }}"
     dir="{{ $mailDir }}"
     class="mail-app"
     aria-label="{{ __('label.internal_mail') }}">

    <div class="mail-shell" :dir="state.dir">
        <mail-sidebar></mail-sidebar>
        <mail-thread-list></mail-thread-list>
        <mail-thread-view></mail-thread-view>

        <div class="mail-toast" v-if="state.toast" role="status" aria-live="polite">
            [[ state.toast ]]
        </div>
    </div>

    <mail-compose></mail-compose>
    <mail-attachment-previewer></mail-attachment-previewer>
</div>

<script>
    window.MailConfig = {
        portal: @json($portal),
        dir: @json($mailDir),
        locale: @json(app()->getLocale()),
        csrf: @json(csrf_token()),
        sound: @json(asset('assets/sound/message.mp3'), JSON_UNESCAPED_SLASHES),
        user: {
            type: @json($mailUser->type()),
            id: @json($mailUser->id()),
            name: @json($mailName)
        },
        endpoints: {
            page: @json(route($portal.'.mail.index'), JSON_UNESCAPED_SLASHES),
            folders: @json(route($portal.'.mail.folders'), JSON_UNESCAPED_SLASHES),
            threads: @json(route($portal.'.mail.threads'), JSON_UNESCAPED_SLASHES),
            threadBase: @json($mailBase.'/threads', JSON_UNESCAPED_SLASHES),
            zip: @json($mailBase.'/threads', JSON_UNESCAPED_SLASHES),
            typing: @json($mailBase.'/threads', JSON_UNESCAPED_SLASHES),
            compose: @json(route($portal.'.mail.compose'), JSON_UNESCAPED_SLASHES),
            reply: @json($mailBase.'/threads', JSON_UNESCAPED_SLASHES),
            drafts: @json(route($portal.'.mail.drafts.store'), JSON_UNESCAPED_SLASHES),
            draftBase: @json($mailBase.'/drafts', JSON_UNESCAPED_SLASHES),
            recipients: @json(route($portal.'.mail.recipients'), JSON_UNESCAPED_SLASHES),
            bulk: @json(route($portal.'.mail.bulk'), JSON_UNESCAPED_SLASHES),
            labels: @json(route($portal.'.mail.labels'), JSON_UNESCAPED_SLASHES),
            labelBase: @json($mailBase.'/labels', JSON_UNESCAPED_SLASHES),
            attachments: @json(route($portal.'.mail.attachments.store'), JSON_UNESCAPED_SLASHES),
            settings: @json(route($portal.'.mail.settings'), JSON_UNESCAPED_SLASHES),
            settingsUpdate: @json(route($portal.'.mail.settings.update'), JSON_UNESCAPED_SLASHES),
            unread: @json(route($portal.'.mail.unreadCount'), JSON_UNESCAPED_SLASHES)
        },
        labels: {
            internal_mail: @json(__('label.internal_mail')),
            compose: @json(__('label.compose')),
            inbox: @json(__('label.inbox')),
            sent: @json(__('label.sent')),
            drafts: @json(__('label.drafts')),
            archive: @json(__('label.archive')),
            spam: @json(__('label.spam')),
            trash: @json(__('label.trash')),
            starred: @json(__('label.starred')),
            important: @json(__('label.important')),
            snoozed: @json(__('label.snoozed')),
            search: @json(__('label.search_mail_placeholder')),
            empty_inbox: @json(__('label.empty_inbox')),
            empty_search: @json(__('label.empty_search')),
            download_all: @json(__('label.download_all')),
            reply: @json(__('label.reply')),
            reply_all: @json(__('label.reply_all')),
            forward: @json(__('label.forward')),
            to: @json(__('label.to')),
            cc: @json(__('label.cc')),
            bcc: @json(__('label.bcc')),
            subject: @json(__('label.subject')),
            priority_high: @json(__('label.priority_high')),
            priority_normal: @json(__('label.priority_normal')),
            priority_low: @json(__('label.priority_low')),
            read_receipt: @json(__('label.read_receipt')),
            mute: @json(__('label.mute')),
            unmute: @json(__('label.unmute')),
            seen_at: @json(__('label.seen_at')),
            labels: @json(__('label.labels')),
            threads: @json(__('label.threads')),
            conversation: @json(__('label.conversation')),
            conversations: @json(__('label.conversations')),
            refresh: @json(__('label.refresh')),
            selected: @json(__('label.selected')),
            mark_read: @json(__('label.mark_read')),
            load_more: @json(__('label.load_more')),
            messages: @json(__('label.messages')),
            typing: @json(__('label.typing')),
            minimize: @json(__('label.minimize')),
            close: @json(__('label.close')),
            remove: @json(__('label.remove')),
            send: @json(__('label.send')),
            download: @json(__('label.download')),
            name_or_email: @json(__('label.name_or_email')),
            priority: @json(__('label.priority')),
            remove_attachment: @json(__('label.remove_attachment')),
            saved: @json(__('label.saved')),
            attachment_preview: @json(__('label.attachment_preview')),
            pdf_preview: @json(__('label.pdf_preview')),
            no_preview: @json(__('label.no_preview')),
            select_conversation: @json(__('label.select_conversation')),
            select_conversation_hint: @json(__('label.select_conversation_hint')),
            back: @json(__('label.back')),
            mail_folders: @json(__('label.mail_folders')),
            mailbox_folders: @json(__('label.mailbox_folders')),
            search_mail: @json(__('label.search_mail')),
            unknown: @json(__('label.unknown')),
            no_subject: @json(__('label.no_subject')),
            unread: @json(__('label.unread')),
            upload_failed: @json(__('label.upload_failed')),
            someone: @json(__('label.someone')),
            request_failed: @json(__('label.request_failed')),
            reply_placeholder: @json(__('label.reply_placeholder')),
            compose_placeholder: @json(__('label.compose_placeholder')),
            attachment: @json(__('label.attachment')),
            new_mail: @json(__('label.new_mail')),
            you_have_new_mail: @json(__('label.you_have_new_mail')),
            recipients: @json(__('label.recipients'))
        }
    };

    window.MailConfig.dir = window.MailConfig.dir || @json($mailDir);
</script>

<template id="tpl-mail-sidebar">
    <aside class="mail-sidebar" :aria-label="t('mail_folders')">
        <button type="button" class="mail-primary mail-compose-btn" v-on:click="openCompose('new')">
            <i class="fa-solid fa-pen"></i><span>[[ t('compose') ]]</span>
        </button>

        <nav role="tree" :aria-label="t('mailbox_folders')" class="mail-folder-tree">
            <button type="button" role="treeitem" class="mail-folder"
                    v-for="folder in folderList" :key="folder.key"
                    :aria-selected="state.filters.folder === folder.key"
                    :class="{ 'is-active': state.filters.folder === folder.key }"
                    v-on:click="selectFolder(folder.key)">
                <i :class="folder.icon"></i>
                <span class="mail-folder-name">[[ folder.label ]]</span>
                <span class="mail-count" v-if="folder.count > 0">[[ folder.count ]]</span>
            </button>
        </nav>

        <div class="mail-label-block" v-if="state.labels.length">
            <p class="mail-sidebar-title">[[ t('labels') ]]</p>
            <button type="button" class="mail-label-row" v-for="label in state.labels" :key="label.id"
                    :class="{ 'is-active': state.filters.label_id === label.id }"
                    v-on:click="selectLabel(label)">
                <span class="mail-label-dot" :style="{ background: label.color }"></span>
                <span>[[ label.name ]]</span>
                <span class="mail-count" v-if="label.count > 0">[[ label.count ]]</span>
            </button>
        </div>

        <div class="mail-sidebar-footer">
            <button type="button" class="mail-ghost" v-on:click="toggleMute"
                    :aria-pressed="state.settings.muted">
                <i :class="state.settings.muted ? 'fa-solid fa-volume-xmark' : 'fa-solid fa-volume-high'"></i>
                <span>[[ state.settings.muted ? t('unmute') : t('mute') ]]</span>
            </button>
        </div>
    </aside>
</template>

<template id="tpl-mail-thread-list">
    <section class="mail-list-pane" :aria-label="t('threads')">
        <div class="mail-list-toolbar">
            <div class="mail-search">
                <i class="fa-solid fa-magnifying-glass"></i>
                <input type="search" id="mail-search-input" class="mail-input"
                       v-model="state.filters.q"
                       v-on:input="onSearchInput"
                       placeholder="{{ __('label.search') }}"
                       :aria-label="t('search_mail')">
            </div>
            <button type="button" class="mail-ghost mail-icon-btn" v-on:click="reloadThreads" :aria-label="t('refresh')">
                <i class="fa-solid fa-rotate"></i>
            </button>
        </div>

        <div class="mail-bulkbar" v-if="state.selection.length">
            <span>[[ state.selection.length ]] [[ t('selected') ]]</span>
            <button type="button" class="mail-ghost" v-on:click="bulk('mark_read')">[[ t('mark_read') ]]</button>
            <button type="button" class="mail-ghost" v-on:click="bulk('archive')">[[ t('archive') ]]</button>
            <button type="button" class="mail-ghost" v-on:click="bulk('trash')">[[ t('trash') ]]</button>
        </div>

        <div class="mail-thread-list" role="list" :aria-label="t('conversations')">
            <div class="mail-skeleton" v-for="n in 6" :key="'skeleton-'+n" v-if="state.loading && !state.threads.length" role="listitem">
                <span class="mail-skeleton-line w-40"></span>
                <span class="mail-skeleton-line w-80"></span>
                <span class="mail-skeleton-line w-60"></span>
            </div>

            <div class="mail-thread-row"
                 role="listitem"
                 tabindex="0"
                 v-for="thread in state.threads"
                 :key="thread.id"
                 :class="{ 'is-active': state.activeThread && state.activeThread.id === thread.id, 'is-unread': thread.unread }"
                 v-on:click="openThread(thread.id)"
                 v-on:keydown.enter="openThread(thread.id)">
                <label class="mail-check" v-on:click.stop>
                    <input type="checkbox" :value="thread.id" :checked="state.selection.indexOf(thread.id) !== -1"
                           v-on:change="toggleSelection(thread.id)" :aria-label="t('select_conversation')">
                </label>
                <div class="mail-thread-main">
                    <div class="mail-thread-top">
                        <strong>[[ thread.sender.name || t('unknown') ]]</strong>
                        <time>[[ formatDate(thread.last_message_at) ]]</time>
                    </div>
                    <p class="mail-thread-subject">[[ thread.subject || t('no_subject') ]]</p>
                    <p class="mail-thread-snippet">[[ thread.snippet ]]</p>
                    <div class="mail-thread-meta">
                        <span class="mail-chip" v-if="thread.has_attachment"><i class="fa-solid fa-paperclip"></i> [[ thread.attachment_count ]]</span>
                        <span class="mail-chip" v-if="thread.unread">[[ t('unread') ]]</span>
                        <span class="mail-chip" v-if="thread.starred"><i class="fa-solid fa-star"></i></span>
                        <span class="mail-chip" v-if="thread.important"><i class="fa-solid fa-bolt"></i></span>
                    </div>
                </div>
            </div>

            <div class="mail-empty" v-if="!state.loading && !state.threads.length">
                <i class="fa-regular fa-envelope-open"></i>
                <p>[[ state.filters.q ? t('empty_search') : t('empty_inbox') ]]</p>
            </div>
        </div>

        <button type="button" class="mail-ghost mail-load-more" v-if="state.hasMore" v-on:click="loadMore">
            [[ t('load_more') ]]
        </button>
    </section>
</template>

<template id="tpl-mail-thread-view">
    <section class="mail-thread-pane" :aria-label="t('conversation')" v-if="state.activeThread">
        <header class="mail-thread-header">
            <button type="button" class="mail-ghost mail-icon-btn mail-back" v-on:click="closeThread" :aria-label="t('back')"><i class="fa-solid fa-arrow-left"></i></button>
            <div>
                <h2>[[ state.activeThread.subject || t('no_subject') ]]</h2>
                <p>[[ state.activeThread.message_count ]] [[ t('messages') ]]</p>
            </div>
            <div class="mail-thread-actions">
                <button type="button" class="mail-ghost mail-icon-btn" v-on:click="bulkForActive('star')" aria-label="[[ t('starred') ]]"><i class="fa-regular fa-star"></i></button>
                <button type="button" class="mail-ghost mail-icon-btn" v-on:click="bulkForActive('important')" aria-label="[[ t('important') ]]"><i class="fa-solid fa-bolt"></i></button>
                <button type="button" class="mail-ghost mail-icon-btn" v-on:click="bulkForActive('archive')" aria-label="[[ t('archive') ]]"><i class="fa-solid fa-box-archive"></i></button>
                <button type="button" class="mail-ghost mail-icon-btn" v-on:click="bulkForActive('trash')" aria-label="[[ t('trash') ]]"><i class="fa-regular fa-trash-can"></i></button>
                <button type="button" class="mail-primary" v-on:click="requestZip" :disabled="state.zip.polling">
                    <i class="fa-solid fa-file-zipper"></i><span>[[ t('download_all') ]]</span>
                </button>
            </div>
        </header>

        <div class="mail-messages">
            <article class="mail-message" v-for="mail in state.mails" :key="mail.id">
                <div class="mail-message-head">
                    <div class="mail-avatar">[[ initials(mail.sender.name) ]]</div>
                    <div>
                        <strong>[[ mail.sender.name || t('unknown') ]]</strong>
                        <p class="mail-message-recipients">
                            <span v-for="recipient in mail.recipients" :key="recipient.id" class="mail-chip">
                                [[ t(recipient.kind) ]]: [[ recipient.recipient_name ]]
                            </span>
                        </p>
                    </div>
                    <time class="mail-message-time">[[ formatDate(mail.created_at) ]]</time>
                </div>
                <div class="mail-message-body" v-html="mail.body_html"></div>
                <div class="mail-attachment-strip" v-if="mail.attachments.length">
                    <button type="button" class="mail-attachment" v-for="attachment in mail.attachments" :key="attachment.id"
                            v-on:click="previewAttachment(attachment)">
                        <i :class="attachmentIcon(attachment.mime)"></i>
                        <span>[[ attachment.original_name ]]</span>
                        <small>[[ formatSize(attachment.size) ]]</small>
                        <a :href="attachment.download_url" v-on:click.stop download :aria-label="t('download')">
                            <i class="fa-solid fa-download"></i>
                        </a>
                    </button>
                </div>
                <p class="mail-seen" v-if="mail.read_receipt_requested && mail.recipients.some(function (r) { return r.read_at; })">
                    [[ t('seen_at') ]]: [[ formatDate(mail.recipients.filter(function (r) { return r.read_at; })[0].read_at) ]]
                </p>
            </article>
        </div>

        <div class="mail-typing" v-if="state.typing.length" aria-live="polite">
            <span class="mail-typing-dots"><i></i><i></i><i></i></span>
            [[ state.typing.join(', ') ]] [[ t('typing') ]]
        </div>

        <div class="mail-reply-box">
            <!-- <textarea class="mail-input mail-reply-input" v-model="state.replyBody"
                      v-on:input="notifyTyping"
                      placeholder="{{ __('label.reply_placeholder') }}" :aria-label="t('reply')"></textarea> -->
            <div class="mail-reply-actions">
                <button type="button" class="mail-primary" v-on:click="openCompose('reply')" >[[ t('reply') ]]</button>
                <button type="button" class="mail-ghost" v-on:click="openCompose('reply_all')">[[ t('reply_all') ]]</button>
                <!-- <button type="button" class="mail-ghost" v-on:click="openCompose('forward')">[[ t('forward') ]]</button> -->
            </div>
        </div>
    </section>

    <section class="mail-thread-pane mail-thread-empty" v-else>
        <div class="mail-empty">
            <i class="fa-regular fa-paper-plane"></i>
            <p>[[ t('select_conversation_hint') ]]</p>
        </div>
    </section>
</template>

<template id="tpl-mail-compose">
    <section class="mail-compose-window" v-show="state.compose.open" :class="{ 'is-minimized': state.compose.minimized }"
             role="dialog" aria-modal="true" aria-label="[[ t('compose') ]]">
        <header class="mail-compose-head">
            <strong>[[ t('compose') ]]</strong>
            <div>
                <button type="button" class="mail-ghost mail-icon-btn" v-on:click="toggleComposeMinimize" :aria-label="t('minimize')"><i class="fa-solid fa-minus"></i></button>
                <button type="button" class="mail-ghost mail-icon-btn" v-on:click="closeCompose" :aria-label="t('close')"><i class="fa-solid fa-xmark"></i></button>
            </div>
        </header>

        <div class="mail-compose-body" v-show="!state.compose.minimized">
            <div class="mail-field mail-recipient-field">
                <div class="mail-tabs" role="tablist" :aria-label="t('recipients')">
                    <button v-for="field in ['to', 'cc', 'bcc']" :key="field"
                            type="button"
                            role="tab"
                            class="mail-tab"
                            :class="{ 'is-active': state.compose.activeField === field, 'has-value': state.compose[field].length }"
                            :aria-selected="state.compose.activeField === field"
                            v-on:click="state.compose.activeField = field">
                        [[ t(field) ]]
                        <span class="mail-tab-count" v-if="state.compose[field].length">[[ state.compose[field].length ]]</span>
                    </button>
                </div>

                <div class="mail-chip-input">
                    <span class="mail-recipient-chip" v-for="(recipient, index) in state.compose[state.compose.activeField]" :key="state.compose.activeField+'-'+recipient.type+'-'+recipient.id">
                        [[ recipient.name || recipient.type ]]
                        <button type="button" v-on:click="removeRecipient(state.compose.activeField, index)" :aria-label="t('remove')">×</button>
                    </span>
                    <input type="text" class="mail-input mail-recipient-input"
                           v-model="state.recipient[state.compose.activeField].query"
                           v-on:input="searchRecipients(state.compose.activeField)"
                           v-on:keydown.enter.prevent="pickFirstRecipient(state.compose.activeField)"
                           :placeholder="state.compose.activeField === 'to' ? t('name_or_email') : ''">
                    <ul class="mail-autocomplete" v-if="state.recipient[state.compose.activeField].results.length">
                        <li v-for="result in state.recipient[state.compose.activeField].results" :key="result.type+'-'+result.id">
                            <button type="button" v-on:click="addRecipient(state.compose.activeField, result)">
                                [[ result.name || result.email ]] <small>[[ t(result.type) ]]</small>
                            </button>
                        </li>
                    </ul>
                </div>
            </div>

            <div class="mail-field">
                <label>[[ t('subject') ]]</label>
                <input type="text" class="mail-input" v-model="state.compose.subject" maxlength="255">
            </div>

            <div class="mail-compose-row">
                <label class="mail-check-inline">
                    <input type="checkbox" v-model="state.compose.readReceipt"> [[ t('read_receipt') ]]
                </label>
                <select class="mail-input mail-priority" v-model="state.compose.priority" :aria-label="t('priority')">
                    <option value="high">[[ t('priority_high') ]]</option>
                    <option value="normal">[[ t('priority_normal') ]]</option>
                    <option value="low">[[ t('priority_low') ]]</option>
                </select>
            </div>

            <div id="compose-editor" class="mail-editor"></div>

            <div class="mail-upload-list" v-if="state.compose.attachments.length">
                <div class="mail-upload" v-for="(attachment, index) in state.compose.attachments" :key="attachment.id">
                    <i :class="attachmentIcon(attachment.mime)"></i>
                    <span>[[ attachment.original_name ]]</span>
                    <progress v-if="attachment.progress < 100" :value="attachment.progress" max="100"></progress>
                    <button type="button" v-on:click="removeAttachment(index)" :aria-label="t('remove_attachment')">×</button>
                </div>
            </div>

            <input type="file" id="compose-file-input" name="files[]" multiple class="mail-file-input">

            <footer class="mail-compose-foot">
                <button type="button" class="mail-primary" v-on:click="sendMail" :disabled="state.sending">
                    <i class="fa-solid fa-paper-plane"></i><span>[[ t('send') ]]</span>
                </button>
                <button type="button" class="mail-ghost" v-on:click="saveDraft(true)">[[ t('drafts') ]]</button>
                <button type="button" class="mail-ghost mail-icon-btn" v-on:click="triggerAttachment" :aria-label="t('attachment')" :title="t('attachment')">
                    <i class="fa-solid fa-paperclip"></i>
                </button>
                <span class="mail-autosave" v-if="state.autosavedAt">[[ t('saved') ]] [[ state.autosavedAt ]]</span>
            </footer>
        </div>
    </section>
</template>

<template id="tpl-mail-attachment-previewer">
    <div class="mail-lightbox" v-if="state.lightbox" role="dialog" aria-modal="true" :aria-label="t('attachment_preview')" v-on:click.self="closePreview">
        <div class="mail-lightbox-inner">
            <header>
                <strong>[[ state.lightbox.name ]]</strong>
                <a :href="state.lightbox.url" download class="mail-ghost"><i class="fa-solid fa-download"></i></a>
                <button type="button" class="mail-ghost" v-on:click="closePreview" :aria-label="t('close')">×</button>
            </header>
            <img v-if="state.lightbox.kind === 'image'" :src="state.lightbox.url" :alt="state.lightbox.name">
            <video v-else-if="state.lightbox.kind === 'video'" :src="state.lightbox.url" controls></video>
            <audio v-else-if="state.lightbox.kind === 'audio'" :src="state.lightbox.url" controls></audio>
            <iframe v-else-if="state.lightbox.kind === 'pdf'" :src="state.lightbox.url" :title="t('pdf_preview')"></iframe>
            <div v-else class="mail-empty">
                <p>[[ t('no_preview') ]]</p>
                <a :href="state.lightbox.url" download class="mail-primary">[[ t('download') ]]</a>
            </div>
        </div>
    </div>
</template>

<script src="https://cdn.jsdelivr.net/npm/vue@3/dist/vue.global.prod.js"></script>
<script src="https://cdn.jsdelivr.net/npm/quill@2/dist/quill.js"></script>
<script src="{{ asset('assets/js/mail-app.js') }}"></script>
