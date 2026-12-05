<?php

namespace App\Services;

use App\Events\MailReceived;
use App\Jobs\SendAdminMailTelegramAlert;
use App\Jobs\SendProducerMailTelegramAlert;
use App\Mail\NewMailMessage;
use App\Models\Mail;
use App\Models\Producer;
use App\Services\Telegram\TelegramSettingService;
use Illuminate\Broadcasting\BroadcastException;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail as MailFacade;
use Throwable;

final class MailNotificationService
{
    public function notify(Mail $mail): void
    {
        $this->broadcast($mail);

        $mail->loadMissing('recipients');
        $senderType = (string) $mail->sender_type;
        $adminAlertSent = false;

        foreach ($mail->recipients as $recipient) {
            $recipientType = (string) $recipient->recipient_type;
            $recipientId = (int) $recipient->recipient_id;

            if ($recipientType === $senderType) {
                continue;
            }

            if ($senderType === 'producer' && $recipientType === 'admin') {
                if (! $adminAlertSent && app(TelegramSettingService::class)->chatId() !== '') {
                    Bus::dispatch(new SendAdminMailTelegramAlert($mail));
                    $adminAlertSent = true;
                }

                continue;
            }

            if ($senderType === 'admin' && $recipientType === 'producer') {
                $producer = Producer::find($recipientId);
                if ($producer === null) {
                    continue;
                }

                if (! empty($producer->telegram_id)) {
                    Bus::dispatch(new SendProducerMailTelegramAlert($mail, $producer));
                }

                if (! empty($producer->email)) {
                    MailFacade::to($producer->email)->queue(new NewMailMessage($mail, $producer));
                }
            }
        }
    }

    private function broadcast(Mail $mail): void
    {
        try {
            Broadcast::event(new MailReceived($mail));
        } catch (BroadcastException $exception) {
            $this->logFailure($mail, $exception);
        } catch (Throwable $exception) {
            $this->logFailure($mail, $exception);
        }
    }

    private function logFailure(Mail $mail, Throwable $exception): void
    {
        Log::warning('mail_broadcast_failed', [
            'mail_id' => $mail->id,
            'exception' => get_class($exception),
        ]);
    }
}
