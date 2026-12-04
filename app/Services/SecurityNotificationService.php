<?php

namespace App\Services;

use App\Models\Common;
use App\Models\Notification;
use App\Models\NotificationDelivery;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/** Security notifications: targeted, auditable, never carry secrets. */
final class SecurityNotificationService
{
    public function __construct(private readonly Common $common)
    {
    }

    public function send(
        User $user,
        string $type,
        string $title,
        string $message,
        array $channels = ['in_app', 'push'],
        array $context = [],
    ): Notification {
        if (! in_array($type, config('devices.notifications.security_types', []), true)) {
            abort(422, 'unknown_security_notification_type');
        }

        // Defence in depth: never allow credentials / OTPs / tokens in messages.
        $message = $this->stripSecrets($message);

        return DB::transaction(function () use ($user, $type, $title, $message, $channels, $context) {
            $notification = Notification::create([
                'type' => $type,
                'title' => $title,
                'message' => $message,
                'storage_type' => 1,
                'image' => '',
                'status' => 1,
                'producer_id' => 0,
                'is_read' => 0,
            ]);

            UserNotification::create([
                'user_id' => $user->id,
                'notification_id' => $notification->id,
                'is_read' => 0,
            ]);

            foreach ($channels as $channel) {
                $delivery = NotificationDelivery::create([
                    'notification_id' => $notification->id,
                    'user_id' => $user->id,
                    'channel' => $channel,
                    'status' => NotificationDelivery::STATUS_PENDING,
                ]);

                $ok = match ($channel) {
                    'push' => $this->push($user, $title, $message),
                    'mail' => $this->mail($user, $title, $message),
                    default => true, // in_app row already persisted
                };

                $delivery->forceFill([
                    'status' => $ok ? NotificationDelivery::STATUS_SENT : NotificationDelivery::STATUS_FAILED,
                    'response' => $context === [] ? null : json_encode($context),
                ])->save();
            }

            return $notification;
        });
    }

    private function push(User $user, string $title, string $message): bool
    {
        try {
            $this->common->save_notification($title.' — '.$message, $user->id);
            return true;
        } catch (\Throwable $e) {
            report($e);
            return false;
        }
    }

    private function mail(User $user, string $title, string $message): bool
    {
        if (! filter_var($user->email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        try {
            Mail::raw($message, fn ($m) => $m->to($user->email)->subject($title));
            return true;
        } catch (\Throwable $e) {
            report($e);
            return false;
        }
    }

    private function stripSecrets(string $message): string
    {
        return preg_replace_callback(
            '/\b(otp|token|password|secret|code)\s*[:=]\s*\S+/i',
            fn ($m) => $m[1].': [redacted]',
            $message,
        ) ?? $message;
    }
}
