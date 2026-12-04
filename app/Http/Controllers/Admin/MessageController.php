<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreConversationRequest;
use App\Http\Requests\StoreMessageRequest;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\MessageAttachment;
use App\Models\Producer;
use App\Services\MessageBroadcastService;
use App\Services\MessageNotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class MessageController extends Controller
{
    public function __construct(
        private readonly MessageBroadcastService $broadcast,
        private readonly MessageNotificationService $notifications,
    ) {
    }

    public function index()
    {
        $conversations = Conversation::forAdmin((int) Auth()->guard('admin')->id())
            ->with(['producer', 'messages'])
            ->orderByDesc('last_message_at')
            ->get();

        return view('admin.message.index', compact('conversations'));
    }

    public function create()
    {
        $producers = Producer::where('status', 1)->orderBy('full_name')->get(['id', 'full_name', 'user_name']);

        return view('admin.message.create', compact('producers'));
    }

    public function store(StoreConversationRequest $request)
    {
        $adminId = (int) Auth()->guard('admin')->id();
        $producerId = (int) $request->input('producer_id');

        $conversation = Conversation::firstOrCreate(
            ['admin_id' => $adminId, 'producer_id' => $producerId],
            ['status' => 1, 'last_message_at' => now()]
        );
        $message = $this->createMessage($conversation, 'admin', $adminId, $request);

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'status' => 200,
                'success' => __('label.message_sent'),
                'conversation_id' => $conversation->id,
                'message' => $this->serializeMessage($message, 'admin'),
            ]);
        }

        return redirect()->route('admin.message.show', $conversation)
            ->with('success', __('label.message_sent'));
    }

    public function show(Conversation $conversation)
    {
        $this->authorizeForUser(Auth()->guard('admin')->user(), 'view', $conversation);

        $messages = $conversation->messages()->with('attachments')->orderBy('id')->get();
        // dd($messages, $conversation->id);

        return view('admin.message.show', compact('conversation', 'messages'));
    }

    public function reply(Conversation $conversation, StoreMessageRequest $request)
    {
        $this->authorizeForUser(Auth()->guard('admin')->user(), 'reply', $conversation);
        $message = $this->createMessage($conversation, 'admin', (int) Auth()->guard('admin')->id(), $request);

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'status' => 200,
                'success' => __('label.message_sent'),
                'message' => $this->serializeMessage($message, 'admin'),
            ]);
        }

        return redirect()->route('admin.message.show', $conversation)
            ->with('success', __('label.message_sent'));
    }

    public function markRead(Conversation $conversation)
    {
        $this->authorizeForUser(Auth()->guard('admin')->user(), 'view', $conversation);

        $unread = $conversation->messages()
            ->where('sender_type', 'producer')
            ->where('is_read', 0)
            ->get();

        foreach ($unread as $message) {
            $message->forceFill(['is_read' => 1, 'read_at' => now()])->save();
            $this->broadcast->broadcastRead($message, 'admin');
        }

        return response()->json(['status' => 200, 'marked' => $unread->count()]);
    }

    public function poll(Conversation $conversation, Request $request)
    {
        $this->authorizeForUser(Auth()->guard('admin')->user(), 'view', $conversation);

        $messages = $conversation->messages()
            ->where('id', '>', (int) $request->query('after_id', 0))
            ->with('attachments')
            ->orderBy('id')
            ->get(['id', 'conversation_id', 'sender_type', 'sender_id', 'body', 'created_at']);

        return response()->json([
            'status' => 200,
            'messages' => $messages->map(fn (Message $message) => $this->serializeMessage($message, 'admin'))->values(),
        ]);
    }

    public function unreadCount()
    {
        $conversationIds = Conversation::forAdmin((int) Auth()->guard('admin')->id())->pluck('id');

        $unread = Message::whereIn('conversation_id', $conversationIds)
            ->where('sender_type', 'producer')
            ->where('is_read', 0)
            ->count();

        return response()->json(['status' => 200, 'unread' => $unread]);
    }

    public function download(MessageAttachment $attachment)
    {
        $this->authorizeForUser(Auth()->guard('admin')->user(), 'view', $attachment->message->conversation);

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
            'sender_name' => $message->sender_type === 'admin'
                ? (Auth()->guard('admin')->user()->full_name ?? Auth()->guard('admin')->user()->user_name ?? __('label.admin'))
                : ($message->conversation->producer->full_name ?? $message->conversation->producer->user_name ?? __('label.producer')),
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

    private function createMessage(Conversation $conversation, string $senderType, int $senderId, Request $request): Message
    {
        $message = $conversation->messages()->create([
            'sender_type' => $senderType,
            'sender_id' => $senderId,
            'body' => strip_tags((string) $request->input('body', '')),
            'is_read' => 0,
        ]);

        foreach ($request->file('files', []) as $file) {
            $uuid = (string) Str::uuid();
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

        $this->notifications->notify($message);

        return $message;
    }
}
