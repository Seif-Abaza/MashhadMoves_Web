@extends('admin.layout.page-app')
@section('page_title', __('label.messages_and_ticketing'))
@section('tab_title', __('label.messages_and_ticketing'))

@section('content')
    @include('admin.layout.sidebar')

    <div class="right-content">
        @include('admin.layout.header')

        <div class="body-content">
            <h1 class="page-title-sm">{{__('label.messages_and_ticketing')}}</h1>

            <div class="row">
                <div class="col-sm-12">
                    <ol class="breadcrumb">
                        <li class="breadcrumb-item"><a href="{{ route('admin.dashboard') }}">{{__('label.dashboard')}}</a></li>
                        <li class="breadcrumb-item active" aria-current="page">{{__('label.messages_and_ticketing')}}</li>
                    </ol>
                </div>
            </div>

            <div class="card custom-border-card">
                <div class="card-header"><i class="fa-solid fa-envelope fa-xl menu-icon"></i>{{__('label.messages_and_ticketing')}} <span class="badge badge-danger" data-message-unread></span></div>
                <div class="card-body">
                    <div class="form-row">
                        <div class="col-md-4">
                            <a href="{{ route('admin.message.create') }}" class="btn btn-default mw-120">{{__('label.add_message')}}</a>
                        </div>
                    </div>

                    <div class="table-responsive mt-3">
                        <table class="table table-striped table-bordered" id="message-table">
                            <thead>
                                <tr>
                                    <th>{{__('label.#')}}</th>
                                    <th>{{__('label.producer')}}</th>
                                    <th>{{__('label.subject')}}</th>
                                    <th>{{__('label.last_message')}}</th>
                                    <th>{{__('label.status')}}</th>
                                    <th>{{__('label.action')}}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($conversations as $conversation)
                                    <tr>
                                        <td>{{ $loop->index }}</td>
                                        <td>{{ optional($conversation->producer)->full_name ?? optional($conversation->producer)->user_name ?? '-' }}</td>
                                        <td>{{ $conversation->subject ?? __('label.no_subject') }}</td>
                                        <td>{{ optional($conversation->messages()->latest()->first())->body ?? __('label.no_messages') }}</td>
                                        <td>
                                            @if($conversation->status == 1)
                                                <span class="badge badge-success">{{__('label.active')}}</span>
                                            @else
                                                <span class="badge badge-danger">{{__('label.inactive')}}</span>
                                            @endif
                                        </td>
                                        <td>
                                            <a href="{{ route('admin.message.show', $conversation) }}" class="btn btn-default-white mw-120">{{__('label.view')}}</a>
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
