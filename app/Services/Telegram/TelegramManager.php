<?php

namespace App\Services\Telegram;

use App\Services\Telegram\Contracts\TelegramDriver;
use App\Services\Telegram\Drivers\ApiDriver;
use App\Services\Telegram\Drivers\NullDriver;
use Illuminate\Support\Manager;

class TelegramManager extends Manager
{
    public function driver($driver = null): TelegramDriver
    {
        return parent::driver($driver);
    }

    public function getDefaultDriver(): string
    {
        return (string) $this->config->get('telegram.default', 'api');
    }

    public function createApiDriver(): ApiDriver
    {
        $settings = $this->container->make(TelegramSettingService::class);

        return new ApiDriver(rtrim($settings->apiUrl(), '/').'/'.$settings->token());
    }

    public function createNullDriver(): NullDriver
    {
        return new NullDriver();
    }
}
