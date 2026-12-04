<?php

namespace App\Mail;

use App\Models\Conversation;
use App\Models\Message;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\URL;

class ProducerMessageMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly Conversation $conversation,
        public readonly Message $message,
    ) {
    }

    public function build(): self
    {
        return $this->subject(App_Name().' — new message from admin')
            ->view('mail.producer-message', [
                'body' => strip_tags((string) $this->message->body),
                'link' => URL::signedRoute('producer.message.show', ['conversation' => $this->conversation->id]),
                'appName' => App_Name(),
            ]);
    }
}
