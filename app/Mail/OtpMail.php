<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

final class OtpMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $code,
        public readonly int $minutes,
    ) {
    }

    public function build(): self
    {
        return $this->subject(App_Name().' verification code')
            ->view('mail.otp', [
                'code' => $this->code,
                'minutes' => $this->minutes,
                'appName' => App_Name(),
            ]);
    }
}
