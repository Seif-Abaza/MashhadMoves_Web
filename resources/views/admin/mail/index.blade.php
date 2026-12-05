@extends('admin.layout.page-app')
@section('page_title', __('label.internal_mail'))
@section('tab_title', __('label.internal_mail'))

@section('content')
    @include('admin.layout.sidebar')

    <div class="right-content">
        @include('admin.layout.header')

        <div class="body-content">
            @include('partials.mail.app', ['portal' => 'admin'])
        </div>
    </div>
@endsection
