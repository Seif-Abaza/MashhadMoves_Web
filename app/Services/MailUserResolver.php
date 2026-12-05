<?php

namespace App\Services;

use App\Support\MailUser;
use Illuminate\Support\Facades\Auth;
use RuntimeException;

final class MailUserResolver
{
    public function resolve(): MailUser
    {
        $routeName = (string) (request()->route()?->getName() ?? '');

        // Producer routes prefer the producer guard so a browser that is also
        // signed into the admin panel still acts as the producer in the portal.
        $guards = str_starts_with($routeName, 'producer.')
            ? [MailUser::TYPE_PRODUCER, MailUser::TYPE_ADMIN]
            : [MailUser::TYPE_ADMIN, MailUser::TYPE_PRODUCER];

        foreach ($guards as $type) {
            if (Auth::guard($type)->check()) {
                return new MailUser($type, (int) Auth::guard($type)->id());
            }
        }

        throw new RuntimeException('No authenticated mail user.');
    }
}
