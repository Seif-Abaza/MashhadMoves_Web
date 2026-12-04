@extends('producer.layout.page-app')
@section('page_title', __('label.reviews'))
@section('tab_title', __('label.reviews'))

@section('content')
    @include('producer.layout.sidebar')

    <div class="right-content">
        @include('producer.layout.header')

        <div class="body-content">
            <h1 class="page-title-sm">{{ __('label.reviews') }}</h1>

            <div class="row">
                <div class="col-sm-12">
                    <ol class="breadcrumb">
                        <li class="breadcrumb-item">
                            <a href="{{ route('producer.dashboard') }}">{{ __('label.dashboard') }}</a>
                        </li>
                        <li class="breadcrumb-item">
                            <a href="{{ route('producer.video.index', $type_id) }}">{{ $type['name'] }}</a>
                        </li>
                        <li class="breadcrumb-item active" aria-current="page">{{ $video['name'] }}</li>
                    </ol>
                </div>
            </div>

            <div class="card custom-border-card">
                <div class="card-header">
                    <i class="fa-solid fa-star"></i>{{ $video['name'] }}
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>{{ __('label.user') }}</th>
                                    <th>{{ __('label.rating') }}</th>
                                    <th>{{ __('label.review') }}</th>
                                    <th>{{ __('label.date') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($reviews as $index => $review)
                                    <tr>
                                        <td>{{ $index + 1 }}</td>
                                        <td>{{ $review->user_label }}</td>
                                        <td>
                                            <i class="fa-solid fa-star text-warning"></i>
                                            {{ (int) $review->rating }}/5
                                        </td>
                                        <td title="{{ $review->review_text }}">{{ $review->review_excerpt }}</td>
                                        <td>{{ $review->date_label }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="5" class="text-center">{{ __('label.no_reviews_found') }}</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    <div class="border-top pt-3">
                        <a href="{{ route('producer.video.index', $type_id) }}" class="btn btn-default-white mw-120">
                            <i class="fa-solid fa-arrow-left mr-1"></i>{{ __('label.back') }}
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
