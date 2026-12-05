@extends('producer.layout.page-app')
@section('page_title', __('label.internal_mail'))
@section('tab_title', __('label.internal_mail'))

@section('content')
    @include('producer.layout.sidebar')

    <div class="right-content">
        @include('producer.layout.header')

        <div class="body-content">
            @include('partials.mail.app', ['portal' => 'producer'])
        </div>
    </div>
@endsection
