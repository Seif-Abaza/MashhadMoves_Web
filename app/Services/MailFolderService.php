<?php

namespace App\Services;

use App\Models\Admin;
use App\Models\MailLabel;
use App\Models\MailLabelAssignment;
use App\Models\MailThread;
use App\Models\MailUserState;
use App\Models\Producer;
use App\Support\MailUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

final class MailFolderService
{
    private const PER_PAGE = 25;

    /**
     * @return array<string,mixed>
     */
    public function counts(MailUser $user): array
    {
        $this->clearExpiredSnoozes($user);

        return [
            'inbox' => $this->folderThreadCount($user, 'inbox'),
            'starred' => $this->flagThreadCount($user, 'starred'),
            'important' => $this->flagThreadCount($user, 'important'),
            'sent' => $this->folderThreadCount($user, 'sent'),
            'drafts' => $this->folderThreadCount($user, 'draft'),
            'archive' => $this->folderThreadCount($user, 'archived'),
            'spam' => $this->folderThreadCount($user, 'spam'),
            'trash' => $this->folderThreadCount($user, 'trash'),
            'unread' => $this->unreadThreadCount($user),
            'labels' => $this->labelCounts($user),
        ];
    }

    /**
     * @param  array<string,mixed>  $filters
     * @return array{threads:array<int,array<string,mixed>>,page:int,has_more:bool}
     */
    public function threads(MailUser $user, array $filters, int $page = 1): array
    {
        $this->clearExpiredSnoozes($user);

        $page = max(1, $page);
        $folder = (string) ($filters['folder'] ?? 'inbox');

        $query = MailThread::query()->with([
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

        $query->whereHas('mails.states', function ($query) use ($user, $folder): void {
            $this->applyFolderConstraint($query, $user, $folder);
        });

        $this->applyFilters($query, $user, $filters);

        $query->orderByDesc('mail_threads.last_message_at')->orderByDesc('mail_threads.id');

        $rows = $query->limit(self::PER_PAGE + 1)->offset(($page - 1) * self::PER_PAGE)->get();
        $hasMore = $rows->count() > self::PER_PAGE;
        $rows = $rows->take(self::PER_PAGE);

        return [
            'threads' => $rows->map(fn (MailThread $thread) => $this->serializeThread($thread, $user))->values()->all(),
            'page' => $page,
            'has_more' => $hasMore,
        ];
    }

    private function folderThreadCount(MailUser $user, string $folder): int
    {
        return MailUserState::query()
            ->join('mails', 'mails.id', '=', 'mail_user_states.mail_id')
            ->where('mail_user_states.user_type', $user->type())
            ->where('mail_user_states.user_id', $user->id())
            ->where('mail_user_states.folder', $folder)
            ->when($folder === 'inbox', function ($query): void {
                $query->where(function ($query): void {
                    $query->whereNull('mail_user_states.snoozed_until')
                        ->orWhere('mail_user_states.snoozed_until', '<=', now());
                });
            })
            ->distinct()
            ->count('mails.thread_id');
    }

    private function flagThreadCount(MailUser $user, string $flag): int
    {
        return MailUserState::query()
            ->join('mails', 'mails.id', '=', 'mail_user_states.mail_id')
            ->where('mail_user_states.user_type', $user->type())
            ->where('mail_user_states.user_id', $user->id())
            ->where("mail_user_states.{$flag}", 1)
            ->where('mail_user_states.folder', '!=', 'trash')
            ->distinct()
            ->count('mails.thread_id');
    }

    private function unreadThreadCount(MailUser $user): int
    {
        return MailUserState::query()
            ->join('mails', 'mails.id', '=', 'mail_user_states.mail_id')
            ->where('mail_user_states.user_type', $user->type())
            ->where('mail_user_states.user_id', $user->id())
            ->where('mail_user_states.folder', 'inbox')
            ->where('mail_user_states.unread', 1)
            ->where(function ($query): void {
                $query->whereNull('mail_user_states.snoozed_until')
                    ->orWhere('mail_user_states.snoozed_until', '<=', now());
            })
            ->distinct()
            ->count('mails.thread_id');
    }

    /**
     * @return array<int,array{id:int,name:string,color:string,count:int}>
     */
    private function labelCounts(MailUser $user): array
    {
        $labels = MailLabel::query()
            ->where('user_type', $user->type())
            ->where('user_id', $user->id())
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        return $labels->map(function (MailLabel $label) use ($user): array {
            $count = MailLabelAssignment::query()
                ->join('mails', 'mails.id', '=', 'mail_label_assignments.mail_id')
                ->join('mail_user_states', 'mail_user_states.mail_id', '=', 'mails.id')
                ->where('mail_label_assignments.label_id', $label->id)
                ->where('mail_user_states.user_type', $user->type())
                ->where('mail_user_states.user_id', $user->id())
                ->where('mail_user_states.folder', '!=', 'trash')
                ->distinct()
                ->count('mails.thread_id');

            return [
                'id' => (int) $label->id,
                'name' => (string) $label->name,
                'color' => (string) $label->color,
                'count' => (int) $count,
            ];
        })->values()->all();
    }

    private function clearExpiredSnoozes(MailUser $user): void
    {
        MailUserState::query()
            ->where('user_type', $user->type())
            ->where('user_id', $user->id())
            ->whereNotNull('snoozed_until')
            ->where('snoozed_until', '<=', now())
            ->update(['snoozed_until' => null]);
    }

    private function applyFolderConstraint(Builder $query, MailUser $user, string $folder): void
    {
        $query->where('user_type', $user->type())->where('user_id', $user->id());

        switch ($folder) {
            case 'sent':
                $query->where('folder', 'sent');
                break;
            case 'drafts':
            case 'draft':
                $query->where('folder', 'draft');
                break;
            case 'archive':
                $query->where('folder', 'archived');
                break;
            case 'spam':
                $query->where('folder', 'spam');
                break;
            case 'trash':
                $query->where('folder', 'trash');
                break;
            case 'starred':
                $query->where('starred', 1)->where('folder', '!=', 'trash');
                break;
            case 'important':
                $query->where('important', 1)->where('folder', '!=', 'trash');
                break;
            case 'all':
                $query->where('folder', '!=', 'trash');
                break;
            case 'inbox':
            default:
                $query->where('folder', 'inbox')
                    ->where(function ($query): void {
                        $query->whereNull('snoozed_until')->orWhere('snoozed_until', '<=', now());
                    });
                break;
        }
    }

    /**
     * @param  array<string,mixed>  $filters
     */
    private function applyFilters(Builder $query, MailUser $user, array $filters): void
    {
        if (! empty($filters['q']) && is_string($filters['q'])) {
            $this->applySearch($query, $filters['q']);
        }

        if (! empty($filters['unread'])) {
            $query->whereHas('mails.states', function ($state) use ($user): void {
                $state->where('user_type', $user->type())
                    ->where('user_id', $user->id())
                    ->where('unread', 1)
                    ->where('folder', 'inbox');
            });
        }

        if (! empty($filters['starred'])) {
            $query->whereHas('mails.states', function ($state) use ($user): void {
                $state->where('user_type', $user->type())
                    ->where('user_id', $user->id())
                    ->where('starred', 1);
            });
        }

        if (! empty($filters['important'])) {
            $query->whereHas('mails.states', function ($state) use ($user): void {
                $state->where('user_type', $user->type())
                    ->where('user_id', $user->id())
                    ->where('important', 1);
            });
        }

        if (! empty($filters['has_attachment'])) {
            $query->whereHas('mails.attachments');
        }

        if (! empty($filters['from_type']) && ! empty($filters['from_id'])) {
            $query->whereHas('mails', function ($mail) use ($filters): void {
                $mail->where('sender_type', $filters['from_type'])
                    ->where('sender_id', (int) $filters['from_id']);
            });
        }

        if (! empty($filters['label_id'])) {
            $labelId = (int) $filters['label_id'];
            $ownsLabel = MailLabel::query()
                ->where('id', $labelId)
                ->where('user_type', $user->type())
                ->where('user_id', $user->id())
                ->exists();

            if (! $ownsLabel) {
                $query->whereRaw('1 = 0');
            } else {
                $query->whereHas('mails', function ($mail) use ($labelId): void {
                    $mail->whereIn('id', MailLabelAssignment::query()
                        ->where('label_id', $labelId)
                        ->select('mail_id'));
                });
            }
        }

        if (! empty($filters['since'])) {
            $query->where('mail_threads.last_message_at', '>=', $filters['since']);
        }

        if (! empty($filters['until'])) {
            $query->where('mail_threads.last_message_at', '<=', $filters['until']);
        }
    }

    private function applySearch(Builder $query, string $term): void
    {
        $like = '%'.$term.'%';

        $query->where(function ($outer) use ($like, $term): void {
            $outer->where('mail_threads.subject', 'like', $like)
                ->orWhereHas('mails', function ($mail) use ($like): void {
                    $mail->where('body_text', 'like', $like)
                        ->orWhereHas('recipients', function ($recipient) use ($like): void {
                            $recipient->where('recipient_name', 'like', $like);
                        });
                });

            $adminIds = $this->matchingAdminIds($like, $term);
            if ($adminIds !== []) {
                $outer->orWhereHas('mails', function ($mail) use ($adminIds): void {
                    $mail->where('sender_type', MailUser::TYPE_ADMIN)->whereIn('sender_id', $adminIds);
                });
            }

            $producerIds = $this->matchingProducerIds($like, $term);
            if ($producerIds !== []) {
                $outer->orWhereHas('mails', function ($mail) use ($producerIds): void {
                    $mail->where('sender_type', MailUser::TYPE_PRODUCER)->whereIn('sender_id', $producerIds);
                });
            }
        });
    }

    /**
     * @return array<int,int>
     */
    private function matchingAdminIds(string $like, string $term): array
    {
        $query = Admin::query()->where(function ($query) use ($like): void {
            $query->where('user_name', 'like', $like);
            if (Schema::hasColumn('tbl_admin', 'full_name')) {
                $query->orWhere('full_name', 'like', $like);
            }
        });

        return $query->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * @return array<int,int>
     */
    private function matchingProducerIds(string $like, string $term): array
    {
        $query = Producer::query()->where(function ($query) use ($like): void {
            $query->where('user_name', 'like', $like);
            if (Schema::hasColumn('tbl_producer', 'full_name')) {
                $query->orWhere('full_name', 'like', $like);
            }
            if (Schema::hasColumn('tbl_producer', 'email')) {
                $query->orWhere('email', 'like', $like);
            }
        });

        return $query->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * @return array<string,mixed>
     */
    private function serializeThread(MailThread $thread, MailUser $user): array
    {
        $mails = $thread->mails->sortBy('id')->values();
        $lastMail = $mails->last();
        $states = $mails->flatMap(fn ($mail) => $mail->states->all());
        $latestState = $states->sortByDesc(fn ($state) => (int) $state->mail_id)->first();
        $attachments = $mails->flatMap(fn ($mail) => $mail->attachments->all());
        $participants = $mails
            ->flatMap(fn ($mail) => $mail->recipients->pluck('recipient_name')->filter()->all())
            ->unique()
            ->values()
            ->all();

        return [
            'id' => (int) $thread->id,
            'subject' => $thread->subject ?: ($lastMail?->subject),
            'snippet' => Str::limit((string) ($lastMail?->body_text ?? ''), 160),
            'folder' => $latestState?->folder,
            'unread' => $states->contains(fn ($state) => (bool) $state->unread && $state->folder === 'inbox'),
            'starred' => $states->contains(fn ($state) => (bool) $state->starred),
            'important' => $states->contains(fn ($state) => (bool) $state->important),
            'has_attachment' => $attachments->isNotEmpty(),
            'attachment_count' => $attachments->count(),
            'message_count' => (int) ($thread->message_count ?: $mails->count()),
            'last_message_at' => optional($thread->last_message_at ?? $lastMail?->created_at)->toIso8601String(),
            'sender' => [
                'type' => $lastMail?->sender_type,
                'id' => $lastMail ? (int) $lastMail->sender_id : null,
                'name' => $this->displayName($lastMail?->sender),
            ],
            'participants' => $participants,
        ];
    }

    private function displayName(?object $model): ?string
    {
        if ($model === null) {
            return null;
        }

        return $model->full_name ?? $model->user_name ?? $model->name ?? null;
    }
}
