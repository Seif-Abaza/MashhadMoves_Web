<?php

namespace App\Http\Controllers\Mail;

use App\Events\MailTyping;
use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\MailThread;
use App\Models\Producer;
use App\Services\MailUserResolver;
use App\Support\MailUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Log;
use Throwable;

class RealtimeController extends Controller
{
    public function __construct(private readonly MailUserResolver $resolver)
    {
    }

    public function typing(MailThread $thread): JsonResponse
    {
        $this->authorizeForUser($this->actor(), 'view', $thread);

        $user = $this->mailUser();

        try {
            Broadcast::event(new MailTyping(
                (int) $thread->id,
                $user->type(),
                $user->id(),
                $this->displayName($user),
            ));
        } catch (Throwable $exception) {
            // Typing indicators are best-effort; a dead socket must not break it.
            Log::warning('mail_typing_broadcast_failed', [
                'thread_id' => $thread->id,
                'exception' => get_class($exception),
            ]);
        }

        return response()->json(['status' => 200]);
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

    private function displayName(MailUser $user): string
    {
        $model = $user->type() === MailUser::TYPE_ADMIN
            ? Admin::find($user->id())
            : Producer::find($user->id());

        if ($model === null) {
            return '';
        }

        return (string) ($model->full_name ?? $model->user_name ?? $model->name ?? '');
    }
}
