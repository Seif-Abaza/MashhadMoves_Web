@extends('admin.layout.page-app')
@section('page_title', __('label.device_analytics'))
@section('tab_title', __('label.device_analytics'))

@section('content')
    @include('admin.layout.sidebar')
    <div class="right-content">
        @include('admin.layout.header')

        <div class="body-content">
            <h1 class="page-title-sm">{{ __('label.device_analytics') }}</h1>

            <div class="row mb-4">
                @foreach([
                    ['total', $stats['total'], 'label.total_devices'],
                    ['active', $stats['active'], 'label.active_devices'],
                    ['mobile', $stats['mobile'], 'label.mobile_devices'],
                    ['tablet', $stats['tablet'], 'label.tablet_devices'],
                    ['tv', $stats['tv'], 'label.tv_devices'],
                    ['active_24h', $stats['active_24h'], 'label.active_24h'],
                    ['inactive_30d', $stats['inactive_30d'], 'label.inactive_30d'],
                    ['revoked', $stats['revoked'], 'label.revoked_devices'],
                ] as $card)
                    <div class="col-6 col-md-4 col-xl-3 mb-3">
                        <div class="db-stat-card">
                            <div class="db-stat-info">
                                <p class="db-stat-value">{{ No_Format($card[1]) }}</p>
                                <p class="db-stat-label">{{ __($card[2]) }}</p>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="row mb-4">
                <div class="col-md-6">
                    <div class="custom-border-card">
                        <div class="card-header"><i class="fa-solid fa-chart-bar"></i>{{ __('label.devices_by_platform') }}</div>
                        <div class="card-body">
                            @forelse($byPlatform as $row)
                                <div class="d-flex justify-content-between border-bottom py-2">
                                    <span>{{ $row->platform ?: __('label.unknown') }}</span><strong>{{ $row->total }}</strong>
                                </div>
                            @empty
                                <p class="text-muted mb-0">{{ __('label.no_data') }}</p>
                            @endforelse
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="custom-border-card">
                        <div class="card-header"><i class="fa-solid fa-chart-line"></i>{{ __('label.registration_trend') }}</div>
                        <div class="card-body">
                            @forelse($trend as $row)
                                <div class="d-flex justify-content-between border-bottom py-1">
                                    <span>{{ $row->day }}</span><strong>{{ $row->total }}</strong>
                                </div>
                            @empty
                                <p class="text-muted mb-0">{{ __('label.no_data') }}</p>
                            @endforelse
                        </div>
                    </div>
                </div>
            </div>

            <div class="card custom-border-card">
                <div class="card-header"><i class="fa-solid fa-mobile-screen"></i>{{ __('label.registered_devices') }}</div>
                <div class="card-body">
                    <form method="GET" class="page-search p-0 mb-3">
                        <input type="text" name="q" class="dl-input" value="{{ request('q') }}" placeholder="{{ __('label.search') }}">
                        <select name="device_type" class="dl-input">
                            <option value="">{{ __('label.all_type') }}</option>
                            <option value="1" @selected(request('device_type') === '1')>{{ __('label.mobile') }}</option>
                            <option value="5" @selected(request('device_type') === '5')>{{ __('label.tablet') }}</option>
                            <option value="4" @selected(request('device_type') === '4')>{{ __('label.tv') }}</option>
                        </select>
                        <select name="status" class="dl-input">
                            <option value="">{{ __('label.all_status') }}</option>
                            <option value="1" @selected(request('status') === '1')>{{ __('label.active') }}</option>
                            <option value="0" @selected(request('status') === '0')>{{ __('label.inactive') }}</option>
                        </select>
                        <button class="btn btn-default-white">{{ __('label.search') }}</button>
                    </form>

                    <div class="table-responsive">
                        <table class="table">
                            <thead><tr>
                                <th>#</th><th>{{ __('label.device_name') }}</th><th>{{ __('label.user') }}</th>
                                <th>{{ __('label.type') }}</th><th>{{ __('label.platform') }}</th>
                                <th>{{ __('label.last_seen') }}</th><th>{{ __('label.status') }}</th>
                            </tr></thead>
                            <tbody>
                                @forelse($devices as $device)
                                    <tr>
                                        <td>{{ $device->id }}</td>
                                        <td>{{ $device->device_name }}</td>
                                        <td>{{ $device->user?->user_name ?? '-' }}</td>
                                        <td>{{ $device->device_type }}</td>
                                        <td>{{ $device->platform ?? '-' }}</td>
                                        <td>{{ $device->last_seen_at?->diffForHumans() ?? '-' }}</td>
                                        <td>{!! $device->revoked_at ? '<span class="badge badge-danger">'.__('label.revoked').'</span>' : ($device->status == 1 ? '<span class="badge badge-success">'.__('label.active').'</span>' : '<span class="badge badge-secondary">'.__('label.inactive').'</span>') !!}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="7">{{ __('label.no_data') }}</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    {{ $devices->links() }}
                </div>
            </div>

            <div class="row mt-4">
                <div class="col-md-6">
                    <div class="custom-border-card">
                        <div class="card-header"><i class="fa-solid fa-clock-rotate-left"></i>{{ __('label.recent_pairing') }}</div>
                        <div class="card-body">
                            @forelse($recentPairing as $row)
                                <div class="d-flex justify-content-between border-bottom py-2">
                                    <span>{{ $row->device_name }} ({{ $row->platform }})</span>
                                    <small>{{ $row->created_at->diffForHumans() }}</small>
                                </div>
                            @empty
                                <p class="text-muted mb-0">{{ __('label.no_data') }}</p>
                            @endforelse
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="custom-border-card">
                        <div class="card-header"><i class="fa-solid fa-ban"></i>{{ __('label.recent_revocations') }}</div>
                        <div class="card-body">
                            @forelse($recentRevocations as $row)
                                <div class="d-flex justify-content-between border-bottom py-2">
                                    <span>{{ $row->device_id ?? '-' }}</span>
                                    <small>{{ $row->created_at->diffForHumans() }}</small>
                                </div>
                            @empty
                                <p class="text-muted mb-0">{{ __('label.no_data') }}</p>
                            @endforelse
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
