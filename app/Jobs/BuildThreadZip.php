<?php

namespace App\Jobs;

use App\Models\MailThread;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

class BuildThreadZip implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public readonly MailThread $thread)
    {
    }

    public static function tokenFor(MailThread $thread): string
    {
        return hash_hmac('sha256', 'mail-thread-zip:'.$thread->id, (string) config('app.key'));
    }

    public static function pathFor(MailThread $thread): string
    {
        return 'private/mail_zips/'.$thread->id.'/'.self::tokenFor($thread).'.zip';
    }

    public function handle(): void
    {
        $disk = Storage::disk('local');
        $path = self::pathFor($this->thread);
        $absolute = $disk->path($path);

        $directory = dirname($absolute);
        if (! is_dir($directory)) {
            @mkdir($directory, 0775, true);
        }

        $zip = new ZipArchive();
        if ($zip->open($absolute, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Unable to create mail thread zip.');
        }

        $used = [];

        foreach ($this->thread->attachments()->orderBy('id')->get() as $attachment) {
            $source = Storage::disk($attachment->disk ?: 'local');
            if (! $source->exists($attachment->path)) {
                continue;
            }

            $name = $this->uniqueName((string) $attachment->original_name, $used);
            $zip->addFromString($name, $source->get($attachment->path));
        }

        $zip->close();
    }

    /**
     * @param  array<string,bool>  $used
     */
    private function uniqueName(string $name, array &$used): string
    {
        $name = $name !== '' ? $name : 'attachment';

        if (! isset($used[$name])) {
            $used[$name] = true;

            return $name;
        }

        $extension = pathinfo($name, PATHINFO_EXTENSION);
        $base = $extension === '' ? $name : substr($name, 0, -(strlen($extension) + 1));
        $counter = 2;

        do {
            $candidate = $extension === ''
                ? $base.' ('.$counter.')'
                : $base.' ('.$counter.').'.$extension;
            $counter++;
        } while (isset($used[$candidate]));

        $used[$candidate] = true;

        return $candidate;
    }
}
