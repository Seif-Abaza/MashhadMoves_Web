<?php

namespace App\Http\Controllers\Mail;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreMailAttachmentRequest;
use App\Jobs\BuildThreadZip;
use App\Models\MailAttachment;
use App\Models\MailThread;
use App\Services\MailUserResolver;
use App\Support\MailUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttachmentController extends Controller
{
    public function __construct(private readonly MailUserResolver $resolver)
    {
    }

    public function store(StoreMailAttachmentRequest $request): JsonResponse
    {
        $user = $this->mailUser();
        $created = [];

        foreach ($request->file('files', []) as $file) {
            $extension = strtolower((string) $file->getClientOriginalExtension());
            $uuid = (string) Str::uuid();
            $name = $extension === '' ? $uuid : $uuid.'.'.$extension;

            $path = $file->storeAs('private/mail_attachments', $name, 'local');

            $attachment = MailAttachment::create([
                'mail_id' => null,
                'uuid' => $uuid,
                'original_name' => $file->getClientOriginalName(),
                'mime' => $file->getMimeType(),
                'size' => (int) $file->getSize(),
                'disk' => 'local',
                'path' => $path,
                'owner_type' => $user->type(),
                'owner_id' => $user->id(),
            ]);

            $created[] = [
                'id' => (int) $attachment->id,
                'original_name' => $attachment->original_name,
                'mime' => $attachment->mime,
                'size' => (int) $attachment->size,
            ];
        }

        return response()->json(['status' => 200, 'attachments' => $created]);
    }

    public function download(MailAttachment $attachment): StreamedResponse
    {
        abort_if($attachment->mail_id === null, 404);

        $thread = $attachment->mail?->thread;
        abort_if($thread === null, 404);

        $this->authorizeForUser($this->actor(), 'view', $thread);

        $disk = Storage::disk($attachment->disk ?: 'local');
        abort_unless($disk->exists($attachment->path), 404);

        return $disk->download($attachment->path, $attachment->original_name, [
            'Content-Type' => $attachment->mime ?: 'application/octet-stream',
        ]);
    }

    public function requestZip(MailThread $thread): JsonResponse
    {
        $this->authorizeForUser($this->actor(), 'view', $thread);

        $token = BuildThreadZip::tokenFor($thread);

        BuildThreadZip::dispatch($thread);

        return response()->json([
            'status' => 200,
            'token' => $token,
            'status_url' => URL::signedRoute($this->portal().'.mail.threads.zipStatus', [
                'thread' => $thread->id,
                'token' => $token,
            ]),
        ]);
    }

    public function zipStatus(MailThread $thread, string $token): JsonResponse
    {
        $this->authorizeForUser($this->actor(), 'view', $thread);
        abort_unless(hash_equals(BuildThreadZip::tokenFor($thread), $token), 404);

        $path = BuildThreadZip::pathFor($thread);

        if (! Storage::disk('local')->exists($path)) {
            return response()->json(['status' => 200, 'ready' => false]);
        }

        return response()->json([
            'status' => 200,
            'ready' => true,
            'url' => URL::signedRoute($this->portal().'.mail.threads.zipDownload', [
                'thread' => $thread->id,
                'token' => $token,
            ]),
        ]);
    }

    public function downloadZip(MailThread $thread, string $token): BinaryFileResponse
    {
        $this->authorizeForUser($this->actor(), 'view', $thread);
        abort_unless(hash_equals(BuildThreadZip::tokenFor($thread), $token), 404);

        $disk = Storage::disk('local');
        $path = BuildThreadZip::pathFor($thread);
        abort_unless($disk->exists($path), 404);

        return response()->download($disk->path($path), 'thread-'.$thread->id.'.zip', [
            'Content-Type' => 'application/zip',
        ]);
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
}
