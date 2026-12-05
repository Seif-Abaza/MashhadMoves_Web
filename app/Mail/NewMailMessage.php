<?php

namespace App\Mail;

use App\Models\Mail;
use App\Models\Producer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\URL;

class NewMailMessage extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly Mail $mail,
        public readonly Producer $producer,
    ) {
    }

    public function build(): self
    {
        $this->mail->loadMissing('thread');
        $sender = $this->mail->sender;
        $senderName = $sender === null
            ? 'Admin'
            : ($sender->full_name ?? $sender->user_name ?? $sender->name ?? 'Admin');

        return $this->subject(App_Name().' — new mail from admin')
            ->view('mail.new-mail', [
                'senderName' => $senderName,
                'subject' => $this->mail->subject,
                'body' => (string) $this->mail->body_text,
                'link' => URL::signedRoute('producer.mail.thread', ['thread' => $this->mail->thread_id]),
                'appName' => App_Name(),
            ]);
    }
}
