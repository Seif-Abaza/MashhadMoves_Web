<?php

namespace App\Services;

use App\Support\MailUser;
use Illuminate\Support\Facades\Auth;
use RuntimeException;

final class MailUserResolver
{
    public function resolve(): MailUser
    {
        if (Auth::guard('admin')->check()) {
            return new MailUser(MailUser::TYPE_ADMIN, (int) Auth::guard('admin')->id());
        }

        if (Auth::guard('producer')->check()) {
            return new MailUser(MailUser::TYPE_PRODUCER, (int) Auth::guard('producer')->id());
        }

        throw new RuntimeException('No authenticated mail user.');
    }
}
