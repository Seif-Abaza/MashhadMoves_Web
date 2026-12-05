<?php

namespace App\Http\Controllers\Mail;

use App\Http\Controllers\Controller;
use App\Http\Requests\BulkMailRequest;
use App\Http\Requests\DraftMailRequest;
use App\Http\Requests\ReplyMailRequest;
use App\Http\Requests\SendMailRequest;
use App\Http\Requests\StoreMailLabelRequest;
use App\Models\Admin;
use App\Models\Mail;
use App\Models\MailLabel;
use App\Models\MailLabelAssignment;
use App\Models\MailRecipient;
use App\Models\MailThread;
use App\Models\MailUserSettings;
use App\Models\MailUserState;
use App\Models\Producer;
use App\Services\HtmlSanitizer;
use App\Services\MailComposer;
use App\Services\MailFolderService;
use App\Services\MailNotificationService;
use App\Services\MailStateService;
use App\Services\MailUserResolver;
use App\Support\MailUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;

class MailboxController extends Controller
{
    public function __construct(
        private readonly MailUserResolver $resolver,
        private readonly MailFolderService $folders,
        private readonly MailStateService $states,
        private readonly HtmlSanitizer $sanitizer,
        private readonly MailComposer $composer,
        private readonly MailNotificationService $notifications,
    ) {
    }

    public function recipients(Request $request)
    {
        $term = trim((string) $request->query('q', ''));
        $limit = 20;

        if ($term === '') {
            return response()->json(['status' => 200, 'recipients' => []]);
        }

        $like = '%'.$term.'%';
        $results = [];

        $admins = Admin::query()
            ->where(function ($query) use ($like): void {
                $query->where('user_name', 'like', $like);
                if (Schema::hasColumn('tbl_admin', 'full_name')) {
                    $query->orWhere('full_name', 'like', $like);
                }
                if (Schema::hasColumn('tbl_admin', 'email')) {
                    $query->orWhere('email', 'like', $like);
                }
            })
            ->limit($limit)
            ->get();

        foreach ($admins as $admin) {
            $results[] = $this->recipientRow('admin', $admin);
        }

        $remaining = $limit - count($results);
        if ($remaining > 0) {
            $producers = Producer::query()
                ->where(function ($query) use ($like): void {
                    $query->where('user_name', 'like', $like);
                    if (Schema::hasColumn('tbl_producer', 'full_name')) {
                        $query->orWhere('full_name', 'like', $like);
                    }
                    if (Schema::hasColumn('tbl_producer', 'email')) {
                        $query->orWhere('email', 'like', $like);
                    }
                })
                ->limit($remaining)
                ->get();

            foreach ($producers as $producer) {
                $results[] = $this->recipientRow('producer', $producer);
            }
        }

        return response()->json(['status' => 200, 'recipients' => $results]);
    }

    public function compose(SendMailRequest $request)
    {
        $thread = $this->composer->send($this->mailUser(), $request);
        $mail = $thread->mails()->orderByDesc('id')->firstOrFail();

        $this->notifications->notify($mail);

        return response()->json([
            'status' => 200,
            'thread_id' => (int) $thread->id,
            'mail_id' => (int) $mail->id,
        ]);
    }

    public function reply(MailThread $thread, ReplyMailRequest $request)
    {
        $this->authorizeForUser($this->actor(), 'view', $thread);

        $mail = $this->composer->reply($this->mailUser(), $thread, $request);
        $this->notifications->notify($mail);

        return response()->json([
            'status' => 200,
            'thread_id' => (int) $thread->id,
            'mail_id' => (int) $mail->id,
        ]);
    }

    public function storeDraft(DraftMailRequest $request)
    {
        $draft = $this->composer->saveDraft($this->mailUser(), $request);

        return response()->json(['status' => 200, 'draft_id' => (int) $draft->id]);
    }

    public function updateDraft(DraftMailRequest $request, Mail $draft)
    {
        $user = $this->mailUser();

        abort_unless(
            $draft->status === 'draft'
                && $draft->sender_type === $user->type()
                && (int) $draft->sender_id === $user->id(),
            403
        );

        $draft = $this->composer->saveDraft($user, $request, $draft);

        return response()->json(['status' => 200, 'draft_id' => (int) $draft->id]);
    }

