<?php

namespace App\Console\Commands;

use App\Models\MailAttachment;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class PurgeOrphanMailAssets extends Command
{
    protected $signature = 'mail:purge-orphans';

    protected $description = 'Delete unattached mail uploads and stale thread zip archives older than 24 hours';

    public function handle(): int
    {
        $cutoff = now()->subDay();

        MailAttachment::query()
            ->whereNull('mail_id')
            ->where('created_at', '<', $cutoff)
            ->get()
            ->each(function (MailAttachment $attachment): void {
                Storage::disk($attachment->disk ?: 'local')->delete($attachment->path);
                $attachment->delete();
            });

        $disk = Storage::disk('local');
        $timestamp = $cutoff->getTimestamp();

        foreach ($disk->allFiles('private/mail_zips') as $file) {
            if ($disk->lastModified($file) < $timestamp) {
                $disk->delete($file);
            }
        }

        return self::SUCCESS;
    }
}
