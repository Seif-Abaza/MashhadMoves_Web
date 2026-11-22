@extends('producer.layout.page-app')
@section('page_title', __('label.notifications'))
@section('tab_title', __('label.notifications'))

@section('content')
    @include('producer.layout.sidebar')

    <div class="right-content">
        @include('producer.layout.header')

        <div class="body-content">
            <h1 class="page-title-sm">{{ __('label.notifications') }}</h1>

            <div class="row">
                <div class="col-sm-12">
                    <ol class="breadcrumb">
                        <li class="breadcrumb-item"><a href="{{ route('producer.dashboard') }}">{{ __('label.dashboard') }}</a></li>
                        <li class="breadcrumb-item active" aria-current="page">{{ __('label.notifications') }}</li>
                    </ol>
                </div>
            </div>

            <div class="card custom-border-card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <i class="fa-solid fa-bell"></i>{{ __('label.notifications') }}
                    @if($data->total() > 0)
                        <button type="button" class="btn btn-sm btn-primary" onclick="read_all_notifications()">{{ __('label.mark_all_as_read') }}</button>
                    @endif
                </div>
                <div class="card-body">
                    @forelse($data as $notification)
                        <div class="notification-item p-3 mb-2 border rounded {{ $notification->is_read ? '' : 'notification-unread' }}">
                            <div class="d-flex justify-content-between align-items-start">
                                <div>
                                    <h6 class="mb-1 font-weight-bold">{{ $notification->title }}</h6>
                                    <div class="text-muted">{{ $notification->message }}</div>
                                    <small class="text-muted">{{ $notification->created_at ? $notification->created_at->format('d M Y') : '' }}</small>
                                </div>
                                @if(! $notification->is_read)
                                    <button type="button" class="btn btn-sm btn-outline-primary" onclick="read_notification({{ $notification->id }})">{{ __('label.mark_as_read') }}</button>
                                @endif
                            </div>
                        </div>
                    @empty
                        <p class="text-muted mb-0">{{ __('label.data_not_found') }}</p>
                    @endforelse

                    <div class="mt-3">{{ $data->links() }}</div>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('pagescript')
    <script>
        function notification_request(url) {
            $("#dvloader").show();
            $.ajax({
                type: "POST",
                url: url,
                headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                success: function(resp) {
                    $("#dvloader").hide();
                    if (resp.status == 200) { window.location.reload(); }
                    else { toastr.error(resp.errors); }
                },
                error: function(xhr, status, error) {
                    $("#dvloader").hide();
                    toastr.error(error, status);
                }
            });
        }

        function read_notification(id) {
            notification_request("{{ route('producer.notification.read', ['id' => '__ID__']) }}".replace('__ID__', id));
        }

        function read_all_notifications() {
            notification_request("{{ route('producer.notification.read-all') }}");
        }
    </script>
@endsection
