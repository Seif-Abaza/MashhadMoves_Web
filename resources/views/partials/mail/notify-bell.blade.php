@php
    $mailPortal = $portal ?? (request()->routeIs('admin.*') ? 'admin' : 'producer');
    $mailGuard = $mailPortal === 'admin' ? 'admin' : 'producer';
    $mailUserId = (int) auth($mailGuard)->id();
@endphp
<a href="{{ route($mailPortal.'.mail.index') }}" class="btn head-btn" style="position:relative" title="{{ __('label.internal_mail') }}">
    <i class="fa-solid fa-envelope fa-xl primary-color"></i>
    <span class="badge badge-warning text-dark" data-mail-unread style="font-size:10px; position:absolute; top:-4px; inset-inline-end:-2px; display:none;"></span>
</a>
<script>
    window.MailNotifyConfig = {
        portal: @json($mailPortal),
        user: { type: @json($mailPortal), id: @json($mailUserId) },
        unread: @json(route($mailPortal.'.mail.unreadCount'), JSON_UNESCAPED_SLASHES),
        settings: @json(route($mailPortal.'.mail.settings'), JSON_UNESCAPED_SLASHES),
        sound: @json(asset('assets/sound/message.mp3'), JSON_UNESCAPED_SLASHES),
        labels: {
            new_mail: @json(__('label.new_mail')),
            you_have_new_mail: @json(__('label.you_have_new_mail'))
        }
    };
</script>
