<?php

/*
|--------------------------------------------------------------------------
| Access Control - permission catalogue
|--------------------------------------------------------------------------
|
| Module keys and actions mirror the "Assign Permissions" matrix used by
| the platform's Role screen. The route prefixes map an admin route name
| to the module it belongs to, so the permission middleware can resolve
| the required capability from the route itself.
|
*/

return [

    'actions' => [
        'can_view',
        'can_create',
        'can_edit',
        'can_delete',
        'can_status',
        'can_sort',
        'can_approve',
        'can_export',
    ],

    'modules' => [
        'dashboard'                 => ['can_view'],
        'messages'                  => ['can_view', 'can_create', 'can_edit'],
        'mails'                     => ['can_view', 'can_create', 'can_edit'],
        'type'                      => ['can_view', 'can_create', 'can_edit', 'can_delete', 'can_status', 'can_sort'],
        'category'                  => ['can_view', 'can_create', 'can_edit', 'can_delete', 'can_status', 'can_sort'],
        'language'                  => ['can_view', 'can_create', 'can_edit', 'can_delete', 'can_status', 'can_sort'],
        'cast'                      => ['can_view', 'can_create', 'can_edit', 'can_delete', 'can_status'],
        'season'                    => ['can_view', 'can_create', 'can_edit', 'can_delete', 'can_sort'],
        'channel'                   => ['can_view', 'can_create', 'can_edit', 'can_delete', 'can_status'],
        'banner'                    => ['can_view', 'can_create', 'can_delete', 'can_sort'],
        'section'                   => ['can_view', 'can_create', 'can_edit', 'can_delete', 'can_status', 'can_sort'],
        'video'                     => ['can_view', 'can_create', 'can_edit', 'can_delete', 'can_status', 'can_approve'],
        'tvshow'                    => ['can_view', 'can_create', 'can_edit', 'can_delete', 'can_status'],
        'tvshow_episode'            => ['can_view', 'can_create', 'can_edit', 'can_delete', 'can_status', 'can_sort'],
        'shorts'                    => ['can_view', 'can_create', 'can_edit', 'can_delete', 'can_status'],
        'shorts_episode'            => ['can_view', 'can_create', 'can_edit', 'can_delete', 'can_status', 'can_sort'],
        'user'                      => ['can_view', 'can_create', 'can_edit', 'can_delete', 'can_status'],
        'user_dashboard'            => ['can_view'],
        'producer'                  => ['can_view', 'can_create', 'can_edit', 'can_delete', 'can_status'],
        'producer_content'          => ['can_view', 'can_status'],
        'avatar'                    => ['can_view', 'can_create', 'can_edit', 'can_delete', 'can_status', 'can_sort'],
        'notification'              => ['can_view', 'can_create', 'can_delete'],
        'notification_setting'      => ['can_view', 'can_edit'],
        'review'                    => ['can_view', 'can_delete', 'can_approve'],
        'refer_earn'                => ['can_view'],
        'coupon'                    => ['can_view', 'can_create', 'can_edit', 'can_delete', 'can_status'],
        'rent_price_list'           => ['can_view', 'can_create', 'can_edit', 'can_delete', 'can_status'],
        'rent_transaction'          => ['can_view', 'can_create', 'can_delete'],
        'ppv'                       => ['can_view', 'can_create', 'can_edit', 'can_delete', 'can_status'],
        'package'                   => ['can_view', 'can_create', 'can_edit', 'can_delete', 'can_status'],
        'transaction'               => ['can_view', 'can_create', 'can_delete'],
        'payment'                   => ['can_view', 'can_edit'],
        'wallet_transaction'        => ['can_view'],
        'withdrawal'                => ['can_view', 'can_approve'],
        'app_setting'               => ['can_view', 'can_edit'],
        'panel_setting'             => ['can_view', 'can_edit'],
        'system_setting'            => ['can_view', 'can_delete', 'can_export'],
        'notification_configuration'=> ['can_view', 'can_edit'],
        'page'                      => ['can_view', 'can_create', 'can_edit', 'can_delete', 'can_status'],
        'page_setting'              => ['can_edit'],
        'admob_setting'             => ['can_view', 'can_edit'],
        'role'                      => ['can_view', 'can_create', 'can_edit', 'can_delete'],
        'system_user'               => ['can_view', 'can_create', 'can_edit', 'can_delete'],
        'device_analytics'          => ['can_view'],
    ],

    /*
     | Longest prefixes first so that, for example,
     | admin.tvshow.episode.index resolves to tvshow_episode rather than tvshow.
     */
    'route_modules' => [
        'admin.system-user'                 => 'system_user',
        'admin.user.dashboard'              => 'user_dashboard',
        'admin.producer.content'            => 'producer_content',
        'admin.notifications.setting'       => 'notification_setting',
        'admin.notificationconfiguration'   => 'notification_configuration',
        'admin.page.setting'                => 'page_setting',
        'admin.panel.setting'               => 'panel_setting',
        'admin.system.setting'              => 'system_setting',
        'admin.appsetting'                  => 'app_setting',
        'admin.wallet-transaction'          => 'wallet_transaction',
        'admin.rent-price-list'             => 'rent_price_list',
        'admin.rent-transaction'            => 'rent_transaction',
        'admin.refer-earn'                  => 'refer_earn',
        'admin.tvshow-episode'              => 'tvshow_episode',
        'admin.shorts-episode'              => 'shorts_episode',
        'admin.admob'                       => 'admob_setting',
        'admin.withdrawal'                  => 'withdrawal',
        'admin.transaction'                 => 'transaction',
        'admin.payment'                     => 'payment',
        'admin.package'                     => 'package',
        'admin.reviews'                     => 'review',
        'admin.review'                      => 'review',
        'admin.notification'                => 'notification',
        'admin.message'                     => 'messages',
        'admin.mail'                        => 'mails',
        'admin.ppv'                         => 'ppv',
        'admin.role'                        => 'role',
        'admin.coupon'                      => 'coupon',
        'admin.short'                       => 'shorts',
        'admin.shorts'                      => 'shorts',
        'admin.tvshow'                      => 'tvshow',
        'admin.video'                       => 'video',
        'admin.section'                     => 'section',
        'admin.channel'                     => 'channel',
        'admin.avatar'                      => 'avatar',
        'admin.cast'                        => 'cast',
        'admin.season'                      => 'season',
        'admin.language'                    => 'language',
        'admin.category'                    => 'category',
        'admin.producer'                    => 'producer',
        'admin.type'                        => 'type',
        'admin.user'                        => 'user',
        'admin.page'                        => 'page',
        'admin.dashboard'                   => 'dashboard',
        'admin.device.analytics'            => 'device_analytics',
    ],
];
