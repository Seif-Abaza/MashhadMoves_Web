@extends('admin.layout.page-app')
@section('page_title', __('label.add_message'))
@section('tab_title', __('label.add_message'))

@section('content')
    @include('admin.layout.sidebar')

    <div class="right-content">
        @include('admin.layout.header')

        <div class="body-content">
            <h1 class="page-title-sm">{{__('label.add_message')}}</h1>

            <div class="row">
                <div class="col-sm-12">
                    <ol class="breadcrumb">
                        <li class="breadcrumb-item"><a href="{{ route('admin.dashboard') }}">{{__('label.dashboard')}}</a></li>
                        <li class="breadcrumb-item"><a href="{{ route('admin.message.index') }}">{{__('label.messages_and_ticketing')}}</a></li>
                        <li class="breadcrumb-item active" aria-current="page">{{__('label.add_message')}}</li>
                    </ol>
                </div>
            </div>

            <div class="card custom-border-card">
                <div class="card-header"><i class="fa-solid fa-plus-circle"></i>{{__('label.add_message')}}</div>
                <form id="start_conversation" enctype="multipart/form-data">
                    <input type="hidden" name="_token" value="{{ csrf_token() }}">
                    <div class="card-body">
                        <div class="form-row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label>{{__('label.producer')}}<span class="text-danger">*</span></label>
                                    <select name="producer_id" class="dl-input" autofocus>
                                        <option value="">{{__('label.select_producer')}}</option>
                                        @foreach($producers as $producer)
                                            <option value="{{ $producer->id }}">{{ $producer->full_name ?? $producer->user_name ?? '-' }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label>{{__('label.subject')}}</label>
                                    <input type="text" name="subject" class="dl-input" placeholder="{{__('label.subject_here')}}">
                                </div>
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="col-md-12">
                                <div class="form-group">
                                    <label>{{__('label.body')}}<span class="text-danger">*</span></label>
                                    <textarea name="body" class="dl-input" rows="4" placeholder="{{__('label.type_message')}}"></textarea>
                                </div>
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label>{{__('label.attachments')}}</label>
                                    <input type="file" name="files[]" multiple data-messaging-files accept=".png,.jpg,.jpeg,.webp,.mp4,.webm,.mp3,.wav,.ogg">
                                    <div id="file-previews" class="messaging-file-previews"></div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="card-footer">
                        <button type="button" class="btn btn-default mw-120" onclick="start_conversation()"><i class="fa-solid fa-floppy-disk fa-lg mr-2"></i>{{__('label.send')}}</button>
                        <a href="{{route('admin.message.index')}}" class="btn btn-cancel mw-120 ml-2">{{__('label.cancel')}}</a>
                    </div>
                </form>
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

        function start_conversation() {
            $("#dvloader").show();
            var formData = new FormData($("#start_conversation")[0]);
            $.ajax({
                type: 'POST',
                url: '{{ route("admin.message.store") }}',
                data: formData,
                cache: false,
                contentType: false,
                processData: false,
                success: function (resp) {
                    $("#dvloader").hide();
                    if (resp.status == 200) {
                        window.location.href = '{{ route('admin.message.index') }}';
                    } else {
                        toastr.error(resp.errors);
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
