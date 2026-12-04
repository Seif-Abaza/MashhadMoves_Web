@extends('admin.layout.page-app')
@section('page_title', __('label.view_conversation'))
@section('tab_title', __('label.view_conversation'))

@php
    $seed = $messages->map(function ($message) {
        $attachments = $message->attachments->map(function ($attachment) {
            $mime = (string) $attachment->mime;
            $preview = 'file';
            if (str_starts_with($mime, 'image/')) {
                $preview = 'image';
            } elseif (str_starts_with($mime, 'audio/')) {
                $preview = 'audio';
            } elseif (str_starts_with($mime, 'video/')) {
                $preview = 'video';
            }

            return [
                'id' => $attachment->id,
                'original_name' => $attachment->original_name,
                'mime' => $mime,
                'download_url' => $attachment->downloadUrl('admin'),
                'preview_type' => $preview,
            ];
        })->values()->all();

        return [
            'id' => $message->id,
            'sender_type' => $message->sender_type,
            'sender_name' => $message->sender_type === 'admin'
                ? (Auth()->guard('admin')->user()->full_name ?? Auth()->guard('admin')->user()->user_name ?? __('label.admin'))
                : ($message->conversation->producer->full_name ?? $message->conversation->producer->user_name ?? __('label.producer')),
            'body' => e($message->body),
            'body_escaped' => true,
            'created_at' => optional($message->created_at)->format('M j, Y H:i'),
            'is_read' => (bool) $message->is_read,
            'attachment_count' => count($attachments),
            'attachments' => $attachments,
        ];
    })->values()->all();
@endphp

@section('content')
    @include('admin.layout.sidebar')

    <div class="right-content">
        @include('admin.layout.header')

        <div class="body-content">
            <h1 class="page-title-sm">{{__('label.view_conversation')}}</h1>

            <div class="row">
                <div class="col-sm-12">
                    <ol class="breadcrumb">
                        <li class="breadcrumb-item"><a href="{{ route('admin.dashboard') }}">{{__('label.dashboard')}}</a></li>
                        <li class="breadcrumb-item"><a href="{{ route('admin.message.index') }}">{{__('label.messages_and_ticketing')}}</a></li>
                        <li class="breadcrumb-item active" aria-current="page">{{__('label.view_conversation')}}</li>
                    </ol>
                </div>
            </div>

            <div class="card custom-border-card">
                <div class="card-header"><i class="fa-solid fa-comment-dots"></i>{{__('label.conversation_with')}} {{ $conversation->producer->full_name ?? $conversation->producer->user_name ?? '-' }}</div>
                <div class="card-body p-0">
                    <div id="message-app"
                         data-conversation-id="{{ $conversation->id }}"
                         data-channel="{{ 'private-conversation.'.$conversation->id }}"
                         data-portal="admin"
                         data-current-user-id="{{ Auth()->guard('admin')->id() }}"
                         data-poll-url="{{ route('admin.message.poll', $conversation) }}"
                         data-unread-url="{{ route('admin.message.unreadCount') }}">
                        <div id="chat-context" class="chat-context"></div>
                    </div>
                </div>
                <div class="card-footer">
                    <form id="reply_form" action="{{ route('admin.message.reply', $conversation) }}" method="POST" enctype="multipart/form-data" class="messaging-composer">
                        @csrf
                        <input type="hidden" name="body" value="">
                        <input type="file" name="files[]" multiple data-messaging-files
                               accept=".png,.jpg,.jpeg,.webp,.mp4,.webm,.mp3,.wav,.ogg">
                        <div id="file-previews" class="messaging-file-previews"></div>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('pagescript')
    <script>
        window.MessagingSeed = {!! json_encode($seed, JSON_UNESCAPED_SLASHES) !!};
        // Chatty thread rendering (Chat.start) and multi-file input (fileinput()) are initialised by messaging.js.
        window.MessagingApp.init({
            portal: 'admin',
            conversationId: {{ $conversation->id }},
            channel: @json('private-conversation.'.$conversation->id),
            currentUserId: {{ Auth()->guard('admin')->id() }}
        });
    </script>
@endsection