    public function index()
    {
        return view($this->portal().'.mail.index');
    }

    public function folders()
    {
        $counts = $this->folders->counts($this->mailUser());

        return response()->json([
            'status' => 200,
            'folders' => $counts,
            'labels' => $counts['labels'],
        ]);
    }

    public function threads(Request $request)
    {
        $filters = $request->only([
            'folder', 'label_id', 'q', 'unread', 'starred', 'important',
            'has_attachment', 'from_type', 'from_id', 'since', 'until',
        ]);

        $page = (int) $request->query('page', 1);
        $result = $this->folders->threads($this->mailUser(), $filters, $page);

        return response()->json(['status' => 200] + $result);
    }

    public function thread(MailThread $thread)
    {
        $this->authorizeForUser($this->actor(), 'view', $thread);

        $user = $this->mailUser();
        $mailIds = $thread->mails()->pluck('id')->all();

        MailRecipient::query()
            ->whereIn('mail_id', $mailIds)
            ->where('recipient_type', $user->type())
            ->where('recipient_id', $user->id())
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        MailUserState::query()
            ->whereIn('mail_id', $mailIds)
            ->where('user_type', $user->type())
            ->where('user_id', $user->id())
            ->update(['unread' => 0]);

        $thread->load([
            'mails' => function ($query) use ($user): void {
                $query->orderBy('id')->with([
                    'recipients',
                    'attachments',
                    'sender',
                    'states' => function ($query) use ($user): void {
                        $query->where('user_type', $user->type())->where('user_id', $user->id());
                    },
                ]);
            },
        ]);

        $mails = $thread->mails->map(function (Mail $mail) use ($user): array {
            $isSender = $mail->sender_type === $user->type() && (int) $mail->sender_id === $user->id();

            $recipients = $mail->recipients
                ->filter(function (MailRecipient $recipient) use ($isSender, $user): bool {
                    if ($recipient->kind !== 'bcc') {
                        return true;
                    }

                    if ($isSender) {
                        return true;
                    }

                    return $recipient->recipient_type === $user->type()
                        && (int) $recipient->recipient_id === $user->id();
                })
                ->map(fn (MailRecipient $recipient) => [
                    'id' => (int) $recipient->id,
                    'kind' => $recipient->kind,
                    'recipient_type' => $recipient->recipient_type,
                    'recipient_id' => (int) $recipient->recipient_id,
                    'recipient_name' => $recipient->recipient_name,
                    'read_at' => optional($recipient->read_at)->toIso8601String(),
                ])
                ->values();

            $state = $mail->states->first();

            return [
                'id' => (int) $mail->id,
                'thread_id' => (int) $mail->thread_id,
                'sender' => [
                    'type' => $mail->sender_type,
                    'id' => (int) $mail->sender_id,
                    'name' => $this->displayName($mail->sender),
                ],
                'subject' => $mail->subject,
                'body_html' => $mail->body_html,
                'body_text' => $mail->body_text,
                'priority' => $mail->priority,
                'status' => $mail->status,
                'read_receipt_requested' => (bool) $mail->read_receipt_requested,
                'created_at' => optional($mail->created_at)->toIso8601String(),
                'recipients' => $recipients,
                'attachments' => $mail->attachments->map(fn ($attachment) => [
                    'id' => (int) $attachment->id,
                    'original_name' => $attachment->original_name,
                    'mime' => $attachment->mime,
                    'size' => (int) $attachment->size,
                    'download_url' => URL::signedRoute($this->portal().'.mail.attachment.download', [
                        'attachment' => $attachment->id,
                    ]),
                ])->values(),
                'state' => $state ? [
                    'folder' => $state->folder,
                    'unread' => (bool) $state->unread,
                    'starred' => (bool) $state->starred,
                    'important' => (bool) $state->important,
                ] : null,
            ];
        })->values();

        return response()->json([
            'status' => 200,
            'thread' => [
                'id' => (int) $thread->id,
                'subject' => $thread->subject,
                'message_count' => (int) $thread->message_count,
                'last_message_at' => optional($thread->last_message_at)->toIso8601String(),
            ],
            'mails' => $mails,
        ]);
    }

