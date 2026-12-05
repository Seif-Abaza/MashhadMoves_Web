<header class="header">
    <div class="title-control">
        <button class="btn side-toggle" aria-label="Toggle Sidebar">
            <span></span>
            <span></span>
            <span></span>
        </button>

        <a href="{{route('producer.dashboard')}}" class="side-logo primary-color">
            <h3>{{ App_Name() }}</h3>
        </a>
 
        <h1 class="page-title">@yield('page_title')</h1>

        @if( env('DEMO_MODE') == 'ON')
            <div class="version-badge ml-2">
                <span>v{{ env('VERSION', '1.0') }}</span>
            </div>
        @endif
    </div>
    <div class="head-control">

        @if( env('DEMO_MODE') == 'ON')
            <div class="demo-mode-box mr-2">
                <span>{{__('label.demo_mode')}}</span>
            </div>
        @endif

        <!-- Theme Switcher -->
        <div class="theme-switcher" role="group" aria-label="Dashboard theme">
            <button type="button" data-theme-set="light" aria-pressed="false" title="Light Mode" aria-label="Light Mode">
                <span class="theme-icon" aria-hidden="true">&#9788;</span>
                <span class="theme-label">Light</span>
            </button>
            <button type="button" data-theme-set="dark" aria-pressed="false" title="Dark Mode" aria-label="Dark Mode">
                <span class="theme-icon" aria-hidden="true">&#9790;</span>
                <span class="theme-label">Dark</span>
            </button>
        </div>

        <!-- Notifications -->
        <a href="{{ route('producer.notification.index') }}" class="btn head-btn mr-2" title="{{ __('label.notifications') }}">
            <i class="fa-solid fa-bell fa-xl primary-color"></i>
            @if(($producerUnreadNotifications ?? 0) > 0)
                <span class="badge badge-warning text-dark" style="font-size:10px;">{{ $producerUnreadNotifications }}</span>
            @endif
        </a>

        <!-- Internal Mail -->
        @include('partials.mail.notify-bell', ['portal' => 'producer'])

        <!-- Profile -->
        <div class="dropdown dropright">
            <a href="#" class="btn head-btn head-avatar-btn" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                <i class="fa-solid fa-user fa-xl primary-color" class="avatar-img"></i>
            </a>

            <div class="dropdown-menu p-2 mt-2" aria-labelledby="dropdownMenuLink">
                <a class="dropdown-item assest-color" href="{{ route('producer.profile.index') }}">
                    <span><i class="fa-solid fa-user fa-xl mr-2"></i></span>
                    {{__('label.profile')}}
                </a>
                <a class="dropdown-item assest-color" href="{{ route('producer.logout') }}">
                    <span><i class="fa-solid fa-arrow-right-from-bracket fa-xl mr-2"></i></span>
                    {{__('label.logout')}}
                </a>
            </div>
        </div>
    </div>
</header>