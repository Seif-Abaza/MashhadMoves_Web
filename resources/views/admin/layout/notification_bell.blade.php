{{-- Header notification bell. Data lives in JS (no queries in Blade); see admin-notifications.js --}}
<div class="dropdown dropright">
    <a href="#" class="btn head-btn notif-bell" id="notifBell" data-toggle="dropdown" aria-haspopup="true"
       aria-expanded="false" title="{{ __('label.notifications') }}"
       data-dropdown-url="{{ route('admin.notification.dropdown') }}"
       data-read-url="{{ route('admin.notification.read', '') }}"
       data-read-all-url="{{ route('admin.notification.read-all') }}">
        <i class="fa-solid fa-bell fa-xl primary-color"></i>
        <span class="badge badge-warning text-dark notif-badge" id="notifBadge" hidden>0</span>
    </a>

    <div class="dropdown-menu notif-dropdown p-0 mt-2" id="notifMenu" aria-labelledby="notifBell">
        <div class="notif-head d-flex justify-content-between align-items-center px-3 py-2">
            <strong class="assest-color">{{ __('label.notifications') }}</strong>
            <button type="button" class="btn btn-link btn-sm p-0" id="notifMarkAll">{{ __('label.mark_all_read') }}</button>
        </div>
        <div class="notif-list" id="notifList">
            <div class="px-3 py-3 text-muted">{{ __('label.loading') }}</div>
        </div>
        <a class="notif-footer dropdown-item text-center assest-color" href="{{ route('admin.notification.index') }}">
            {{ __('label.view_all_notifications') }}
        </a>
    </div>
</div>