    public function bulk(BulkMailRequest $request)
    {
        $user = $this->mailUser();
        $action = (string) $request->input('action');

        if (in_array($action, ['label_add', 'label_remove'], true)) {
            $label = MailLabel::query()
                ->where('id', (int) $request->input('label_id'))
                ->where('user_type', $user->type())
                ->where('user_id', $user->id())
                ->first();

            abort_if($label === null, 403);
        }

        $this->states->apply(
            $user,
            $request->input('threads', []),
            $action,
            $request->only(['until', 'label_id'])
        );

        return response()->json(['status' => 200]);
    }

    public function labels()
    {
        $user = $this->mailUser();

        return response()->json([
            'status' => 200,
            'labels' => MailLabel::query()
                ->where('user_type', $user->type())
                ->where('user_id', $user->id())
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(['id', 'name', 'color', 'sort_order']),
        ]);
    }

    public function storeLabel(StoreMailLabelRequest $request)
    {
        $user = $this->mailUser();
        $data = $request->validated();

        $label = MailLabel::create([
            'user_type' => $user->type(),
            'user_id' => $user->id(),
            'name' => $data['name'],
            'color' => $data['color'] ?? '#c8a95b',
            'sort_order' => $data['sort_order'] ?? 0,
        ]);

        return response()->json(['status' => 200, 'label' => $label]);
    }

    public function updateLabel(MailLabel $label, StoreMailLabelRequest $request)
    {
        $this->authorizeForUser($this->actor(), 'update', $label);

        $data = $request->validated();
        $label->update([
            'name' => $data['name'],
            'color' => $data['color'] ?? $label->color,
            'sort_order' => $data['sort_order'] ?? $label->sort_order,
        ]);

        return response()->json(['status' => 200, 'label' => $label]);
    }

    public function destroyLabel(MailLabel $label)
    {
        $this->authorizeForUser($this->actor(), 'delete', $label);

        MailLabelAssignment::where('label_id', $label->id)->delete();
        $label->delete();

        return response()->json(['status' => 200]);
    }

    public function settings()
    {
        return response()->json(['status' => 200, 'settings' => $this->settingsPayload()]);
    }

    public function updateSettings(Request $request)
    {
        $data = $request->validate([
            'signature' => ['nullable', 'string'],
            'muted' => ['nullable', 'boolean'],
        ]);

        $user = $this->mailUser();
        $settings = MailUserSettings::firstOrCreate(
            ['user_type' => $user->type(), 'user_id' => $user->id()],
            ['signature' => null, 'muted' => false]
        );

        if (array_key_exists('signature', $data)) {
            $settings->signature = $data['signature'] === null
                ? null
                : $this->sanitizer->clean((string) $data['signature']);
        }
        if (array_key_exists('muted', $data)) {
            $settings->muted = (bool) $data['muted'];
        }
        $settings->save();

        return response()->json(['status' => 200, 'settings' => $this->settingsPayload()]);
    }

    public function unreadCount()
    {
        $counts = $this->folders->counts($this->mailUser());

        return response()->json(['status' => 200, 'unread' => $counts['unread']]);
    }

    /**
     * @return array{signature:?string,muted:bool}
     */
    private function settingsPayload(): array
    {
        $user = $this->mailUser();
        $settings = MailUserSettings::firstOrCreate(
            ['user_type' => $user->type(), 'user_id' => $user->id()],
            ['signature' => null, 'muted' => false]
        );

        return [
            'signature' => $settings->signature,
            'muted' => (bool) $settings->muted,
        ];
    }

    private function mailUser(): MailUser
    {
        return $this->resolver->resolve();
    }

    private function actor()
    {
        $user = $this->mailUser();

        return $user->type() === MailUser::TYPE_ADMIN
            ? auth()->guard('admin')->user()
            : auth()->guard('producer')->user();
    }

    private function portal(): string
    {
        return $this->mailUser()->type() === MailUser::TYPE_ADMIN ? 'admin' : 'producer';
    }

    private function displayName(?object $model): ?string
    {
        if ($model === null) {
            return null;
        }

        return $model->full_name ?? $model->user_name ?? $model->name ?? null;
    }

    /**
     * @return array{type:string,id:int,name:?string,email:?string}
     */
    private function recipientRow(string $type, object $model): array
    {
        return [
            'type' => $type,
            'id' => (int) $model->getKey(),
            'name' => $this->displayName($model),
            'email' => $model->email ?? null,
        ];
    }
}
