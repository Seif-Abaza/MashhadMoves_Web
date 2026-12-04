@extends('producer.layout.page-app')
@section('page_title', __('label.inbox'))
@section('tab_title', __('label.inbox'))

@section('content')
    @include('producer.layout.sidebar')

    <div class="right-content">
        @include('producer.layout.header')

        <div class="body-content">
            <h1 class="page-title-sm">{{__('label.inbox')}}</h1>

            <div class="row">
                <div class="col-sm-12">
                    <ol class="breadcrumb">
                        <li class="breadcrumb-item"><a href="{{ route('producer.dashboard') }}">{{__('label.dashboard')}}</a></li>
                        <li class="breadcrumb-item active" aria-current="page">{{__('label.inbox')}}</li>
                    </ol>
                </div>
            </div>

            <div class="card custom-border-card">
                <div class="card-header"><i class="fa-solid fa-envelope fa-xl menu-icon"></i>{{__('label.inbox')}} <span class="badge badge-danger" data-message-unread></span></div>
                <div class="card-body">
                    <form id="new_message_form" action="{{ route('producer.message.store') }}" enctype="multipart/form-data"
                          data-show-template="{{ route('producer.message.show', '__ID__') }}">
                        @csrf
                        <div class="form-row">
                            <div class="col-md-8">
                                <div class="form-group">
                                    <textarea name="body" class="dl-input" rows="2" placeholder="{{__('label.type_message')}}" required></textarea>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group">
                                    <input type="file" name="files[]" multiple data-messaging-files
                                           accept=".png,.jpg,.jpeg,.webp,.mp4,.webm,.mp3,.wav,.ogg">
                                    <div id="file-previews" class="messaging-file-previews"></div>
                                </div>
                            </div>
                        </div>
                        <button type="button" class="btn btn-default mw-120" onclick="start_message()"><i class="fa-solid fa-paper-plane"></i>{{__('label.send')}}</button>
                    </form>

                    <div class="table-responsive mt-3">
                        <table class="table table-striped table-bordered" id="message-table">
                            <thead>
                                <tr>
                                    <th>{{__('label.#')}}</th>
                                    <th>{{__('label.admin')}}</th>
                                    <th>{{__('label.last_message')}}</th>
                                    <th>{{__('label.status')}}</th>
                                    <th>{{__('label.action')}}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($conversations as $conversation)
                                    <tr>
                                        <td>{{ $loop->index }}</td>
                                        <td>{{ optional($conversation->admin)->full_name ?? optional($conversation->admin)->user_name ?? 'Admin' }}</td>
                                        <td>{{ optional($conversation->messages()->latest()->first())->body ?? __('label.no_messages') }}</td>
                                        <td>
                                            @if($conversation->status == 1)
                                                <span class="badge badge-success">{{__('label.active')}}</span>
                                            @else
                                                <span class="badge badge-danger">{{__('label.inactive')}}</span>
                                            @endif
                                        </td>
                                        <td>
                                            <a href="{{ route('producer.message.show', $conversation) }}" class="btn btn-default-white mw-120">{{__('label.view')}}</a>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('pagescript')
    <script>
        $('input[data-messaging-files]').fileinput({
            title: 'Attach files',
            multipleText: '{0} files',
            showMultipleNames: true,
            buttonClass: 'btn btn-default'
        });

        function start_message() {
            var form = document.getElementById('new_message_form');
            $("#dvloader").show();
            $.ajax({
                type: 'POST',
                url: form.action,
                data: new FormData(form),
                cache: false,
                contentType: false,
                processData: false,
                success: function (resp) {
                    $("#dvloader").hide();
                    if (resp.status == 200 && resp.conversation_id) {
                        window.location.href = form.dataset.showTemplate.replace('__ID__', resp.conversation_id);
                    } else {
                        toastr.error(resp.errors || resp.success);
                    }
                },
                error: function (xhr, status, error) {
                    $("#dvloader").hide();
                    toastr.error(error, status);
                }
            });
        }
    </script>
@endsection
