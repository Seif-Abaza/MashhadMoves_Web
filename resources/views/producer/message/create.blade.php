@extends('producer.layout.page-app')
@section('page_title', __('label.add_message'))
@section('tab_title', __('label.add_message'))

@section('content')
    @include('producer.layout.sidebar')

    <div class="right-content">
        @include('producer.layout.header')

        <div class="body-content">
            <h1 class="page-title-sm">{{__('label.add_message')}}</h1>

            <div class="row">
                <div class="col-sm-12">
                    <ol class="breadcrumb">
                        <li class="breadcrumb-item"><a href="{{ route('producer.dashboard') }}">{{__('label.dashboard')}}</a></li>
                        <li class="breadcrumb-item"><a href="{{ route('producer.message.index') }}">{{__('label.inbox')}}</a></li>
                        <li class="breadcrumb-item active" aria-current="page">{{__('label.add_message')}}</li>
                    </ol>
                </div>
            </div>

            <div class="card custom-border-card">
                <div class="card-header"><i class="fa-solid fa-plus-circle"></i>{{__('label.add_message')}}</div>
                <form id="start_conversation" method="POST" action="{{ route('producer.message.store') }}"
                      enctype="multipart/form-data"
                      data-show-template="{{ route('producer.message.show', '__ID__') }}">
                    @csrf
                    <div class="card-body">
                        <div class="form-row">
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
                                    <textarea name="body" class="dl-input" rows="4" placeholder="{{__('label.type_message')}}" required></textarea>
                                </div>
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label>{{__('label.attachments')}}</label>
                                    <input type="file" name="files[]" multiple data-messaging-files
                                           accept=".png,.jpg,.jpeg,.webp,.mp4,.webm,.mp3,.wav,.ogg">
                                    <div id="file-previews" class="messaging-file-previews"></div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="card-footer">
                        <button type="button" class="btn btn-default mw-120" onclick="start_conversation()"><i class="fa-solid fa-paper-plane"></i>{{__('label.send')}}</button>
                        <a href="{{ route('producer.message.index') }}" class="btn btn-cancel mw-120 ml-2">{{__('label.cancel')}}</a>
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
            var form = document.getElementById('start_conversation');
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
