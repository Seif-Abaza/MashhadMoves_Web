<div class="sidebar">
    <div class="side-head">
        <a href="{{ route('admin.dashboard') }}" class="primary-color side-logo">
            <h3>{{ App_Name() }}</h3>
        </a>
        <button class="btn side-toggle" aria-label="Close Sidebar">
            <span></span>
            <span></span>
            <span></span>
        </button>
    </div>

    <ul class="side-menu mt-3">
        <li class="side_line {{ request()->routeIs('admin.dashboard') ? 'active' : '' }}{{ request()->routeIs('admin.profile*') ? 'active' : '' }}">
            <a href="{{ route('admin.dashboard')}}">
                <i class="fa-solid fa-house fa-xl menu-icon"></i>
                <span>{{__('label.dashboard')}}</span>
            </a>
        </li>

        <p class="partition"><span>{{__('label.content_management')}}</span></p>

        <li class="side_line {{ request()->routeIs('admin.type*') ? 'active' : '' }}">
            <a href="{{ route('admin.type.index') }}">
                <i class="fa-solid fa-t fa-xl menu-icon"></i>
                <span>{{__('label.types')}}</span>
            </a>
        </li>

        <li class="dropdown {{ request()->routeIs('admin.category*') ? 'active' : '' }}{{ request()->routeIs('admin.language*') ? 'active' : '' }}{{ request()->routeIs('admin.cast*') ? 'active' : '' }}{{ request()->routeIs('admin.season*') ? 'active' : '' }}{{ request()->routeIs('admin.channel*') ? 'active' : '' }}">
            <a href="javascript:void(0);" class="dropdown-toggle" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                <i class="fa-solid fa-gear fa-xl menu-icon"></i>
                <span>{{__('label.content_setup')}}</span>
            </a>
            <ul class="dropdown-menu side-submenu {{ request()->routeIs('admin.category*') ? 'show' : '' }}{{ request()->routeIs('admin.language*') ? 'show' : '' }}{{ request()->routeIs('admin.cast*') ? 'show' : '' }}{{ request()->routeIs('admin.season*') ? 'show' : '' }}{{ request()->routeIs('admin.channel*') ? 'show' : '' }}">
                <li class="side_line {{ request()->routeIs('admin.category*') ? 'active' : '' }}">
                    <a href="{{ route('admin.category.index') }}" class="dropdown-item">
                        <i class="fa-solid fa-list fa-xl submenu-icon"></i>
                        <span>{{__('label.categories')}}</span>
                    </a>
                </li>
                <li class="side_line {{ request()->routeIs('admin.language*') ? 'active' : '' }}">
                    <a href="{{ route('admin.language.index') }}" class="dropdown-item">
                        <i class="fa-solid fa-globe fa-xl submenu-icon"></i>
                        <span>{{__('label.languages')}}</span>
                    </a>
                </li>
                <li class="side_line {{ request()->routeIs('admin.cast*') ? 'active' : '' }}">
                    <a href="{{ route('admin.cast.index') }}" class="dropdown-item">
                        <i class="fa-solid fa-user-tie fa-xl submenu-icon"></i>
                        <span>{{__('label.cast')}}</span>
                    </a>
                </li>
                <li class="side_line {{ request()->routeIs('admin.season*') ? 'active' : '' }}">
                    <a href="{{ route('admin.season.index') }}" class="dropdown-item">
                        <i class="fa-solid fa-list-ol fa-xl submenu-icon"></i>
                        <span>{{__('label.seasons')}}</span>
                    </a>
                </li>
                <li class="side_line {{ request()->routeIs('admin.channel*') ? 'active' : '' }}">
                    <a href="{{ route('admin.channel.index') }}" class="dropdown-item">
                        <i class="fa-solid fa-tower-broadcast fa-xl submenu-icon"></i>
                        <span>{{__('label.channels')}}</span>
                    </a>
                </li>

            </ul>
        </li>

        <li class="dropdown {{ request()->routeIs('admin.banner*') ? 'active' : '' }}{{ request()->routeIs('admin.section*') ? 'active' : '' }}">
            <a href="javascript:void(0);" class="dropdown-toggle" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                <i class="fa-solid fa-panorama fa-xl menu-icon"></i>
                <span>{{__('label.content_display')}}</span>
            </a>
            <ul class="dropdown-menu side-submenu {{ request()->routeIs('admin.banner*') ? 'show' : '' }}{{ request()->routeIs('admin.section*') ? 'show' : '' }}">
                <li class="side_line {{ request()->routeIs('admin.banner*') ? 'active' : '' }}">
                    <a href="{{ route('admin.banner.index') }}" class="dropdown-item">
                        <i class="fa-solid fa-panorama fa-xl submenu-icon"></i>
                        <span>{{__('label.banners')}}</span>
                    </a>
                </li>
                <li class="side_line {{ request()->routeIs('admin.section*') ? 'active' : '' }}">
                    <a href="{{ route('admin.section.index') }}" class="dropdown-item">
                        <i class="fa-solid fa-layer-group fa-xl submenu-icon"></i>
                        <span>{{__('label.sections')}}</span>
                    </a>
                </li>
            </ul>
        </li>

        <li class="dropdown {{ request()->routeIs('admin.video*') ? 'active' : '' }}{{ request()->routeIs('admin.tvshow*') ? 'active' : '' }}{{ request()->routeIs('admin.shorts*') ? 'active' : '' }}">
            <a href="javascript:void(0);" class="dropdown-toggle" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                <i class="fa-solid fa-film fa-xl menu-icon"></i>
                <span>{{__('label.content_library')}}</span>
            </a>
            <ul class="dropdown-menu side-submenu {{ request()->routeIs('admin.video*') ? 'show' : '' }}{{ request()->routeIs('admin.tvshow*') ? 'show' : '' }}{{ request()->routeIs('admin.shorts*') ? 'show' : '' }}">
                <?php $type = Get_Type_List(); ?>
                @foreach($type as $value)

                @if($value['type'] == 1)
                <li class="side_line {{ request('type_id') == $value['id'] ? 'active' : '' }}">
                    <a href="{{ route('admin.video.index', ['type_id' => $value['id'] ]) }}" class="dropdown-item">
                        <i class="fa-solid fa-video fa-xl submenu-icon"></i>
                        <span>{{ $value['name'] }}</span>
                    </a>
                </li>
                @endif

                @if($value['type'] == 2)
                <li class="side_line {{ request('type_id') == $value['id'] ? 'active' : '' }}">
                    <a href="{{ route('admin.tvshow.index', ['type_id' => $value['id'] ]) }}" class="dropdown-item">
                        <i class="fa-solid fa-tv fa-xl submenu-icon"></i>
                        <span>{{ $value['name'] }}</span>
                    </a>
                </li>
                @endif

                @if($value['type'] == 5 || $value['type'] == 6 || $value['type'] == 7)
                <li class="dropdown {{ request('type_id') == $value['id'] ? 'active' : '' }}">
                    <a href="javascript:void(0);" class="dropdown-toggle" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                        @if($value['type'] == 5)
                        <i class="fa-solid fa-clapperboard fa-xl submenu-icon"></i>
                        @elseif($value['type'] == 6)
                        <i class="fa-solid fa-film fa-xl submenu-icon"></i>
                        @elseif($value['type'] == 7)
                        <i class="fa-solid fa-children fa-xl submenu-icon"></i>
                        @endif
                        <span>{{ $value['name'] }}</span>
                    </a>
                    <ul class="dropdown-menu side-submenu {{ request('type_id') == $value['id'] ? 'show' : '' }}">
                        <li class="side_line {{ request('type_id') == $value['id'] && request()->routeIs('admin.video*') ? 'active' : '' }}">
                            <a href="{{ route('admin.video.index', ['type_id' => $value['id'] ]) }}" class="dropdown-item">
                                <i class="fa-solid fa-video fa-xl submenu-icon"></i>
                                <span>{{__('label.movies')}}</span>
                            </a>
                        </li>
                        <li class="side_line {{ request('type_id') == $value['id'] && request()->routeIs('admin.tvshow*') ? 'active' : '' }}">
                            <a href="{{ route('admin.tvshow.index', ['type_id' => $value['id'] ]) }}" class="dropdown-item">
                                <i class="fa-solid fa-tv fa-xl submenu-icon"></i>
                                <span>{{__('label.tv_show')}}</span>
                            </a>
                        </li>
                    </ul>
                </li>
                @endif

                @if($value['type'] == 8)
                <li class="side_line {{ request('type_id') == $value['id'] ? 'active' : '' }}">
                    <a href="{{ route('admin.shorts.index', ['type_id' => $value['id'] ]) }}" class="dropdown-item">
                        <i class="fa-solid fa-bolt fa-xl submenu-icon"></i>
                        <span>{{ $value['name'] }}</span>
                    </a>
                </li>
                @endif
                @endforeach
            </ul>
        </li>

        <p class="partition"><span>{{__('label.users_and_profiles')}}</span></p>

        <li class="dropdown {{ request()->routeIs('admin.user*') ? 'active' : '' }}{{ request()->routeIs('admin.producer*') ? 'active' : '' }}{{ request()->routeIs('admin.avatar*') ? 'active' : '' }}">
            <a href="javascript:void(0);" class="dropdown-toggle" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                <i class="fa-solid fa-users fa-xl menu-icon"></i>
                <span>{{__('label.users_and_profiles')}}</span>
            </a>
            <ul class="dropdown-menu side-submenu {{ request()->routeIs('admin.user*') ? 'show' : '' }}{{ request()->routeIs('admin.producer*') ? 'show' : '' }}{{ request()->routeIs('admin.avatar*') ? 'show' : '' }}">
                <li class="side_line {{ request()->routeIs('admin.user*') ? 'active' : '' }}">
                    <a href="{{ route('admin.user.index') }}" class="dropdown-item">
                        <i class="fa-solid fa-users fa-xl submenu-icon"></i>
                        <span>{{__('label.users')}}</span>
                    </a>
                </li>
                <li class="side_line {{ request()->routeIs('admin.producer*') ? 'active' : '' }}">
                    <a href="{{ route('admin.producer.index') }}" class="dropdown-item">
                        <i class="fa-solid fa-user-shield fa-xl submenu-icon"></i>
                        <span>{{__('label.producers')}}</span>
                    </a>
                </li>
                <li class="side_line {{ request()->routeIs('admin.avatar*') ? 'active' : '' }}">
                    <a href="{{ route('admin.avatar.index') }}" class="dropdown-item">
                        <i class="fa-solid fa-user-plus fa-xl submenu-icon"></i>
                        <span>{{__('label.avatars')}}</span>
                    </a>
                </li>
            </ul>
        </li>

        <p class="partition"><span>{{__('label.engagement')}}</span></p>

        <li class="dropdown {{ request()->routeIs('admin.notification.*') ? 'active' : '' }}{{ request()->routeIs('admin.reviews*') ? 'active' : '' }}{{ request()->routeIs('admin.refer-earn*') ? 'active' : '' }}">
            <a href="javascript:void(0);" class="dropdown-toggle" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                <i class="fa-solid fa-star fa-xl menu-icon"></i>
                <span>{{__('label.user_engagement')}}</span>
            </a>
            <ul class="dropdown-menu side-submenu {{ request()->routeIs('admin.notification.*') ? 'show' : '' }}{{ request()->routeIs('admin.reviews*') ? 'show' : '' }}{{ request()->routeIs('admin.refer-earn*') ? 'show' : '' }}">
                <li class="side_line {{ request()->routeIs('admin.notification.*') ? 'active' : '' }}">
                    <a href="{{ route('admin.notification.index') }}" class="dropdown-item">
                        <i class="fa-solid fa-bell fa-xl submenu-icon"></i>
                        <span>{{__('label.notifications')}}</span>
                    </a>
                </li>
                <li class="side_line {{ request()->routeIs('admin.reviews*') ? 'active' : '' }}">
                    <a href="{{ route('admin.reviews.index') }}" class="dropdown-item">
                        <i class="fa-solid fa-star fa-xl submenu-icon"></i>
                        <span>{{__('label.reviews')}}</span>
                        @php $pending_reviews = \Illuminate\Support\Facades\DB::table('tbl_review')->where('status', 0)->count(); @endphp
                        @if($pending_reviews > 0)
                        <span class="badge badge-warning text-dark ml-2" style="font-size:12px;">{{ $pending_reviews }}</span>
                        @endif
                    </a>
                </li>
                <li class="side_line {{ request()->routeIs('admin.refer-earn*') ? 'active' : '' }}">
                    <a href="{{ route('admin.refer-earn.index') }}" class="dropdown-item">
                        <i class="fa-solid fa-gift fa-xl submenu-icon"></i>
                        <span>{{__('label.refer_earn')}}</span>
                    </a>
                </li>
            </ul>
        </li>

        <p class="partition"><span>{{__('label.messages_and_ticketing')}}</span></p>

        <li class="dropdown {{ request()->routeIs('admin.message*') ? 'active' : '' }}">
            <a href="javascript:void(0);" class="dropdown-toggle" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                <i class="fa-solid fa-envelope fa-xl menu-icon"></i>
                <span>{{__('label.messages_and_ticketing')}}</span>
            </a>
            <ul class="dropdown-menu side-submenu {{ request()->routeIs('admin.message*') ? 'show' : '' }}">
                <li class="side_line {{ request()->routeIs('admin.message.index') ? 'active' : '' }}">
                    <a href="{{ route('admin.message.index') }}" class="dropdown-item">
                        <i class="fa-solid fa-inbox fa-xl submenu-icon"></i>
                        <span>{{__('label.module_messages')}}</span>
                    </a>
                </li>
            </ul>
        </li>

        <p class="partition"><span>{{__('label.monetization_and_finance')}}</span></p>

        <li class="dropdown {{ request()->routeIs('admin.coupon*') ? 'active' : '' }}{{ request()->routeIs('admin.rent-price-list*') ? 'active' : '' }}{{ request()->routeIs('admin.rent-transaction*') ? 'active' : '' }}{{ request()->routeIs('admin.package*') ? 'active' : '' }}{{ request()->routeIs('admin.transaction*') ? 'active' : '' }}{{ request()->routeIs('admin.payment*') ? 'active' : '' }}{{ request()->routeIs('admin.wallet-transaction*') ? 'active' : '' }}{{ request()->routeIs('admin.withdrawal*') ? 'active' : '' }}">
            <a href="javascript:void(0);" class="dropdown-toggle" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                <i class="fa-solid fa-money-bill fa-xl menu-icon"></i>
                <span>{{__('label.financial_management')}}</span>
            </a>
            <ul class="dropdown-menu side-submenu {{ request()->routeIs('admin.coupon*') ? 'show' : '' }}{{ request()->routeIs('admin.rent-price-list*') ? 'show' : '' }}{{ request()->routeIs('admin.rent-transaction*') ? 'show' : '' }}{{ request()->routeIs('admin.package*') ? 'show' : '' }}{{ request()->routeIs('admin.transaction*') ? 'show' : '' }}{{ request()->routeIs('admin.payment*') ? 'show' : '' }}{{ request()->routeIs('admin.wallet-transaction*') ? 'show' : '' }}{{ request()->routeIs('admin.withdrawal*') ? 'show' : '' }}">
                <li class="side_line {{ request()->routeIs('admin.coupon*') ? 'active' : '' }}">
                    <a href="{{ route('admin.coupon.index') }}" class="dropdown-item">
                        <i class="fa-solid fa-ticket fa-xl submenu-icon"></i>
                        <span>{{__('label.coupons')}}</span>
                    </a>
                </li>
                <li class="side_line {{ request()->routeIs('admin.rent-price-list*') ? 'active' : '' }}">
                    <a href="{{ route('admin.rent-price-list.index') }}" class="dropdown-item">
                        <i class="fa-solid fa-money-check-dollar fa-xl submenu-icon"></i>
                        <span>{{__('label.rent_price_list')}}</span>
                    </a>
                </li>
                <li class="side_line {{ request()->routeIs('admin.rent-transaction*') ? 'active' : '' }}">
                    <a href="{{ route('admin.rent-transaction.index') }}" class="dropdown-item">
                        <i class="fa-solid fa-wallet fa-xl submenu-icon"></i>
                        <span>{{__('label.rent_transaction')}}</span>
                    </a>
                </li>
                <li class="side_line {{ request()->routeIs('admin.package*') ? 'active' : '' }}">
                    <a href="{{ route('admin.package.index') }}" class="dropdown-item">
                        <i class="fa-solid fa-box-archive fa-xl submenu-icon"></i>
                        <span>{{__('label.subscription')}}</span>
                    </a>
                </li>
                <li class="side_line {{ request()->routeIs('admin.transaction*') ? 'active' : '' }}">
                    <a href="{{ route('admin.transaction.index') }}" class="dropdown-item">
                        <i class="fa-solid fa-wallet fa-xl submenu-icon"></i>
                        <span>{{__('label.transactions')}}</span>
                    </a>
                </li>
                <li class="side_line {{ request()->routeIs('admin.payment*') ? 'active' : '' }}">
                    <a href="{{ route('admin.payment.index') }}" class="dropdown-item">
                        <i class="fa-solid fa-money-bill-wave fa-xl submenu-icon"></i>
                        <span>{{__('label.payments')}}</span>
                    </a>
                </li>
                <li class="side_line {{ request()->routeIs('admin.wallet-transaction*') ? 'active' : '' }}">
                    <a href="{{ route('admin.wallet-transaction.index') }}" class="dropdown-item">
                        <i class="fa-solid fa-coins fa-xl submenu-icon"></i>
                        <span>{{__('label.wallet_transactions')}}</span>
                    </a>
                </li>
                <li class="side_line {{ request()->routeIs('admin.withdrawal*') ? 'active' : '' }}">
                    <a href="{{ route('admin.withdrawal.index') }}" class="dropdown-item">
                        <i class="fa-solid fa-right-left fa-xl submenu-icon"></i>
                        <span>{{__('label.withdrawals')}}</span>
                    </a>
                </li>
            </ul>
        </li>

        <p class="partition"><span>{{__('label.settings')}}</span></p>

        <li class="dropdown {{ request()->routeIs('admin.appsetting*') ? 'active' : '' }}{{ request()->routeIs('admin.panel.setting*') ? 'active' : '' }}{{ request()->routeIs('admin.system.setting*') ? 'active' : '' }}{{ request()->routeIs('admin.notificationconfiguration*') ? 'active' : '' }}{{ request()->routeIs('admin.page*') ? 'active' : '' }}">
            <a href="javascript:void(0);" class="dropdown-toggle" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                <i class="fa-solid fa-gear fa-xl menu-icon"></i>
                <span>{{__('label.settings')}}</span>
            </a>
            <ul class="dropdown-menu side-submenu {{ request()->routeIs('admin.appsetting*') ? 'show' : '' }}{{ request()->routeIs('admin.panel.setting*') ? 'show' : '' }}{{ request()->routeIs('admin.system.setting*') ? 'show' : '' }}{{ request()->routeIs('admin.notificationconfiguration*') ? 'show' : '' }}{{ request()->routeIs('admin.page*') ? 'show' : '' }}">
                <li class="side_line {{ request()->routeIs('admin.appsetting*') ? 'active' : '' }}">
                    <a href="{{ route('admin.appsetting') }}" class="dropdown-item">
                        <i class="fa-solid fa-gear fa-xl submenu-icon"></i>
                        <span>{{__('label.app_settings')}}</span>
                    </a>
                </li>
                <li class="side_line {{ request()->routeIs('admin.panel.setting*') ? 'active' : '' }}">
                    <a href="{{ route('admin.panel.setting.index') }}" class="dropdown-item">
                        <i class="fa-solid fa-palette fa-xl submenu-icon"></i>
                        <span>{{__('label.panel_settings')}}</span>
                    </a>
                </li>
                <li class="side_line {{ request()->routeIs('admin.system.setting*') ? 'active' : '' }}">
                    <a href="{{ route('admin.system.setting.index') }}" class="dropdown-item">
                        <i class="fa-solid fa-screwdriver-wrench fa-xl submenu-icon"></i>
                        <span>{{__('label.system_settings')}}</span>
                    </a>
                </li>
                <li class="side_line {{ request()->routeIs('admin.notificationconfiguration*') ? 'active' : '' }}">
                    <a href="{{ route('admin.notificationconfiguration.index') }}" class="dropdown-item">
                        <i class="fa-solid fa-bell fa-xl submenu-icon"></i>
                        <span>{{__('label.notification_setting')}}</span>
                    </a>
                </li>
                <li class="side_line {{ request()->routeIs('admin.page*') ? 'active' : '' }}">
                    <a href="{{ route('admin.page.index') }}" class="dropdown-item">
                        <i class="fa-solid fa-book-open-reader fa-xl submenu-icon"></i>
                        <span>{{__('label.page')}}</span>
                    </a>
                </li>
            </ul>
        </li>

        <li class="dropdown {{ request()->routeIs('admin.admob*') ? 'active' : '' }}">
            <a href="javascript:void(0);" class="dropdown-toggle" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                <i class="fa-brands fa-square-google-plus fa-xl menu-icon"></i>
                <span>{{__('label.advertising')}}</span>
            </a>
            <ul class="dropdown-menu side-submenu {{ request()->routeIs('admin.admob*') ? 'show' : '' }}">
                <li class="side_line {{ request()->routeIs('admin.admob*') ? 'active' : '' }}">
                    <a href="{{ route('admin.admob.index') }}" class="dropdown-item">
                        <i class="fa-brands fa-square-google-plus fa-xl submenu-icon"></i>
                        <span>{{__('label.admob')}}</span>
                    </a>
                </li>
            </ul>
        </li>

        <li class="dropdown {{ request()->routeIs('admin.role*') ? 'active' : '' }}{{ request()->routeIs('admin.system-user*') ? 'active' : '' }}">
            <a href="javascript:void(0);" class="dropdown-toggle" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                <i class="fa-solid fa-user-shield fa-xl menu-icon"></i>
                <span>{{__('label.access_control')}}</span>
            </a>
            <ul class="dropdown-menu side-submenu {{ request()->routeIs('admin.role*') ? 'show' : '' }}{{ request()->routeIs('admin.system-user*') ? 'show' : '' }}">
                <li class="side_line {{ request()->routeIs('admin.role*') ? 'active' : '' }}">
                    <a href="{{ route('admin.role.index') }}" class="dropdown-item">
                        <i class="fa-solid fa-user-shield fa-xl submenu-icon"></i>
                        <span>{{__('label.roles')}}</span>
                    </a>
                </li>
                <li class="side_line {{ request()->routeIs('admin.system-user*') ? 'active' : '' }}">
                    <a href="{{ route('admin.system-user.index') }}" class="dropdown-item">
                        <i class="fa-solid fa-users-gear fa-xl submenu-icon"></i>
                        <span>{{__('label.system_users')}}</span>
                    </a>
                </li>
                <li class="side_line {{ request()->routeIs('admin.device.analytics*') ? 'active' : '' }}">
                    <a href="{{ route('admin.device.analytics.index') }}" class="dropdown-item">
                        <i class="fa-solid fa-mobile-screen-button fa-xl submenu-icon"></i>
                        <span>{{__('label.device_analytics')}}</span>
                    </a>
                </li>
            </ul>
        </li>

        <li>
            <a href="{{ route('admin.logout') }}" onclick="event.preventDefault(); document.getElementById('logout-form').submit();">
                <i class="fa-solid fa-arrow-right-from-bracket fa-xl menu-icon"></i>
                <span>{{__('label.logout')}}</span>
            </a>

            <form id="logout-form" action="{{ route('admin.logout') }}" method="GET" class="d-none">
                <input type="hidden" name="_token" value="{{ csrf_token() }}">
            </form>
        </li>
    </ul>
</div>
