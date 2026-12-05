<?php

namespace App\Console\Commands;

use App\Models\Mail;
use App\Models\MailThread;
use App\Models\MailUserState;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class PurgeTrashedMail extends Command
{
    protected $signature = 'mail:purge-trash';

    protected $description = 'Permanently delete mail states trashed more than 30 days ago';

    public function handle(): int
    {
        $cutoff = now()->subDays(30);

        $states = MailUserState::query()
            ->where('folder', 'trash')
            ->whereNotNull('trashed_at')
            ->where('trashed_at', '<', $cutoff)
            ->get();

        foreach ($states as $state) {
            $mailId = (int) $state->mail_id;
            $state->delete();

            $mail = Mail::find($mailId);
            if ($mail === null) {
                continue;
            }

            // Another participant still holds the mail: keep it and its files.
            if (MailUserState::query()->where('mail_id', $mailId)->exists()) {
                continue;
            }

            $threadId = (int) $mail->thread_id;

            foreach ($mail->attachments()->get() as $attachment) {
                Storage::disk($attachment->disk ?: 'local')->delete($attachment->path);
                $attachment->delete();
            }

            $mail->recipients()->delete();
            $mail->delete();

            if (! Mail::query()->where('thread_id', $threadId)->exists()) {
                MailThread::query()->whereKey($threadId)->delete();
            }
        }

        return self::SUCCESS;
    }
}
