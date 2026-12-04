<?php

namespace App\Services;

use App\Events\MessageRead;
use App\Events\MessageSent;
use App\Models\Message;
use Illuminate\Broadcasting\BroadcastException;
use Illuminate\Support\Facades\Log;
use Throwable;

final class MessageBroadcastService
{
    public function broadcastSent(Message $message): void
    {
        $this->broadcast(new MessageSent($message), $message);
    }

    public function broadcastRead(Message $message, string $readerType): void
    {
        $this->broadcast(new MessageRead($message, $readerType), $message);
    }

    private function broadcast(object $event, Message $message): void
    {
        try {
            broadcast($event);
        } catch (BroadcastException $exception) {
            $this->logFailure($event, $message, $exception);
        } catch (Throwable $exception) {
            $this->logFailure($event, $message, $exception);
        }
    }

    private function logFailure(object $event, Message $message, Throwable $exception): void
    {
        Log::warning('message_broadcast_failed', [
            'event' => get_class($event),
            'message_id' => $message->id,
            'exception' => get_class($exception),
        ]);
    }
}
