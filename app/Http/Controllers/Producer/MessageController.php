<?php

namespace App\Http\Controllers\Producer;

use App\Events\MessageRead;
use App\Http\Controllers\Controller;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\MessageAttachment;
use App\Models\Producer;
use App\Services\MessageNotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

class MessageController extends Controller
{
    public function index()
    {
        $producerId = (int) Auth()->guard('producer')->id();

        $conversations = Conversation::forProducer($producerId)
            ->with(['admin', 'messages'])
            ->orderByDesc('last_message_at')
            ->get();

        return view('producer.message.index', compact('conversations'));
    }

    public function show(Conversation $conversation)
    {
        $this->authorizeForUser(Auth()->guard('producer')->user(), 'view', $conversation);

        $messages = $conversation->messages()->with('attachments')->orderBy('id')->get();

        return view('producer.message.show', compact('conversation', 'messages'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'body' => 'required_without:files|string|max:5000',
            'files' => 'nullable|array|max:10',
            'files.*' => 'file|mimes:jpg,jpeg,png,webp,mp4,webm,mp3,wav,ogg|max:20480',
        ]);

        $producerId = (int) Auth()->guard('producer')->id();

        $admin = \App\Models\Admin::where('status', 1)->first();
        if (! $admin) {
            return response()->json(['status' => 400, 'errors' => __('label.no_admin_available')]);
        }

        $conversation = Conversation::firstOrCreate(
            ['admin_id' => $admin->id, 'producer_id' => $producerId],
            ['status' => 1, 'last_message_at' => now()]
        );

        $message = $conversation->messages()->create([
            'sender_type' => 'producer',
            'sender_id' => $producerId,
            'body' => strip_tags((string) $request->input('body', '')),
            'is_read' => 0,
        ]);

        foreach ($request->file('files', []) as $file) {
            $uuid = (string) \Illuminate\Support\Str::uuid();
            $path = $file->storeAs(
                'private/message-attachments',
                $uuid.'.'.$file->getClientOriginalExtension(),
                ['disk' => 'local', 'visibility' => 'private']
            );
            $message->attachments()->create([
                'uuid' => $uuid,
                'disk' => 'local',
                'path' => $path,
                'original_name' => $file->getClientOriginalName(),
                'mime' => (string) $file->getMimeType(),
                'size' => $file->getSize(),
            ]);
        }

        $conversation->forceFill(['status' => 1, 'last_message_at' => now()])->save();

        app(MessageNotificationService::class)->notify($message);

        return response()->json([
            'status' => 200,
            'success' => __('label.message_sent'),
            'conversation_id' => $conversation->id,
            'message' => $this->serializeMessage($message, 'producer'),
        ]);
    }

    public function markRead(Conversation $conversation)
    {
        $this->authorizeForUser(Auth()->guard('producer')->user(), 'view', $conversation);

        $unread = $conversation->messages()
            ->where('sender_type', 'admin')
            ->where('is_read', 0)
            ->get();

        foreach ($unread as $message) {
            $message->forceFill(['is_read' => 1, 'read_at' => now()])->save();
            broadcast(new MessageRead($message, 'producer'));
        }

        return response()->json(['status' => 200, 'marked' => $unread->count()]);
    }

    public function poll(Conversation $conversation, Request $request)
    {
        $this->authorizeForUser(Auth()->guard('producer')->user(), 'view', $conversation);

        $messages = $conversation->messages()
            ->where('id', '>', (int) $request->query('after_id', 0))
            ->with('attachments')
            ->orderBy('id')
            ->get(['id', 'conversation_id', 'sender_type', 'sender_id', 'body', 'created_at']);

        return response()->json([
            'status' => 200,
            'messages' => $messages->map(fn (Message $message) => $this->serializeMessage($message, 'producer'))->values(),
        ]);
    }

    public function unreadCount()
    {
        $producerId = (int) Auth()->guard('producer')->id();

        $conversationIds = Conversation::forProducer($producerId)->pluck('id');

        $unread = Message::whereIn('conversation_id', $conversationIds)
            ->where('sender_type', 'admin')
            ->where('is_read', 0)
            ->count();

        return response()->json(['status' => 200, 'unread' => $unread]);
    }

    public function download(MessageAttachment $attachment)
    {
        $this->authorizeForUser(Auth()->guard('producer')->user(), 'view', $attachment->message->conversation);

        return Storage::disk($attachment->disk)->download(
            $attachment->path,
            $attachment->original_name
        );
    }

    private function serializeMessage(Message $message, string $portal): array
    {
        $message->loadMissing('attachments');

        return [
            'id' => $message->id,
            'sender_type' => $message->sender_type,
            'sender_name' => $message->sender_type === 'producer'
                ? (Auth()->guard('producer')->user()->full_name ?? Auth()->guard('producer')->user()->user_name ?? __('label.producer'))
                : ($message->conversation->admin->full_name ?? $message->conversation->admin->user_name ?? __('label.admin')),
            'body' => $message->body,
            'created_at' => optional($message->created_at)->format('M j, Y H:i'),
            'is_read' => (bool) $message->is_read,
            'attachments' => $message->attachments->map(fn (MessageAttachment $attachment) => [
                'id' => $attachment->id,
                'original_name' => $attachment->original_name,
                'mime' => $attachment->mime,
                'download_url' => $attachment->downloadUrl($portal),
                'preview_type' => str_starts_with((string) $attachment->mime, 'image/') ? 'image'
                    : (str_starts_with((string) $attachment->mime, 'audio/') ? 'audio'
                    : (str_starts_with((string) $attachment->mime, 'video/') ? 'video' : 'file')),
            ])->values()->all(),
        ];
    }
}
